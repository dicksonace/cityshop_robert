<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GsmServiceType;
use App\Http\Controllers\Controller;
use App\Services\FrpghAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * FRPGH (frpgh.com) admin section of the CityUnlock web panel.
 * Customers, wallets, orders and payment settings live on frpgh.com; we manage them over its signed admin API.
 */
class FrpghController extends Controller
{
    public function __construct(private readonly FrpghAdminService $frpgh) {}

    public function index(): Response
    {
        $client = $this->frpgh->client();
        $stats = $client->get('/stats');
        $orders = $stats['ok'] ? $client->get('/orders', ['status' => 'pending', 'per_page' => 8]) : null;
        $funding = $stats['ok'] ? $client->get('/funding', ['status' => 'pending', 'per_page' => 8]) : null;

        return Inertia::render('admin/frpgh/index', [
            'connected' => $stats['ok'],
            'error' => $stats['ok'] ? null : $stats['message'],
            'stats' => $stats['data'],
            'pendingOrders' => $orders['data']['data'] ?? [],
            'pendingFunding' => $funding['data']['data'] ?? [],
            'catalog' => array_diff_key($this->frpgh->catalog(), ['services' => true]),
        ]);
    }

    public function users(Request $request): Response
    {
        $filters = $request->only(['q', 'status', 'page']);

        return $this->listPage('admin/frpgh/users', '/users', $filters);
    }

    public function user(int $id): Response
    {
        $r = $this->frpgh->client()->get('/users/'.$id);
        abort_if($r['status'] === 404, 404);
        $legacy = $r['ok'] ? $this->frpgh->client()->get('/users/'.$id.'/legacy', [], 60) : null;

        return Inertia::render('admin/frpgh/user', [
            'error' => $r['ok'] ? null : $r['message'],
            'legacy' => $legacy && $legacy['ok'] && ! empty($legacy['data']['linked']) ? ($legacy['data']['items'] ?? []) : null,
        ] + $r['data']);
    }

    public function userStatus(Request $request, int $id): RedirectResponse
    {
        return $this->forward('/users/'.$id.'/status', $request->validate(FrpghAdminService::rules('user.status')));
    }

    public function userAdjust(Request $request, int $id): RedirectResponse
    {
        return $this->forward('/users/'.$id.'/adjust', $request->validate(FrpghAdminService::rules('user.adjust')));
    }

    public function userTwoFactorOff(int $id): RedirectResponse
    {
        return $this->forward('/users/'.$id.'/2fa-off', []);
    }

    public function userPinReset(int $id): RedirectResponse
    {
        return $this->forward('/users/'.$id.'/pin-reset', []);
    }

    public function userDelete(int $id): RedirectResponse
    {
        $r = $this->frpgh->client()->post('/users/'.$id.'/delete', ['confirm' => 'DELETE']);
        FrpghAdminService::forgetOrderCounts();

        return $r['ok']
            ? redirect()->route('admin.frpgh.users')->with('success', $r['message'] ?: 'Account deleted.')
            : back()->with('error', $r['message'] ?: 'FRPGH request failed.');
    }

    public function legacy(): Response
    {
        $r = $this->frpgh->client()->get('/legacy/preview', [], 120);

        return Inertia::render('admin/frpgh/legacy', ['error' => $r['ok'] ? null : $r['message'], 'preview' => $r['ok'] ? $r['data'] : null]);
    }

