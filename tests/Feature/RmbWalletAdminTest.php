<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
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
        $this->postJson('/api/v1/admin/rmb-wallet/withdrawals/3/complete', [])->assertStatus(422)->assertJsonValidationErrors('reference');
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
    }

    public function test_non_admins_cannot_reach_rmb_wallet(): void
    {
        Http::fake();
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Buyer]));

        $this->getJson('/api/v1/admin/rmb-wallet/users')->assertForbidden();
        Http::assertNothingSent();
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
