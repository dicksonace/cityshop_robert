<?php

namespace App\Services;

use App\Enums\GsmServiceType;
use App\Models\GsmService;
use Illuminate\Support\Facades\Cache;

/**
 * Shared logic for the FRPGH admin section (web panel + admin app API).
 * Remote data (customers, wallets, orders, payment settings) lives on frpgh.com and is reached
 * through FrpghAdminClient; the catalog selection lives here in CityUnlock.
 */
class FrpghAdminService
{
    public function __construct(
        private readonly FrpghAdminClient $client,
        private readonly FrpghCatalogSyncService $sync,
    ) {}

    public function client(): FrpghAdminClient
    {
        return $this->client;
    }

    /**
     * New / in-progress FRPGH order counts for the admin home screen, which refreshes every few seconds.
     * Cached 15 s (shared by all admins) so frpgh.com is asked at most ~4 times a minute;
     * if frpgh.com is unreachable the miss is cached 60 s and the tile is simply hidden.
     *
     * @return array{new: int, processing: int}|null
     */
    public function orderCounts(): ?array
    {
        if (! $this->client->enabled()) {
            return null;
        }
        $key = 'frpgh:order-counts';
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached['ok'] ? $cached['counts'] : null;
        }

        $r = $this->client->get('/stats', [], 4);
        if (! $r['ok']) {
            Cache::put($key, ['ok' => false], 60);

            return null;
        }
        $counts = [
            'new' => (int) ($r['data']['orders_pending'] ?? 0),
            'processing' => (int) ($r['data']['orders_processing'] ?? 0),
        ];
        Cache::put($key, ['ok' => true, 'counts' => $counts], 15);

