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
        ],
        'deposits' => [
            'approve' => [],
            'reject' => ['note' => ['required', 'string', 'max:500']],
            'amount' => ['amount' => ['required', 'numeric', 'min:0.01', 'max:1000000']],
        ],
        'transfers' => [
            'processing' => [],
            'complete' => ['note' => ['nullable', 'string', 'max:500']],
            'reject' => ['note' => ['required', 'string', 'max:500']],
        ],
        'withdrawals' => [
            'complete' => ['reference' => ['required', 'string', 'max:190']],
            'reject' => ['reason' => ['required', 'string', 'max:500']],
        ],
        'rmb-sells' => [
            'processing' => [],
            'complete' => ['note' => ['nullable', 'string', 'max:500']],
            'reject' => ['note' => ['required', 'string', 'max:500']],
        ],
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
        if ($resource === 'transactions' && in_array($query['status'] ?? '', ['deposit', 'usdt_deposit', 'conversion', 'transfer', 'withdrawal', 'rmb_sell'], true)) {
            $query['type'] = $query['status'];
            unset($query['status']);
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

        return $this->pass($this->rmb->post('/'.$resource.'/'.$id.'/'.$action, $rules ? $request->validate($rules) : []));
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
