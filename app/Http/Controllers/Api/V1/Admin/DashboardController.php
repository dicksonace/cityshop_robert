<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\DisputeStatus;
use App\Enums\KycStatus;
use App\Enums\OrderStatus;
use App\Enums\SellerStatus;
use App\Enums\WalletTopUpStatus;
use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\KycVerification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Models\WalletTopUpRequest;
use App\Models\Withdrawal;
use App\Services\ChinaTransferService;
use App\Services\FrpghAdminService;
use App\Services\RmbWalletAdminClient;
use App\Services\GsmToolService;
use App\Services\OrderService;
use App\Services\SellRmbService;
use App\Support\AdminAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request, OrderService $orders, ChinaTransferService $china, SellRmbService $sellRmb, GsmToolService $gsm, FrpghAdminService $frpgh, RmbWalletAdminClient $rmbWallet): JsonResponse
    {
        $alerts = AdminAlerts::forUser($request->user());
        $frpghOrders = $frpgh->orderCounts();
        $rmbWalletCounts = $rmbWallet->counts();

        return response()->json([
            'alerts' => $alerts,
            'stats' => [
                'total_users' => User::count(),
                'total_sellers' => User::where('role', 'seller')->count(),
                'pending_sellers' => SellerProfile::where('status', SellerStatus::Pending)->count(),
                'total_products' => Product::count(),
                'total_orders' => Order::count(),
                'paid_revenue' => (float) Order::where('payment_status', 'paid')->sum('total'),
                'pending_withdrawals' => Withdrawal::whereIn('status', [
                    WithdrawalStatus::Pending,
                    WithdrawalStatus::Processing,
                ])->count(),
                'pending_topups' => WalletTopUpRequest::where('status', WalletTopUpStatus::Pending)->count(),
                'pending_rmb' => $china->pendingAdminCount(),
                'pending_sell_rmb' => $sellRmb->pendingAdminCount(),
                'pending_gsm' => $gsm->pendingAdminCount(),
                'pending_kyc' => KycVerification::where('status', KycStatus::Pending)->count(),
                'open_disputes' => Dispute::where('status', DisputeStatus::Open)->count(),
                'pending_funds' => $orders->pendingFundReleaseItemsQuery()->count(),
                'awaiting_confirmation' => OrderItem::where('status', OrderStatus::AwaitingConfirmation)->count(),
                'unprocessed_orders' => $orders->staleUnprocessedItemsQuery(0)->count(),
                // null = FRPGH not connected / unreachable (app hides the tile)
                'frpgh_new_orders' => $frpghOrders['new'] ?? null,
                'frpgh_processing_orders' => $frpghOrders['processing'] ?? null,
                // null = RMB Wallet not connected / unreachable (app hides the tiles)
                'rmb_wallet' => $rmbWalletCounts,
            ],
            'queues' => [
                'sellers' => SellerProfile::with('user:id,name,email,mobile')
                    ->where('status', SellerStatus::Pending)
                    ->latest()
                    ->limit(5)
                    ->get()
                    ->map(fn (SellerProfile $seller) => [
                        'id' => $seller->id,
                        'store_name' => $seller->displayName(),
                        'status' => $seller->status?->value,
                        'created_at' => $seller->created_at?->toIso8601String(),
                        'user' => $seller->user ? [
                            'id' => $seller->user->id,
                            'name' => $seller->user->name,
                            'mobile' => $seller->user->mobile,
                        ] : null,
                    ]),
                'withdrawals' => Withdrawal::with('user:id,name,role,mobile')
                    ->whereIn('status', [WithdrawalStatus::Pending, WithdrawalStatus::Processing])
                    ->latest()
                    ->limit(8)
                    ->get()
                    ->map(fn (Withdrawal $w) => [
                        'id' => $w->id,
                        'reference' => (string) $w->id,
                        'amount' => (float) $w->amount,
                        'network' => $w->network,
                        'network_label' => match ((string) ($w->network ?? '')) {
                            'mtn' => 'MTN Mobile Money',
                            'telecel', 'vodafone' => 'Telecel Cash',
                            'airteltigo' => 'AirtelTigo Money',
                            default => (string) ($w->network ?: '—'),
                        },
                        'momo_number' => $w->momo_number,
                        'status' => $w->status?->value ?? 'pending',
                        'status_label' => match ($w->status) {
                            WithdrawalStatus::Processing => 'processing',
                            WithdrawalStatus::Paid => 'paid',
                            WithdrawalStatus::Rejected => 'rejected',
                            default => 'pending',
                        },
                        'created_at' => $w->created_at?->toIso8601String(),
                        'user' => $w->user ? [
                            'name' => $w->user->name,
                            'role' => $w->user->role?->value,
                        ] : null,
                    ]),
            ],
        ]);
    }
}
