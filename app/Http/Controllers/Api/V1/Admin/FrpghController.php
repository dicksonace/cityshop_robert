<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\GsmServiceType;
use App\Http\Controllers\Controller;
use App\Services\FrpghAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * FRPGH section for the admin app: same operations as the web panel, as JSON.
 * List endpoints return { data: [...], meta: {...} }; actions return { message, ... }.
 * Errors from frpgh.com come back with its HTTP status and { message }.
 */
class FrpghController extends Controller
{
    public function __construct(private readonly FrpghAdminService $frpgh) {}

    public function stats(): JsonResponse
    {
        $r = $this->frpgh->client()->get('/stats');
        if (! $r['ok']) {
            return $this->error($r);
        }

        return response()->json(['stats' => $r['data'], 'catalog' => array_diff_key($this->frpgh->catalog(), ['services' => true])]);
    }

    public function users(Request $request): JsonResponse
    {
        return $this->list('/users', $request->only(['q', 'status', 'page', 'per_page']));
    }

    public function user(int $id): JsonResponse
    {
        return $this->pass($this->frpgh->client()->get('/users/'.$id));
    }

    public function userStatus(Request $request, int $id): JsonResponse
    {
        return $this->pass($this->frpgh->client()->post('/users/'.$id.'/status', $request->validate(FrpghAdminService::rules('user.status'))));
    }

    public function userAdjust(Request $request, int $id): JsonResponse
    {
        return $this->pass($this->frpgh->client()->post('/users/'.$id.'/adjust', $request->validate(FrpghAdminService::rules('user.adjust'))));
    }

    /** Old FRPGH history (orders, top-ups, withdrawals), read live from the old database by frpgh.com. */
    public function userLegacy(int $id): JsonResponse
    {
        return $this->pass($this->frpgh->client()->get('/users/'.$id.'/legacy', [], 60));
    }

    /** Customer lost their phone: switch their Google Authenticator off on frpgh.com. */
    public function userTwoFactorOff(int $id): JsonResponse
    {
        return $this->pass($this->frpgh->client()->post('/users/'.$id.'/2fa-off'));
    }

    /** Customer can't get the SMS code: clear their order PIN (they create a new one with their password). */
    public function userPinReset(int $id): JsonResponse
    {
        return $this->pass($this->frpgh->client()->post('/users/'.$id.'/pin-reset'));
    }

    /** Deletes the customer on frpgh.com; refused there while they have a balance or open work. */
    public function userDelete(int $id): JsonResponse
    {
        $result = $this->frpgh->client()->post('/users/'.$id.'/delete', ['confirm' => 'DELETE']);
        FrpghAdminService::forgetOrderCounts();

        return $this->pass($result);
    }

    /** Old FRPGH database: what the one-time move would bring over (nothing is changed). */
    public function legacy(): JsonResponse
    {
        return $this->pass($this->frpgh->client()->get('/legacy/preview', [], 120));
    }