        return $counts;
    }

    /** Call after an admin changes an FRPGH order so the home tile updates at once. */
    public static function forgetOrderCounts(): void
    {
        Cache::forget('frpgh:order-counts');
    }

    /** Validation rules for actions forwarded to frpgh.com. */
    public static function rules(string $action): array
    {
        return match ($action) {
            'user.status' => ['status' => ['required', 'in:active,blocked']],
            'user.adjust' => [
                'direction' => ['required', 'in:credit,debit'],
                'amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
                'note' => ['required', 'string', 'max:200'],
            ],
            'funding.approve' => ['amount' => ['nullable', 'numeric', 'min:0.01', 'max:100000'], 'note' => ['nullable', 'string', 'max:255']],
            'funding.reject' => ['note' => ['required', 'string', 'max:255']],
            'order.processing' => [],
            'order.complete' => ['result' => ['required', 'string', 'max:5000']],
            'order.reject' => ['reason' => ['required', 'string', 'max:255'], 'as' => ['nullable', 'in:failed,cancelled']],
            'settings' => [
                'manual_enabled' => ['sometimes', 'boolean'],
                'momo_number' => ['sometimes', 'nullable', 'string', 'max:20'],
                'momo_name' => ['sometimes', 'nullable', 'string', 'max:120'],
                'junipay_enabled' => ['sometimes', 'boolean'],
                'junipay_sandbox' => ['sometimes', 'boolean'],
                'junipay_client_id' => ['sometimes', 'nullable', 'string', 'max:200'],
                'junipay_private_key' => ['sometimes', 'nullable', 'string', 'max:8000'],
                'paystack_enabled' => ['sometimes', 'boolean'],
                'paystack_public_key' => ['sometimes', 'nullable', 'string', 'max:200'],
                'paystack_secret_key' => ['sometimes', 'nullable', 'string', 'max:200'],
                'flutterwave_enabled' => ['sometimes', 'boolean'],
                'flutterwave_public_key' => ['sometimes', 'nullable', 'string', 'max:200'],
                'flutterwave_secret_key' => ['sometimes', 'nullable', 'string', 'max:200'],
                'flutterwave_secret_hash' => ['sometimes', 'nullable', 'string', 'max:200'],
                'deposit_min_ghs' => ['sometimes', 'numeric', 'min:1', 'max:100000'],
                'deposit_max_ghs' => ['sometimes', 'numeric', 'min:1', 'max:1000000'],
                'sms_provider' => ['sometimes', 'in:off,formula_dc,txtconnect'],
                'sms_sender' => ['sometimes', 'nullable', 'string', 'max:11'],
                'sms_on_deposit' => ['sometimes', 'boolean'],
                'sms_on_order_update' => ['sometimes', 'boolean'],
                'admin_alert_phones' => ['sometimes', 'nullable', 'string', 'max:200', 'regex:/^[0-9+\s,;]*$/'],
                'sms_admin_on_order' => ['sometimes', 'boolean'],
                'sms_admin_on_funding' => ['sometimes', 'boolean'],
                'formula_dc_test_mode' => ['sometimes', 'boolean'],
                'formula_dc_api_key' => ['sometimes', 'nullable', 'string', 'max:500'],
                'txtconnect_api_key' => ['sometimes', 'nullable', 'string', 'max:500'],
                'txtconnect_base_url' => ['sometimes', 'nullable', 'url', 'max:200'],
            ],
            default => [],
        };
    }

    /** Normalise validated settings: booleans as "1"/"0"; empty secret fields mean "keep current". */
    public static function settingsPayload(array $validated): array
    {
        $out = [];
        foreach ($validated as $key => $value) {
            if (is_bool($value) || in_array($key, ['manual_enabled', 'junipay_enabled', 'junipay_sandbox', 'paystack_enabled', 'flutterwave_enabled', 'sms_on_deposit', 'sms_on_order_update', 'sms_admin_on_order', 'sms_admin_on_funding', 'formula_dc_test_mode'], true)) {
                $out[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';

                continue;
            }
            $out[$key] = $value === null ? '' : (string) $value;
        }

        return $out;
    }

    /**
     * Copy CityUnlock's own Junipay / Paystack / Flutterwave / SMS credentials to FRPGH so both
     * sites run on the same accounts. Switches are left as they are; the admin turns methods on.
     *
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    public function importCityUnlockKeys(): array
    {
        $sms = (array) config('services.sms');
        $payload = array_filter([
            'junipay_client_id' => PlatformSettings::resolvedJunipayClientId(),
            'junipay_private_key' => PlatformSettings::resolvedJunipayPrivateKey(),
            'junipay_sandbox' => (bool) config('services.junipay.sandbox') ? '1' : '0',
            'paystack_public_key' => (string) config('services.paystack.public_key', ''),
            'paystack_secret_key' => trim((string) config('services.paystack.secret_key', ''), " \t\n\r\0\x0B\"'"),
            'flutterwave_public_key' => PlatformSettings::resolvedFlutterwavePublicKey(),
            'flutterwave_secret_key' => PlatformSettings::resolvedFlutterwaveSecretKey(),
            'flutterwave_secret_hash' => PlatformSettings::resolvedFlutterwaveWebhookHash(),
            'formula_dc_api_key' => (string) ($sms['formula_dc_api_key'] ?? ''),
            'formula_dc_test_mode' => ! empty($sms['formula_dc_test_mode']) ? '1' : '0',
            'txtconnect_api_key' => (string) ($sms['txtconnect_api_key'] ?? ''),
            'txtconnect_base_url' => (string) ($sms['txtconnect_base_url'] ?? ''),
        ], fn ($v) => $v !== null && $v !== '');

        $driver = PlatformSettings::smsDriver();
        if (in_array($driver, ['formula_dc', 'txtconnect'], true)) {
            $payload['sms_provider'] = $driver;
        }

        if ($payload === []) {
            return ['ok' => false, 'status' => 422, 'message' => 'No CityUnlock payment or SMS keys are configured to copy.', 'data' => []];
        }

        $result = $this->client->post('/settings', $payload);
        if ($result['ok']) {
            $result['message'] = 'Copied '.count($payload).' CityUnlock settings to FRPGH. Turn on the payment methods you want customers to see.';
        }

        return $result;
    }

    /**
     * GSM services (non-credit) with their FRPGH visibility, for the catalog picker.
     *
     * @return array{services: list<array<string, mixed>>, counts: array<string, int>, last_sync: array<string, mixed>|null, sync_enabled: bool}
     */
    public function catalog(?string $type = null, ?string $search = null): array
    {
        $query = GsmService::query()
            ->with('group:id,name')
            ->where('service_type', '!=', GsmServiceType::Credit->value)
            ->orderBy('service_type')
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($type) {
            $query->where('service_type', $type);
        }
        if ($search) {
            $query->where('name', 'like', '%'.$search.'%');
        }

        $services = $query->get()->map(fn (GsmService $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'service_type' => ($s->service_type ?? GsmServiceType::Imei)->value,
            'group_name' => $s->group?->name,
            'price_ghs' => (float) $s->price_ghs,
            'eta_label' => $s->eta_label ?: 'INSTANT',
            'image_url' => $s->imageUrl(),
            'active' => (bool) $s->active,
            'show_on_frpgh' => (bool) $s->show_on_frpgh,
        ])->values()->all();

        $base = GsmService::query()->where('service_type', '!=', GsmServiceType::Credit->value);

        return [
            'services' => $services,
            'counts' => [
                'total' => (clone $base)->count(),
                'shown' => (clone $base)->where('show_on_frpgh', true)->where('active', true)->count(),
            ],
            'last_sync' => $this->sync->lastResult(),
            'sync_enabled' => $this->sync->enabled(),
        ];
    }

    /** @param  list<int>  $ids */
    public function setVisibility(array $ids, bool $show): int
    {
        $count = 0;
        GsmService::query()
            ->whereIn('id', $ids)
            ->where('service_type', '!=', GsmServiceType::Credit->value)
            ->get()
            ->each(function (GsmService $s) use ($show, &$count) {
                if ($s->show_on_frpgh !== $show) {
                    $s->show_on_frpgh = $show;
                    $s->save(); // saved event queues one FRPGH push for the whole request
                    $count++;
                }
            });

        return $count;
    }

    /** @return array{ok: bool, message: string} */
    public function syncNow(): array
    {
        $r = $this->sync->push();

        return ['ok' => (bool) $r['ok'], 'message' => $r['ok'] ? 'Catalog pushed to frpgh.com. '.$this->countsText($r['counts'] ?? []) : 'Sync failed: '.$r['message']];
    }

    private function countsText(array $counts): string
    {
        return $counts ? sprintf('%d services, %d groups, %d slides.', $counts['services'] ?? 0, $counts['groups'] ?? 0, $counts['slides'] ?? 0) : '';
    }

    /**
     * Payment screenshot for a manual funding request: ['mime' => ..., 'data' => base64] or null.
     * Only image types are accepted back from frpgh.com.
     */
    public function fundingProof(int $id): ?array
    {
        $r = $this->client()->get('/funding/'.$id.'/proof', [], 30);
        $mime = (string) ($r['data']['mime'] ?? '');
        $data = (string) ($r['data']['data'] ?? '');
        if (! $r['ok'] || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $data === '') {
            return null;
        }

        return ['mime' => $mime, 'data' => $data];
    }
}
