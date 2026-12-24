<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\RmbWalletAdminClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * RMB Wallet (rmb-wallet.net) section of the admin app, proxied to its signed admin API.
 * Lists return { data: [...], meta: {...} }; details return the record(s); actions return { message, ... }.
 * Errors come back with RMB Wallet's message and a 4xx/5xx status.
 */
class RmbWalletController extends Controller
{
    /** Allowed actions per resource, and what each action needs from the app. */
    private const ACTIONS = [
        'users' => [
            'approve' => [],
            'reject' => ['reason' => ['required', 'string', 'max:500']],
            'block' => ['reason' => ['required', 'string', 'max:500']],
            'unblock' => [],
            'authoff' => [], // Google Authenticator off (customer lost their phone)
            'pinreset' => [], // clear the transfer PIN (customer can't get the SMS code)
            'funds' => [ // like Add Funds in the web admin; a minus amount removes funds
                'currency' => ['required', 'in:GHS,RMB,RMB_USDT,USDT'],
                'amount' => ['required', 'numeric', 'not_in:0', 'between:-1000000,1000000'],
                'reason' => ['required', 'string', 'max:500'],
            ],
        ],
        'deposits' => [
            'approve' => [],
            'reject' => ['note' => ['required', 'string', 'max:500']],
            'amount' => ['amount' => ['required', 'numeric', 'min:0.01', 'max:1000000']],
        ],
        // 'file' = receipt / payout screenshot (or rejection evidence), sent on as base64.
        'transfers' => [
            'processing' => [],
            'sync' => [], // "Sync Transaction Status" in the web admin
            'complete' => ['note' => ['nullable', 'string', 'max:500'], 'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,pdf', 'max:5120']],
            'reject' => ['note' => ['required', 'string', 'max:500'], 'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,pdf', 'max:5120']],
        ],
        'withdrawals' => [
            'complete' => ['reference' => ['nullable', 'string', 'max:190'], 'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,pdf', 'max:5120']],
            'reject' => ['reason' => ['required', 'string', 'max:500'], 'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,pdf', 'max:5120']],
        ],
        'usdt-withdrawals' => [
            'processing' => [],
            'complete' => ['tx_hash' => ['nullable', 'string', 'max:190'], 'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,pdf', 'max:5120']],
            'reject' => ['reason' => ['required', 'string', 'max:500']],
        ],
        'rmb-sells' => [
            'processing' => [],
            'complete' => ['note' => ['nullable', 'string', 'max:500'], 'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,pdf', 'max:5120']],
            'proof' => ['file' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp,pdf', 'max:5120']],
            'reject' => ['note' => ['required', 'string', 'max:500']],
        ],
    ];

    /** Settings the app can change; RMB Wallet checks the same list. */
    private const SETTINGS = [
        'ghs_to_rmb_rate', 'rmb_to_ghs_rate', 'usdt_to_rmb_rate', 'rmb_to_usdt_rate',
        'min_deposit_amount', 'max_deposit_amount', 'online_deposit_min_amount', 'online_deposit_max_amount',
        'manual_payment_enabled', 'manual_payment_provider', 'manual_payment_number', 'manual_payment_account_name',
        'usdt_deposit_enabled', 'usdt_wallet_address', 'usdt_network', 'binance_id', 'min_usdt_deposit', 'usdt_withdrawal_fee',
        'ghs_deposit_locked', 'ghs_deposit_lock_message', 'ghs_auto_deposit_locked', 'ghs_auto_deposit_lock_message',
        'usdt_deposit_locked', 'usdt_deposit_lock_message',
        'paystack_enabled', 'flutterwave_enabled', 'blupay_enabled', 'junipay_enabled',
    ];

    public function __construct(private readonly RmbWalletAdminClient $rmb) {}

    public function stats(): JsonResponse
    {
        $r = $this->rmb->get('/stats');

        return $r['ok'] ? response()->json(['stats' => $r['data']]) : $this->error($r);
    }

    public function index(Request $request, string $resource): JsonResponse
    {
        $query = $request->only(['q', 'status', 'type', 'currency', 'user_id', 'page', 'per_page']);
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']); // the app's "All" chip
        }
        // On the transactions list the app's chips are transaction types.
        if ($resource === 'transactions' && in_array($query['status'] ?? '', ['deposit', 'usdt_deposit', 'conversion', 'usdt_conversion', 'transfer', 'withdrawal', 'usdt_withdrawal', 'rmb_sell', 'refund'], true)) {
            $query['type'] = $query['status'];
            unset($query['status']);
        }
        // ...and the status dropdown on that screen comes as tx_status.
        if ($resource === 'transactions') {
            unset($query['status']);
            $txStatus = (string) $request->query('tx_status', '');
            if (preg_match('/^[a-z_]{2,30}$/', $txStatus)) {
                $query['status'] = $txStatus;
            }
        }
        $r = $this->rmb->get('/'.$resource, $query + ['per_page' => $query['per_page'] ?? 25]);
        if (! $r['ok']) {
            return $this->error($r);
        }

        return response()->json(['data' => $r['data']['data'] ?? [], 'meta' => $r['data']['meta'] ?? null]);
    }

    public function show(string $resource, int $id): JsonResponse
    {
        return $this->pass($this->rmb->get('/'.$resource.'/'.$id));
    }

    public function action(Request $request, string $resource, int $id, string $action): JsonResponse
    {
        $rules = self::ACTIONS[$resource][$action] ?? null;
        abort_if($rules === null, 404);

        $remote = ['authoff' => '2fa-off', 'pinreset' => 'pin-reset'][$action] ?? $action;
        $body = $rules ? $request->validate($rules) : [];
        unset($body['file']);
        if ($request->hasFile('file')) {
            $body['file_b64'] = base64_encode((string) file_get_contents($request->file('file')->getRealPath()));
            $body['file_name'] = $request->file('file')->getClientOriginalName();
        }

        return $this->pass($this->rmb->post('/'.$resource.'/'.$id.'/'.$remote, $body));
    }

    /** The latest manual fund additions (Add Funds page of the web admin). */
    public function recentFunds(): JsonResponse
    {
        return $this->pass($this->rmb->get('/funds/recent'));
    }

    /** New Alipay QR picture for Sell RMB. */
    public function updateSellQr(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        return $this->pass($this->rmb->post('/settings/rmb-sell-qr', [
            'file_b64' => base64_encode((string) file_get_contents($request->file('file')->getRealPath())),
            'file_name' => $request->file('file')->getClientOriginalName(),
        ]));
    }

    /** Rates, deposit limits, MoMo account, USDT and deposit locks, plus the Sell RMB setup. */
    public function settings(): JsonResponse
    {
        return $this->pass($this->rmb->get('/settings'));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'settings.*' => ['nullable', 'max:500'],
        ]);
        $unknown = array_diff(array_keys($data['settings']), self::SETTINGS);
        if ($unknown) {
            return response()->json(['message' => 'These settings can only be changed in the RMB Wallet web admin: '.implode(', ', $unknown)], 422);
        }

        return $this->pass($this->rmb->post('/settings', ['settings' => array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : (string) $v, $data['settings'])]));
    }

    public function updateSellSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'alipay_account_name' => ['required_if:enabled,true,1', 'nullable', 'string', 'max:190'],
            'alipay_account_id' => ['nullable', 'string', 'max:190'],
            'rmb_to_ghs_rate' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'min_rmb_amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['enabled'] = $data['enabled'] ? 1 : 0;

        return $this->pass($this->rmb->post('/settings/rmb-sell', $data));
    }

    /** An uploaded image from RMB Wallet (ID card, payment proof, Alipay QR, receipt) as base64. */
    public function file(Request $request): JsonResponse
    {
        $data = $request->validate(['path' => ['required', 'string', 'max:255', 'regex:#^uploads/[A-Za-z0-9_./ -]+$#', 'not_regex:#\.\.#']]);

        return $this->pass($this->rmb->get('/file', ['path' => $data['path']]));
    }

    private function pass(array $r): JsonResponse
    {
        return $r['ok'] ? response()->json(['message' => $r['message']] + $r['data']) : $this->error($r);
    }

    private function error(array $r): JsonResponse
    {
        $status = $r['status'] >= 400 ? $r['status'] : 502;
        // A 401 from RMB Wallet means a bad shared secret, not an expired admin session in the app.
        if ($status === 401) {
            $status = 502;
        }

        return response()->json(['message' => $r['message'] ?: 'RMB Wallet request failed.'], $status);
    }
}
