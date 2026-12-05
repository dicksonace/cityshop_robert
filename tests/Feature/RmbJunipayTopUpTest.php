<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\PlatformSettings;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RmbJunipayTopUpTest extends TestCase
{
    use RefreshDatabase;

    public function test_rmb_credit_from_verified_top_up_updates_balance_and_is_idempotent(): void
    {
        $buyer = User::factory()->create(['role' => UserRole::Buyer]);
        WalletService::ensure($buyer)->update(['rmb_balance' => 10]);

        $ok = WalletService::creditRmbFromVerifiedTopUp(
            $buyer->id,
            25.5,
            'TEST-RMB-TOPUP-1',
            'momo',
            notify: false,
        );

        $this->assertTrue($ok);
        $this->assertEqualsWithDelta(
            35.5,
            (float) WalletService::ensure($buyer->fresh())->rmb_balance,
            0.01,
        );

        $again = WalletService::creditRmbFromVerifiedTopUp(
            $buyer->id,
            25.5,
            'TEST-RMB-TOPUP-1',
            'momo',
            notify: false,
        );

        $this->assertFalse($again);
        $this->assertEqualsWithDelta(
            35.5,
            (float) WalletService::ensure($buyer->fresh())->rmb_balance,
            0.01,
        );
    }

    public function test_rmb_junipay_init_requires_admin_switch(): void
    {
        PlatformSettings::saveJunipaySettings([
            'collections_enabled' => true,
            'rmb_collections_enabled' => false,
        ]);

        $buyer = User::factory()->create([
            'role' => UserRole::Buyer,
            'china_rmb_enabled' => true,
        ]);
        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/wallet/junipay/initialize', [
            'amount' => 20,
            'method' => 'momo',
            'wallet_currency' => 'RMB',
        ])->assertStatus(503);
    }
}
