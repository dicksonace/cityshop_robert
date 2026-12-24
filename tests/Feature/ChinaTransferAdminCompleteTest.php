<?php

namespace Tests\Feature;

use App\Enums\ChinaTransferStatus;
use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\ChinaTransfer;
use App\Models\ChinaTransferFormField;
use App\Models\ChinaTransferSetting;
use App\Models\KycVerification;
use App\Models\User;
use App\Models\Wallet;
use App\Services\ChinaTransferService;
use App\Services\PaymentPinService;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Buy RMB (China transfer) end to end the way the apps do it: the customer pays from the
 * CityShop wallet through the mobile API, the admin finishes it through the admin app API.
 */
class ChinaTransferAdminCompleteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Notification::fake();
        PlatformSettings::setChinaRmbGloballyEnabled(true);
        ChinaTransferSetting::current()->update(['enabled' => true]);

        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        app(ChinaTransferService::class)->publishRate($this->admin, [
            'ghs_per_rmb' => 1.85, 'fee_mode' => 'flat', 'fee_value' => 50, 'min_ghs' => 50, 'max_ghs' => 50000,
        ]);

        $this->buyer = User::factory()->create(['role' => UserRole::Buyer, 'china_rmb_enabled' => true]);
        PaymentPinService::set($this->buyer, '2468');
        KycVerification::create([
            'user_id' => $this->buyer->id, 'ghana_card_number' => 'GHA-123456789-0', 'full_name' => $this->buyer->name,
            'front_path' => 'kyc/front/a.jpg', 'back_path' => 'kyc/back/b.jpg',
            'status' => KycStatus::Approved, 'submitted_at' => now(), 'reviewed_at' => now(),
        ]);
        Wallet::create(['user_id' => $this->buyer->id, 'available_balance' => 2000, 'pending_balance' => 0, 'total_earnings' => 0, 'withdrawn_amount' => 0]);
    }

    private function balance(): float
    {
        return (float) Wallet::where('user_id', $this->buyer->id)->value('available_balance');
    }

    /** Customer buys RMB from the wallet through the mobile app API. */
    private function buy(float $ghs = 500): ChinaTransfer
    {
        $payload = ['ghs_amount' => $ghs, 'payment_pin' => '2468', 'funding_source' => 'ghs_wallet', 'fields' => [], 'files' => []];
        foreach (ChinaTransferFormField::query()->where('active', true)->get() as $field) {
            if ($field->isFile()) {
                $payload['files'][$field->id] = UploadedFile::fake()->image($field->name.'.jpg');
            } elseif ($field->required) {
                $payload['fields'][$field->id] = $field->type === 'email' ? 'ali@example.com' : 'Test value';
            }
        }
        Sanctum::actingAs($this->buyer);
        $this->postJson('/api/v1/wallet/china-transfer', $payload)->assertCreated();

        return ChinaTransfer::query()->where('user_id', $this->buyer->id)->latest('id')->firstOrFail();
    }

    public function test_wallet_purchase_is_completed_from_the_admin_app_with_a_screenshot(): void
    {
        $transfer = $this->buy(500);
        $paid = (float) $transfer->total_payable_ghs;
        $this->assertEqualsWithDelta(2000 - $paid, $this->balance(), 0.001);

        Sanctum::actingAs($this->admin);
        $this->post('/api/v1/admin/china-transfers/'.$transfer->id.'/complete-with-proof', [
            'rmb_sent_amount' => (string) $transfer->rmb_amount,
            'proof' => UploadedFile::fake()->image('alipay.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $transfer->refresh();
        $this->assertSame(ChinaTransferStatus::Completed, $transfer->status);
        $this->assertTrue($transfer->proofs()->where('type', 'rmb_sent')->exists());
        $this->assertEqualsWithDelta(2000 - $paid, $this->balance(), 0.001, 'completing must not refund or charge again');

        // Finished transfers cannot be failed afterwards (no refund on a completed transfer).
        $this->postJson('/api/v1/admin/china-transfers/'.$transfer->id.'/fail', ['reason' => 'late'])->assertStatus(422);
        $this->assertEqualsWithDelta(2000 - $paid, $this->balance(), 0.001);
    }

    public function test_wallet_purchase_completes_without_a_screenshot(): void
    {
        $transfer = $this->buy(300);

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/china-transfers/'.$transfer->id.'/complete-with-proof', ['rmb_sent_amount' => (string) $transfer->rmb_amount])
            ->assertOk();

        $this->assertSame(ChinaTransferStatus::Completed, $transfer->fresh()->status);
    }

    public function test_step_by_step_sent_then_complete(): void
    {
        $transfer = $this->buy(300);

        Sanctum::actingAs($this->admin);
        $this->post('/api/v1/admin/china-transfers/'.$transfer->id.'/sent', [
            'rmb_sent_amount' => (string) $transfer->rmb_amount,
            'proof' => UploadedFile::fake()->image('alipay.png'),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(ChinaTransferStatus::RmbSent, $transfer->fresh()->status);

        $this->postJson('/api/v1/admin/china-transfers/'.$transfer->id.'/complete')->assertOk();
        $this->assertSame(ChinaTransferStatus::Completed, $transfer->fresh()->status);
    }

    public function test_failed_wallet_purchase_refunds_the_customer_once(): void
    {
        $transfer = $this->buy(500);

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/china-transfers/'.$transfer->id.'/fail', ['reason' => 'Alipay account wrong'])->assertOk();
        $this->assertSame(ChinaTransferStatus::TransferFailed, $transfer->fresh()->status);
        $this->assertEqualsWithDelta(2000, $this->balance(), 0.001);

        $this->postJson('/api/v1/admin/china-transfers/'.$transfer->id.'/fail', ['reason' => 'again'])->assertStatus(422);
        $this->assertEqualsWithDelta(2000, $this->balance(), 0.001, 'no double refund');
    }
}
