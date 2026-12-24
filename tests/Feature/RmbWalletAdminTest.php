<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RmbWalletAdminTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-rmb-wallet-admin-secret-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.rmbwallet.admin_url' => 'https://rmb.test/api/admin/index.php',
            'services.rmbwallet.admin_secret' => self::SECRET,
            'services.frpgh.admin_url' => '',
            'services.frpgh.admin_secret' => '',
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'name' => 'Ama Admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_actions_are_signed_and_forwarded_with_the_admin_name(): void
    {
        Http::fake(['rmb.test/*' => Http::response(['success' => true, 'message' => 'Deposit #5 approved!', 'data' => []])]);
        $this->admin();

        $this->postJson('/api/v1/admin/rmb-wallet/deposits/5/approve')
            ->assertOk()
            ->assertJsonPath('message', 'Deposit #5 approved!');

        Http::assertSent(function (Request $r) {
            $ts = $r->header('X-RMB-Timestamp')[0] ?? '';
            $expected = hash_hmac('sha256', $ts."\nPOST\n/deposits/5/approve\n".$r->body(), self::SECRET);

            return str_contains($r->url(), 'r=%2Fdeposits%2F5%2Fapprove')
                && hash_equals($expected, $r->header('X-RMB-Signature')[0] ?? '')
                && str_contains($r->header('X-RMB-Admin')[0] ?? '', 'Ama Admin');
        });
    }

    public function test_a_refused_action_comes_back_as_an_error_with_rmb_wallets_message(): void
    {
        // The web admin handlers answer HTTP 200 with success=false.
        Http::fake(['rmb.test/*' => Http::response(['success' => false, 'message' => 'Deposit has already been processed', 'data' => []])]);
        $this->admin();

        $this->postJson('/api/v1/admin/rmb-wallet/deposits/5/approve')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Deposit has already been processed');
    }

    public function test_validation_happens_before_anything_is_sent(): void
    {
        Http::fake();
        $this->admin();

        $this->postJson('/api/v1/admin/rmb-wallet/users/3/reject', [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson('/api/v1/admin/rmb-wallet/withdrawals/3/reject', [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson('/api/v1/admin/rmb-wallet/deposits/3/delete')->assertNotFound();
        $this->getJson('/api/v1/admin/rmb-wallet/file?path=../include/config.php')->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_lists_pass_filters_and_drop_the_all_chip(): void
    {
        Http::fake(['rmb.test/*' => Http::response(['success' => true, 'message' => 'ok', 'data' => ['data' => [['id' => 1]], 'meta' => ['total' => 1]]])]);
        $this->admin();

        $this->getJson('/api/v1/admin/rmb-wallet/transactions?status=all&type=deposit&q=DEP')
            ->assertOk()
            ->assertJsonPath('data.0.id', 1)
            ->assertJsonPath('meta.total', 1);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'type=deposit') && str_contains($r->url(), 'q=DEP') && ! str_contains($r->url(), 'status='));
        $this->getJson('/api/v1/admin/rmb-wallet/transactions?status=usdt_withdrawal&tx_status=completed&currency=USDT')->assertOk();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'type=usdt_withdrawal') && str_contains($r->url(), 'status=completed') && str_contains($r->url(), 'currency=USDT'));
    }

    public function test_non_admins_cannot_reach_rmb_wallet(): void
    {
        Http::fake();
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Buyer]));

        $this->getJson('/api/v1/admin/rmb-wallet/users')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_a_receipt_picture_is_sent_on_as_base64_in_the_signed_body(): void
    {
        Http::fake(['rmb.test/*' => Http::response(['success' => true, 'message' => 'Transfer #9 has been marked as Completed.', 'data' => []])]);
        $this->admin();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $file = UploadedFile::fake()->createWithContent('receipt.png', $png);

        $this->post('/api/v1/admin/rmb-wallet/transfers/9/complete', ['note' => 'Sent', 'file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message', 'Transfer #9 has been marked as Completed.');

        Http::assertSent(function (Request $r) use ($png) {
            $ts = $r->header('X-RMB-Timestamp')[0] ?? '';
            $expected = hash_hmac('sha256', $ts."\nPOST\n/transfers/9/complete\n".$r->body(), self::SECRET);

            return hash_equals($expected, $r->header('X-RMB-Signature')[0] ?? '')
                && $r['note'] === 'Sent'
                && $r['file_b64'] === base64_encode($png)
                && $r['file_name'] === 'receipt.png'
                && ! isset($r['file']);
        });
    }

    public function test_usdt_withdrawals_funds_proof_and_google_authenticator_off(): void
    {
        Http::fake(['rmb.test/*' => Http::response(['success' => true, 'message' => 'Done', 'data' => []])]);
        $this->admin();

        $this->postJson('/api/v1/admin/rmb-wallet/usdt-withdrawals/4/reject', [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson('/api/v1/admin/rmb-wallet/rmb-sells/4/proof', [])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->postJson('/api/v1/admin/rmb-wallet/users/4/funds', ['currency' => 'EUR', 'amount' => 0])->assertStatus(422)->assertJsonValidationErrors(['currency', 'amount', 'reason']);
        Http::assertNothingSent();

        $this->postJson('/api/v1/admin/rmb-wallet/usdt-withdrawals/4/complete', [])->assertOk(); // TxID optional, like the web
        $this->postJson('/api/v1/admin/rmb-wallet/withdrawals/4/complete', [])->assertOk(); // MoMo reference optional too
        $this->postJson('/api/v1/admin/rmb-wallet/transfers/4/sync')->assertOk();
        $this->getJson('/api/v1/admin/rmb-wallet/funds/recent')->assertOk();
        $this->postJson('/api/v1/admin/rmb-wallet/users/4/funds', ['currency' => 'GHS', 'amount' => -20, 'reason' => 'Correction'])->assertOk();
        $this->postJson('/api/v1/admin/rmb-wallet/users/4/authoff')->assertOk();
        $this->postJson('/api/v1/admin/rmb-wallet/users/4/pinreset')->assertOk();
        $this->getJson('/api/v1/admin/rmb-wallet/usdt-withdrawals?status=open')->assertOk();

        $routes = [];
        Http::assertSent(function (Request $r) use (&$routes) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $routes[] = $q['r'] ?? '';

            return true;
        });
        $this->assertSame(['/usdt-withdrawals/4/complete', '/withdrawals/4/complete', '/transfers/4/sync', '/funds/recent', '/users/4/funds', '/users/4/2fa-off', '/users/4/pin-reset', '/usdt-withdrawals'], $routes);
    }

    public function test_settings_only_allow_the_listed_keys(): void
    {
        Http::fake(['rmb.test/*' => Http::response(['success' => true, 'message' => 'Settings updated successfully', 'data' => []])]);
        $this->admin();

        $this->postJson('/api/v1/admin/rmb-wallet/settings', ['settings' => ['paystack_secret_key' => 'x']])
            ->assertStatus(422)
            ->assertJsonPath('message', 'These settings can only be changed in the RMB Wallet web admin: paystack_secret_key');
        $this->postJson('/api/v1/admin/rmb-wallet/settings/rmb-sell', ['enabled' => true, 'rmb_to_ghs_rate' => 0])->assertStatus(422)
            ->assertJsonValidationErrors(['alipay_account_name', 'rmb_to_ghs_rate', 'min_rmb_amount']);
        Http::assertNothingSent();

        $this->postJson('/api/v1/admin/rmb-wallet/settings', ['settings' => ['ghs_to_rmb_rate' => 0.55, 'usdt_deposit_enabled' => false]])->assertOk();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'r=%2Fsettings') && $r['settings'] === ['ghs_to_rmb_rate' => '0.55', 'usdt_deposit_enabled' => '0']);
    }

    public function test_dashboard_shows_cached_counts_and_hides_them_when_rmb_wallet_is_down(): void
    {
        Http::fakeSequence('rmb.test/*')
            ->push(['success' => true, 'message' => 'ok', 'data' => ['users_pending' => 2, 'deposits_pending' => 4, 'transfers_open' => 1, 'withdrawals_open' => 0, 'rmb_sells_open' => 3]])
            ->push(['success' => true, 'message' => 'Done', 'data' => []])
            ->push('down', 500);
        $this->admin();

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.rmb_wallet.users_pending', 2)
            ->assertJsonPath('stats.rmb_wallet.deposits_pending', 4);
        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        Http::assertSentCount(1); // cached

        $this->postJson('/api/v1/admin/rmb-wallet/users/1/approve')->assertOk(); // an action clears the cache
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('stats.rmb_wallet', null);
        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        Http::assertSentCount(3); // the failure is cached too
    }
}