    /** Moves old FRPGH users and balances into the new site. Safe to run again: moved accounts are skipped. */
    public function legacyImport(Request $request): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'in:MOVE-OLD-USERS']]);

        return $this->pass($this->frpgh->client()->post('/legacy/import', ['confirm' => 'MOVE-OLD-USERS'], 300));
    }

    public function funding(Request $request): JsonResponse
    {
        return $this->list('/funding', $request->only(['q', 'page', 'per_page']) + ['status' => $request->input('status', 'pending')]);
    }

    public function fundingAction(Request $request, int $id, string $action): JsonResponse
    {
        abort_unless(in_array($action, ['approve', 'reject'], true), 404);

        return $this->pass($this->frpgh->client()->post('/funding/'.$id.'/'.$action, $request->validate(FrpghAdminService::rules('funding.'.$action))));
    }

    public function fundingProof(int $id): JsonResponse
    {
        $proof = $this->frpgh->fundingProof($id);

        return $proof === null
            ? response()->json(['message' => 'No screenshot for this request.'], 404)
            : response()->json($proof);
    }

    public function orders(Request $request): JsonResponse
    {
        return $this->list('/orders', $request->only(['q', 'status', 'page', 'per_page']));
    }

    public function order(int $id): JsonResponse
    {
        return $this->pass($this->frpgh->client()->get('/orders/'.$id));
    }

    public function orderAction(Request $request, int $id, string $action): JsonResponse
    {
        abort_unless(in_array($action, ['processing', 'complete', 'reject'], true), 404);

        $result = $this->frpgh->client()->post('/orders/'.$id.'/'.$action, $request->validate(FrpghAdminService::rules('order.'.$action)));
        FrpghAdminService::forgetOrderCounts();

        return $this->pass($result);
    }

    public function payments(Request $request): JsonResponse
    {
        $query = $request->only(['q', 'source', 'status', 'direction', 'user_id', 'page', 'per_page']);
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']); // the app's "All" chip
        }

        return $this->list('/transactions', $query);
    }

    public function recheck(int $id): JsonResponse
    {
        return $this->pass($this->frpgh->client()->post('/transactions/'.$id.'/recheck'));
    }

    public function catalog(Request $request): JsonResponse
    {
        $type = $request->string('type')->toString();
        $type = GsmServiceType::tryFrom($type) && $type !== GsmServiceType::Credit->value ? $type : null;

        return response()->json($this->frpgh->catalog($type, $request->string('q')->toString() ?: null));
    }

    public function catalogVisibility(Request $request): JsonResponse
    {
        $v = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer'], 'show' => ['required', 'boolean']]);
        $n = $this->frpgh->setVisibility(array_map('intval', $v['ids']), (bool) $v['show']);

        return response()->json(['message' => $n === 0 ? 'Nothing changed.' : ($v['show'] ? "$n service(s) now showing on FRPGH." : "$n service(s) hidden from FRPGH."), 'changed' => $n]);
    }

    public function catalogSync(): JsonResponse
    {
        $r = $this->frpgh->syncNow();

        return response()->json(['message' => $r['message']], $r['ok'] ? 200 : 502);
    }

    public function settings(): JsonResponse
    {
        return $this->pass($this->frpgh->client()->get('/settings'));
    }

    public function settingsUpdate(Request $request): JsonResponse
    {
        return $this->pass($this->frpgh->client()->post('/settings', FrpghAdminService::settingsPayload($request->validate(FrpghAdminService::rules('settings')))));
    }

    public function settingsImport(): JsonResponse
    {
        return $this->pass($this->frpgh->importCityUnlockKeys());
    }

    public function settingsTest(Request $request, string $what): JsonResponse
    {
        abort_unless(in_array($what, ['sms', 'junipay'], true), 404);
        $body = $what === 'sms' ? $request->validate(['phone' => ['required', 'string', 'max:20']]) : [];

        return $this->pass($this->frpgh->client()->post('/settings/test-'.$what, $body));
    }

    private function list(string $route, array $query): JsonResponse
    {
        $r = $this->frpgh->client()->get($route, $query + ['per_page' => $query['per_page'] ?? 25]);
        if (! $r['ok']) {
            return $this->error($r);
        }

        return response()->json(['data' => $r['data']['data'] ?? [], 'meta' => $r['data']['meta'] ?? null]);
    }

    private function pass(array $r): JsonResponse
    {
        return $r['ok'] ? response()->json(['message' => $r['message']] + $r['data']) : $this->error($r);
    }

    private function error(array $r): JsonResponse
    {
        $status = $r['status'] >= 400 ? $r['status'] : 502;
        // A 401 from frpgh.com means a bad shared secret, not an expired admin session in the app.
        if ($status === 401) {
            $status = 502;
        }

        return response()->json(['message' => $r['message'] ?: 'FRPGH request failed.'], $status);
    }
}
