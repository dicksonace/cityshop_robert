<?php

namespace Tests\Feature;

use App\Enums\ChinaTransferStatus;
use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\ChinaTransfer;
use App\Models\ChinaTransferFormField;
use App\Models\ChinaTransferPaymentMethod;
use App\Models\ChinaTransferSetting;
use App\Models\KycVerification;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\ChinaTransferUserNotification;
use App\Services\ChinaTransferService;
use App\Services\PaymentPinService;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChinaTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        PlatformSettings::setChinaRmbGloballyEnabled(true);
    }

    public function test_publish_rate_from_rmb_per_ghs_matches_buyer_calculator(): void
    {
        ChinaTransferSetting::current()->update(['enabled' => true]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->post(route('admin.china-transfer.rates.store'), [
                'rmb_per_ghs' => 0.559,
                'fee_mode' => 'flat',
                'fee_value' => 0,
                'min_ghs' => 50,
                'max_ghs' => 50000,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $rate = app(ChinaTransferService::class)->currentRate();
        $this->assertNotNull($rate);
        $this->assertEqualsWithDelta(1 / 0.559, (float) $rate->ghs_per_rmb, 0.001);
        $this->assertEqualsWithDelta(0.559, $rate->rmbPerGhs(), 0.001);

        $quote = app(ChinaTransferService::class)->quote(100, $rate);
        $this->assertEqualsWithDelta(55.90, $quote['rmb_amount'], 0.05);
        $this->assertEqualsWithDelta(0.559, $quote['rmb_per_ghs'], 0.001);
    }

    public function test_large_ghs_quote_matches_displayed_three_decimal_rate(): void
    {
        ChinaTransferSetting::current()->update(['enabled' => true]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->post(route('admin.china-transfer.rates.store'), [
                'rmb_per_ghs' => 0.561,
                'fee_mode' => 'flat',
                'fee_value' => 0,
                'min_ghs' => 50,
                'max_ghs' => 500000,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $quote = app(ChinaTransferService::class)->quote(71000);

        $this->assertEqualsWithDelta(0.561, $quote['rmb_per_ghs'], 0.0001);
        $this->assertEqualsWithDelta(39831.0, $quote['rmb_amount'], 0.01);
    }

    public function test_legacy_inverted_ghs_per_rmb_still_quotes_like_rmb_wallet(): void
    {
        ChinaTransferSetting::current()->update(['enabled' => true]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        app(ChinaTransferService::class)->publishRate($admin, [
            'ghs_per_rmb' => 0.559,
            'fee_mode' => 'flat',
            'fee_value' => 0,
            'min_ghs' => 50,
            'max_ghs' => 50000,
        ]);

        $quote = app(ChinaTransferService::class)->quote(50);

        $this->assertEqualsWithDelta(0.559, $quote['rmb_per_ghs'], 0.001);
        $this->assertEqualsWithDelta(27.95, $quote['rmb_amount'], 0.05);
    }

    public function test_transfer_hours_processing_note_outside_window(): void
    {
        ChinaTransferSetting::current()->update([
            'enabled' => true,
            'transfer_open_time' => '04:30:00',
            'transfer_close_time' => '17:00:00',
        ]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        app(ChinaTransferService::class)->publishRate($admin, [
            'ghs_per_rmb' => 1.85,
            'fee_mode' => 'flat',
            'fee_value' => 0,
            'min_ghs' => 50,
            'max_ghs' => 50000,
        ]);

        $this->travelTo(now('Africa/Accra')->setTime(20, 0));
        $hours = app(ChinaTransferService::class)->transferHoursPayload();

        $this->assertTrue($hours['is_open_now']);
        $this->assertFalse($hours['in_processing_window']);
        $this->assertStringContainsString('7:00 AM', $hours['processing_note']);
        $this->assertSame('4:30 AM', $hours['open_time_label']);
        $this->assertSame('5:00 PM', $hours['close_time_label']);
        $this->assertNull($hours['closed_message']);

        $this->travelTo(now('Africa/Accra')->setTime(10, 0));
        $openHours = app(ChinaTransferService::class)->transferHoursPayload();
        $this->assertTrue($openHours['is_open_now']);
        $this->assertTrue($openHours['in_processing_window']);
        $this->assertNull($openHours['processing_note']);
    }

    public function test_quote_uses_ghs_per_rmb_and_adds_flat_fee(): void
    {
        $this->openService();
        $quote = app(ChinaTransferService::class)->quote(5000);

        $this->assertEquals(5000.0, $quote['ghs_amount']);
        $this->assertEquals(1.85, $quote['ghs_per_rmb']);
        $this->assertEqualsWithDelta(0.541, $quote['rmb_per_ghs'], 0.001);
        $this->assertEqualsWithDelta(2705.0, $quote['rmb_amount'], 0.01);
        $this->assertEquals(50.0, $quote['fee_ghs']);
        $this->assertEquals(5050.0, $quote['total_payable_ghs']);
    }

    public function test_buyer_wallet_opens_china_transfer_hub(): void
    {
        $buyer = User::factory()->create(['role' => UserRole::Buyer, 'china_rmb_enabled' => true]);
        Wallet::create([
            'user_id' => $buyer->id,
            'available_balance' => 80,
            'pending_balance' => 0,
            'total_earnings' => 0,
            'withdrawn_amount' => 0,
        ]);

        $this->actingAs($buyer)
            ->get(route('wallet.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('shop/wallet'));

        $this->actingAs($buyer)
            ->get(route('wallet.china-transfer.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('shop/china-transfer/index')
                ->where('config.channel', 'alipay'));
    }

    public function test_buyer_cannot_create_when_service_is_closed(): void
    {
        $buyer = $this->readyBuyer();

        $this->actingAs($buyer)
            ->post(route('wallet.china-transfer.store'), ['ghs_amount' => 1000, 'payment_pin' => '2468'])
            ->assertSessionHasErrors('ghs_amount');
    }

    public function test_rate_is_locked_when_admin_publishes_a_new_rate(): void
    {
        Storage::fake('public');
        Notification::fake();

        $opened = $this->openService();
        $buyer = $this->readyBuyer();
        $transfer = $this->submitTransfer($buyer, $opened['method']);

        $this->assertEquals(1.85, (float) $transfer->ghs_per_rmb);

        app(ChinaTransferService::class)->publishRate($opened['admin'], [
            'ghs_per_rmb' => 2.00,
            'fee_mode' => 'flat',
            'fee_value' => 50,
            'min_ghs' => 50,
            'max_ghs' => 50000,
        ]);

        $this->assertEquals(1.85, (float) $transfer->fresh()->ghs_per_rmb);
        $this->assertEquals(2.0, (float) app(ChinaTransferService::class)->currentRate()->ghs_per_rmb);
    }

    public function test_complete_allows_optional_rmb_proof_and_then_is_immutable(): void
    {
        Storage::fake('public');
        Notification::fake();

        $opened = $this->openService();
        $buyer = User::factory()->create(['role' => UserRole::Buyer, 'china_rmb_enabled' => true]);
        $admin = $opened['admin'];
        $rate = app(ChinaTransferService::class)->currentRate();

        $transfer = ChinaTransfer::create([
            'reference' => 'CN-TEST-OPTIONAL-1',
            'user_id' => $buyer->id,
            'status' => ChinaTransferStatus::Processing,
            'ghs_amount' => 100,
            'rmb_amount' => 54.05,
            'fee_ghs' => 50,
            'total_payable_ghs' => 150,
            'ghs_per_rmb' => 1.85,
            'fee_mode' => 'flat',
            'fee_value' => 50,
            'rate_id' => $rate?->id,
            'payment_method_id' => $opened['method']->id,
            'funding_source' => 'external',
            'processing_at' => now(),
        ]);

        // Proof is optional — admin can mark sent without a screenshot.
        $this->actingAs($admin)
            ->post(route('admin.china-transfers.sent', $transfer), [
                'rmb_sent_amount' => $transfer->rmb_amount,
                'rmb_transfer_ref' => 'ALI-1',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post(route('admin.china-transfers.complete', $transfer->fresh()))
            ->assertSessionHasNoErrors();

        $this->assertEquals(ChinaTransferStatus::Completed, $transfer->fresh()->status);

        $this->actingAs($admin)
            ->post(route('admin.china-transfers.verify', $transfer->fresh()))
            ->assertSessionHasErrors('status');
    }

    public function test_complete_with_proof_still_works_when_provided(): void
    {
        Storage::fake('public');

        $opened = $this->openService();
        $buyer = User::factory()->create(['role' => UserRole::Buyer, 'china_rmb_enabled' => true]);
        $admin = $opened['admin'];
        $rate = app(ChinaTransferService::class)->currentRate();

        $transfer = ChinaTransfer::create([
            'reference' => 'CN-TEST-PROOF-1',
            'user_id' => $buyer->id,
            'status' => ChinaTransferStatus::Processing,
            'ghs_amount' => 100,
            'rmb_amount' => 54.05,
            'fee_ghs' => 50,
            'total_payable_ghs' => 150,
            'ghs_per_rmb' => 1.85,
            'fee_mode' => 'flat',
            'fee_value' => 50,
            'rate_id' => $rate?->id,
            'payment_method_id' => $opened['method']->id,
            'funding_source' => 'external',
            'processing_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.china-transfers.complete-with-proof', $transfer), [
                'rmb_sent_amount' => $transfer->rmb_amount,
                'proof' => UploadedFile::fake()->image('rmb.png'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertEquals(ChinaTransferStatus::Completed, $transfer->fresh()->status);
        $this->assertTrue($transfer->fresh()->proofs()->where('type', 'rmb_sent')->exists());
    }

    public function test_api_buyer_can_load_config_without_wechat(): void
    {
        $this->openService();
        $buyer = User::factory()->create(['role' => UserRole::Buyer, 'china_rmb_enabled' => true]);
        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/wallet/china-transfer')
            ->assertOk()
            ->assertJsonPath('config.channel', 'alipay')
            ->assertJsonPath('config.channel_label', 'Alipay');
    }

    /**
     * @return array{admin: User, method: ChinaTransferPaymentMethod}
     */
    private function openService(): array
    {
        ChinaTransferSetting::current()->update(['enabled' => true]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        app(ChinaTransferService::class)->publishRate($admin, [
            'ghs_per_rmb' => 1.85,
            'fee_mode' => 'flat',
            'fee_value' => 50,
            'min_ghs' => 50,
            'max_ghs' => 50000,
        ]);
        $method = ChinaTransferPaymentMethod::create([
            'name' => 'MTN MoMo',
            'type' => 'momo',
            'account_name' => 'CityShop',
            'account_number' => '0240000000',
            'instructions' => 'Send the exact amount',
            'proof_required' => true,
            'active' => true,
            'sort_order' => 1,
        ]);

        return ['admin' => $admin, 'method' => $method];
    }

    /** A buyer who can buy RMB: China/RMB on, KYC approved and a payment PIN (2468). */
    private function readyBuyer(): User
    {
        $buyer = User::factory()->create(['role' => UserRole::Buyer, 'china_rmb_enabled' => true]);
        PaymentPinService::set($buyer, '2468');
        KycVerification::create([
            'user_id' => $buyer->id, 'ghana_card_number' => 'GHA-123456789-0', 'full_name' => $buyer->name,
            'front_path' => 'kyc/front/a.jpg', 'back_path' => 'kyc/back/b.jpg',
            'status' => KycStatus::Approved, 'submitted_at' => now(), 'reviewed_at' => now(),
        ]);

        return $buyer;
    }

    private function submitTransfer(User $buyer, ChinaTransferPaymentMethod $method): ChinaTransfer
    {
        $payload = [
            'ghs_amount' => 1000,
            'payment_pin' => '2468',
            'funding_source' => 'external',
            'payment_method_id' => $method->id,
            'fields' => [],
            'files' => [],
        ];

        foreach (ChinaTransferFormField::query()->where('active', true)->get() as $field) {
            if ($field->isFile()) {
                $payload['files'][$field->id] = UploadedFile::fake()->image($field->name.'.jpg');
            } elseif ($field->required) {
                $payload['fields'][$field->id] = $field->type === 'email' ? 'ali@example.com' : 'Test value';
            }
        }

        $this->actingAs($buyer)
            ->post(route('wallet.china-transfer.store'), $payload)
            ->assertRedirect();

        return ChinaTransfer::query()->where('user_id', $buyer->id)->latest('id')->firstOrFail();
    }
}
