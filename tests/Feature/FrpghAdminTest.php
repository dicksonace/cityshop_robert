<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\GsmService;
use App\Models\User;
use App\Services\FrpghCatalogSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FrpghAdminTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-frpgh-admin-secret-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.frpgh.admin_url' => 'https://frpgh.test/api/admin/index.php',
            'services.frpgh.admin_secret' => self::SECRET,
            'services.frpgh.sync_url' => '',
            'services.frpgh.sync_secret' => '',
        ]);
    }

    private function service(string $name, array $attrs = []): GsmService
    {
        return GsmService::query()->create(array_merge([
            'name' => $name,
            'slug' => str($name)->slug().'-'.uniqid(),
            'service_type' => 'imei',
            'price_ghs' => 50,
            'active' => true,
        ], $attrs));
    }

    public function test_only_services_marked_for_frpgh_are_live_in_the_sync_payload(): void
    {
        $shown = $this->service('Samsung FRP', ['show_on_frpgh' => true]);
        $hidden = $this->service('iPhone unlock');
        $disabled = $this->service('Old tool', ['show_on_frpgh' => true, 'active' => false]);
        $credit = $this->service('Credits', ['service_type' => 'credit', 'show_on_frpgh' => true]);

        $payload = app(FrpghCatalogSyncService::class)->buildPayload();
        $byId = collect($payload['services'])->keyBy('id');

        $this->assertTrue($payload['full_snapshot']);
        $this->assertTrue($byId[$shown->id]['active']);
        $this->assertFalse($byId[$hidden->id]['active']);
        $this->assertFalse($byId[$disabled->id]['active']);
        $this->assertFalse($byId->has($credit->id), 'credit services are never sent');
    }

    public function test_admin_api_toggles_frpgh_visibility(): void
    {
        $a = $this->service('A');
        $b = $this->service('B');
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->postJson('/api/v1/admin/frpgh/catalog/visibility', ['ids' => [$a->id, $b->id], 'show' => true])
            ->assertOk()
            ->assertJsonPath('changed', 2);

        $this->assertTrue($a->fresh()->show_on_frpgh);
        $this->getJson('/api/v1/admin/frpgh/catalog')
            ->assertOk()
            ->assertJsonPath('counts.shown', 2);
    }

    public function test_requests_to_frpgh_are_hmac_signed_with_the_admin_name(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => true, 'message' => 'Order completed.', 'data' => ['order' => ['id' => 7]]])]);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'name' => 'Kofi Admin']);
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/frpgh/orders/7/complete', ['result' => 'CODE-123'])
            ->assertOk()
            ->assertJsonPath('message', 'Order completed.');

        Http::assertSent(function (Request $request) {
            $ts = $request->header('X-FRP-Timestamp')[0];
            $expected = hash_hmac('sha256', $ts."\nPOST\n/orders/7/complete\n".$request->body(), self::SECRET);

            return str_contains($request->url(), 'r=%2Forders%2F7%2Fcomplete')
                && $request->header('X-FRP-Signature')[0] === $expected
                && str_contains($request->header('X-FRP-Admin')[0], 'Kofi Admin')
                && $request['result'] === 'CODE-123';
        });
    }

    public function test_frpgh_errors_are_passed_back_without_logging_the_admin_out(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => false, 'message' => 'Invalid signature.'], 401)]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        // 401 from frpgh.com is a server config problem; the app must not treat it as an expired session.
        $this->getJson('/api/v1/admin/frpgh/orders')->assertStatus(502)->assertJsonPath('message', 'Invalid signature.');
    }

    public function test_validation_happens_before_anything_is_sent(): void
    {
        Http::fake();
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->postJson('/api/v1/admin/frpgh/users/3/adjust', ['direction' => 'steal', 'amount' => -5])->assertUnprocessable();
        $this->postJson('/api/v1/admin/frpgh/orders/3/reject', [])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_deleting_a_customer_is_forwarded_with_the_confirm_word(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => true, 'message' => 'Account deleted.', 'data' => []])]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->postJson('/api/v1/admin/frpgh/users/9/delete')->assertOk()->assertJsonPath('message', 'Account deleted.');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'r=%2Fusers%2F9%2Fdelete') && $request['confirm'] === 'DELETE');
    }

    public function test_a_refused_delete_shows_the_reason_from_frpgh(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => false, 'message' => 'This customer still has GH₵5.00. Debit the balance to 0 first, then delete.'], 422)]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->postJson('/api/v1/admin/frpgh/users/9/delete')->assertStatus(422)->assertJsonPath('message', 'This customer still has GH₵5.00. Debit the balance to 0 first, then delete.');

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $this->from('/admin24/frpgh/users/9')->post('/admin24/frpgh/users/9/delete')
            ->assertRedirect('/admin24/frpgh/users/9')->assertSessionHas('error');
    }

    public function test_old_users_move_needs_the_confirm_word_and_previews_safely(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => true, 'message' => 'Moved 2 old users.', 'data' => ['created' => 1, 'merged' => 1, 'credited_ghs' => 40.5, 'errors' => []]])]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->postJson('/api/v1/admin/frpgh/legacy/import', [])->assertUnprocessable();
        Http::assertNothingSent();

        $this->postJson('/api/v1/admin/frpgh/legacy/import', ['confirm' => 'MOVE-OLD-USERS'])->assertOk()->assertJsonPath('created', 1);
        $this->getJson('/api/v1/admin/frpgh/legacy')->assertOk();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'r=%2Flegacy%2Fimport') && $request['confirm'] === 'MOVE-OLD-USERS');
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && str_contains($request->url(), 'r=%2Flegacy%2Fpreview'));
    }

    public function test_old_frpgh_history_is_passed_through(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => true, 'message' => 'OK', 'data' => ['linked' => true, 'items' => [['kind' => 'order', 'title' => 'Samsung FRP', 'amount' => '25']]]])]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->getJson('/api/v1/admin/frpgh/users/4/legacy')->assertOk()->assertJsonPath('items.0.title', 'Samsung FRP');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'r=%2Fusers%2F4%2Flegacy'));
    }

    public function test_google_authenticator_can_be_switched_off_for_a_customer(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => true, 'message' => 'Google Authenticator switched off.', 'data' => []])]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->postJson('/api/v1/admin/frpgh/users/5/2fa-off')->assertOk();
        $this->postJson('/api/v1/admin/frpgh/users/5/pin-reset')->assertOk();
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'r=%2Fusers%2F5%2Fpin-reset') && $request->method() === 'POST');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'r=%2Fusers%2F5%2F2fa-off') && $request->method() === 'POST');
    }

    public function test_non_admins_cannot_reach_frpgh_admin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Buyer]));
        $this->getJson('/api/v1/admin/frpgh/stats')->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => UserRole::Buyer]));
        $this->get('/admin24/frpgh')->assertForbidden();
    }

    public function test_web_admin_pages_render_when_frpgh_is_unreachable(): void
    {
        Http::fake(['frpgh.test/*' => Http::response('Server error', 500)]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        foreach (['/admin24/frpgh', '/admin24/frpgh/orders', '/admin24/frpgh/users', '/admin24/frpgh/funding', '/admin24/frpgh/payments', '/admin24/frpgh/settings', '/admin24/frpgh/catalog', '/admin24/frpgh/legacy'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_frpgh_can_pull_the_catalog_with_a_valid_signature_only(): void
    {
        config(['services.frpgh.sync_secret' => 'pull-secret-0123456789abcdef']);
        $this->service('Samsung FRP', ['show_on_frpgh' => true, 'image' => 'https://cdn.test/frp.png']);

        $this->getJson('/api/v1/frpgh/catalog')->assertUnauthorized();
        $ts = (string) time();
        $this->getJson('/api/v1/frpgh/catalog', ['X-FRP-Timestamp' => $ts, 'X-FRP-Signature' => 'bad'])->assertUnauthorized();
        $old = (string) (time() - 600);
        $this->getJson('/api/v1/frpgh/catalog', ['X-FRP-Timestamp' => $old, 'X-FRP-Signature' => hash_hmac('sha256', $old."\nGET\n/frpgh/catalog\n", 'pull-secret-0123456789abcdef')])->assertUnauthorized();

        $this->getJson('/api/v1/frpgh/catalog', [
            'X-FRP-Timestamp' => $ts,
            'X-FRP-Signature' => hash_hmac('sha256', $ts."\nGET\n/frpgh/catalog\n", 'pull-secret-0123456789abcdef'),
        ])->assertOk()
            ->assertJsonPath('full_snapshot', true)
            ->assertJsonPath('services.0.image_url', 'https://cdn.test/frp.png')
            ->assertJsonPath('services.0.active', true);
    }

    public function test_catalog_pull_is_off_without_a_secret(): void
    {
        $this->getJson('/api/v1/frpgh/catalog')->assertNotFound();
    }

    public function test_admins_can_view_a_funding_screenshot_from_frpgh(): void
    {
        $png = base64_encode('fake-png-bytes');
        Http::fake(['frpgh.test/*' => Http::response(['success' => true, 'message' => 'OK', 'data' => ['mime' => 'image/png', 'data' => $png]])]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->get('/admin24/frpgh/funding/5/proof')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/frpgh/funding/5/proof')->assertOk()->assertJsonPath('mime', 'image/png')->assertJsonPath('data', $png);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'r=%2Ffunding%2F5%2Fproof'));
    }

    public function test_funding_screenshot_must_be_an_image(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => true, 'message' => 'OK', 'data' => ['mime' => 'text/html', 'data' => base64_encode('<script>')]])]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->get('/admin24/frpgh/funding/5/proof')
            ->assertNotFound();
    }

    public function test_admin_alert_settings_are_validated_and_sent_to_frpgh(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => true, 'message' => 'Settings saved.', 'data' => []])]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->postJson('/api/v1/admin/frpgh/settings', ['admin_alert_phones' => '0591456140<script>'])->assertUnprocessable();

        $this->postJson('/api/v1/admin/frpgh/settings', [
            'admin_alert_phones' => '0591456140, +233 24 123 4567',
            'sms_admin_on_order' => true,
            'sms_admin_on_funding' => false,
        ])->assertOk();

        Http::assertSent(fn (Request $r) => $r['admin_alert_phones'] === '0591456140, +233 24 123 4567'
            && $r['sms_admin_on_order'] === '1'
            && $r['sms_admin_on_funding'] === '0');
    }

    public function test_payments_command_switches_methods_on_frpgh(): void
    {
        Http::fake(['frpgh.test/*' => function (Request $r) {
            return $r->method() === 'GET'
                ? Http::response(['success' => true, 'message' => 'OK', 'data' => [
                    'settings' => ['paystack_enabled' => '1', 'manual_enabled' => '1', 'sms_provider' => 'off'],
                    'secrets_set' => ['paystack_secret_key' => true],
                    'methods_live' => ['paystack' => true, 'manual' => true],
                    'encryption_ready' => true,
                ]])
                : Http::response(['success' => true, 'message' => 'Settings saved.', 'data' => []]);
        }]);

        $this->artisan('frpgh:payments', ['--on' => 'paystack,manual', '--off' => 'junipay'])
            ->expectsOutputToContain('Settings saved.')
            ->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r['paystack_enabled'] === '1' && $r['manual_enabled'] === '1' && $r['junipay_enabled'] === '0');

        $this->artisan('frpgh:payments', ['--on' => 'bitcoin'])->assertFailed();
    }

    public function test_admin_dashboard_shows_cached_frpgh_order_counts(): void
    {
        Http::fake(['frpgh.test/*' => Http::response(['success' => true, 'message' => 'ok', 'data' => ['orders_pending' => 3, 'orders_processing' => 2]])]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.frpgh_new_orders', 3)
            ->assertJsonPath('stats.frpgh_processing_orders', 2);
        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        Http::assertSentCount(1); // second load comes from the cache

        // An admin action on an FRPGH order clears the cache.
        $this->postJson('/api/v1/admin/frpgh/orders/5/processing')->assertOk();
        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        Http::assertSentCount(3);
    }

    public function test_admin_dashboard_still_loads_when_frpgh_is_down(): void
    {
        Http::fake(['frpgh.test/*' => Http::response('Server error', 500)]);
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.frpgh_new_orders', null);
        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        Http::assertSentCount(1); // the miss is cached too, so a dead frpgh.com isn't asked every 8 seconds
    }
}