    public function legacyImport(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'in:MOVE-OLD-USERS']]);
        $r = $this->frpgh->client()->post('/legacy/import', ['confirm' => 'MOVE-OLD-USERS'], 300);
        if (! $r['ok']) {
            return back()->with('error', $r['message'] ?: 'FRPGH request failed.');
        }
        $d = $r['data'];
        $msg = sprintf('%s Created %d, merged %d, credited GH₵%s.', $r['message'], $d['created'] ?? 0, $d['merged'] ?? 0, number_format((float) ($d['credited_ghs'] ?? 0), 2));
        if (! empty($d['errors'])) {
            $msg .= ' '.count($d['errors']).' could not be moved.';
        }

        return back()->with('success', $msg);
    }

    public function funding(Request $request): Response
    {
        $filters = $request->only(['q', 'page']) + ['status' => $request->input('status', 'pending')];

        return $this->listPage('admin/frpgh/funding', '/funding', $filters);
    }

    public function fundingAction(Request $request, int $id, string $action): RedirectResponse
    {
        abort_unless(in_array($action, ['approve', 'reject'], true), 404);

        return $this->forward('/funding/'.$id.'/'.$action, $request->validate(FrpghAdminService::rules('funding.'.$action)));
    }

    public function fundingProof(int $id): HttpResponse
    {
        $proof = $this->frpgh->fundingProof($id);
        abort_if($proof === null, 404, 'No screenshot for this request.');

        return response(base64_decode($proof['data'], true) ?: '', 200, [
            'Content-Type' => $proof['mime'],
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    public function orders(Request $request): Response
    {
        return $this->listPage('admin/frpgh/orders', '/orders', $request->only(['q', 'status', 'page']));
    }

    public function order(int $id): Response
    {
        $r = $this->frpgh->client()->get('/orders/'.$id);
        abort_if($r['status'] === 404, 404);

        return Inertia::render('admin/frpgh/order', ['error' => $r['ok'] ? null : $r['message'], 'order' => $r['data']['order'] ?? null]);
    }

    public function orderAction(Request $request, int $id, string $action): RedirectResponse
    {
        abort_unless(in_array($action, ['processing', 'complete', 'reject'], true), 404);

        $response = $this->forward('/orders/'.$id.'/'.$action, $request->validate(FrpghAdminService::rules('order.'.$action)));
        FrpghAdminService::forgetOrderCounts();

        return $response;
    }

    public function payments(Request $request): Response
    {
        return $this->listPage('admin/frpgh/payments', '/transactions', $request->only(['q', 'source', 'status', 'direction', 'user_id', 'page']));
    }

    public function recheck(int $id): RedirectResponse
    {
        return $this->forward('/transactions/'.$id.'/recheck', []);
    }

    public function catalog(Request $request): Response
    {
        $type = in_array($t = (string) $request->input('type'), array_map(fn ($c) => $c->value, GsmServiceType::groups()), true) ? $t : null;

        return Inertia::render('admin/frpgh/catalog', $this->frpgh->catalog($type, $request->string('q')->toString() ?: null) + [
            'filters' => ['type' => $type, 'q' => $request->input('q')],
            'types' => array_values(array_filter(array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], GsmServiceType::groups()), fn ($c) => $c['value'] !== GsmServiceType::Credit->value)),
        ]);
    }

    public function catalogVisibility(Request $request): RedirectResponse
    {
        $v = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer'], 'show' => ['required', 'boolean']]);
        $n = $this->frpgh->setVisibility(array_map('intval', $v['ids']), (bool) $v['show']);

        return back()->with('success', $n === 0 ? 'Nothing changed.' : ($v['show'] ? "$n service(s) now showing on FRPGH." : "$n service(s) hidden from FRPGH.").' Syncing to frpgh.com…');
    }

    public function catalogSync(): RedirectResponse
    {
        $r = $this->frpgh->syncNow();

        return back()->with($r['ok'] ? 'success' : 'error', $r['message']);
    }

    public function settings(): Response
    {
        $r = $this->frpgh->client()->get('/settings');

        return Inertia::render('admin/frpgh/settings', ['error' => $r['ok'] ? null : $r['message']] + $r['data']);
    }

    public function settingsUpdate(Request $request): RedirectResponse
    {
        $payload = FrpghAdminService::settingsPayload($request->validate(FrpghAdminService::rules('settings')));

        return $this->forward('/settings', $payload);
    }

    public function settingsImport(): RedirectResponse
    {
        $r = $this->frpgh->importCityUnlockKeys();

        return back()->with($r['ok'] ? 'success' : 'error', $r['message']);
    }

    public function settingsTest(Request $request, string $what): RedirectResponse
    {
        abort_unless(in_array($what, ['sms', 'junipay'], true), 404);
        $body = $what === 'sms' ? $request->validate(['phone' => ['required', 'string', 'max:20']]) : [];

        return $this->forward('/settings/test-'.$what, $body);
    }

    private function listPage(string $page, string $route, array $filters): Response
    {
        $r = $this->frpgh->client()->get($route, $filters + ['per_page' => 25]);

        return Inertia::render($page, [
            'error' => $r['ok'] ? null : $r['message'],
            'rows' => $r['data']['data'] ?? [],
            'meta' => $r['data']['meta'] ?? null,
            'filters' => $filters,
        ]);
    }

    private function forward(string $route, array $body): RedirectResponse
    {
        $r = $this->frpgh->client()->post($route, $body);

        return back()->with($r['ok'] ? 'success' : 'error', $r['message'] ?: ($r['ok'] ? 'Done.' : 'FRPGH request failed.'));
    }
}
