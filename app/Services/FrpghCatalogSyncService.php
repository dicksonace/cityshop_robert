<?php

namespace App\Services;

use App\Enums\GsmServiceType;
use App\Models\GsmService;
use App\Models\GsmServiceField;
use App\Models\GsmServiceGroup;
use App\Models\PlaceOrderSlide;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Push the GSM catalog + slides to the frpgh.com mirror.
 *
 * Only services the admin marked "show_on_frpgh" (and that are active) go live there; everything
 * else is sent as inactive, and the payload is a full snapshot so deleted rows are switched off too.
 * Catalog edits call queuePush(), which pushes once after the HTTP response is sent.
 */
class FrpghCatalogSyncService
{
    private const LAST_RESULT_KEY = 'frpgh:last_sync_result';

    private static bool $queued = false;

    /** Push once at the end of this request (deduped), without slowing the admin's response. */
    public static function queuePush(): void
    {
        if (self::$queued || ! (bool) config('services.frpgh.auto_sync', true)) {
            return;
        }
        $service = app(self::class);
        if (! $service->enabled()) {
            return;
        }
        self::$queued = true;
        app()->terminating(function () use ($service) {
            self::$queued = false;
            $service->push();
        });
    }

    /** @return array{ok: bool, message: string, at: string, counts?: array<string, int>}|null */
    public function lastResult(): ?array
    {
        $value = Cache::get(self::LAST_RESULT_KEY);

        return is_array($value) ? $value : null;
    }

    public function endpoint(): string
    {
        return rtrim((string) config('services.frpgh.sync_url', ''), '/');
    }

    public function secret(): string
    {
        return (string) config('services.frpgh.sync_secret', '');
    }

    public function enabled(): bool
    {
        return $this->endpoint() !== '' && $this->secret() !== '';
    }

    /**
     * @return array{ok: bool, message: string, counts?: array<string, int>, response?: mixed}
     */
    public function push(): array
    {
        $result = $this->doPush();
        Cache::forever(self::LAST_RESULT_KEY, [
            'ok' => $result['ok'],
            'message' => $result['message'],
            'counts' => $result['counts'] ?? null,
            'at' => now()->toIso8601String(),
        ]);

        return $result;
    }

    /**
     * @return array{ok: bool, message: string, counts?: array<string, int>, response?: mixed}
     */
    private function doPush(): array
    {
        if (! $this->enabled()) {
            return [
                'ok' => false,
                'message' => 'FRPGH sync is not configured (FRPGH_SYNC_URL / FRPGH_SYNC_SECRET).',
            ];
        }

        $payload = $this->buildPayload();

        try {
            $response = Http::timeout(60)
                ->withHeaders([
                    'X-FRP-Sync-Secret' => $this->secret(),
                    'Accept' => 'application/json',
                ])
                ->post($this->endpoint(), $payload);

            $json = $response->json();
            if (! $response->successful()) {
                Log::warning('FRPGH catalog sync failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return [
                    'ok' => false,
                    'message' => 'FRPGH returned HTTP '.$response->status(),
                    'response' => $json ?? $response->body(),
                ];
            }

            return [
                'ok' => (bool) ($json['success'] ?? true),
                'message' => (string) ($json['message'] ?? 'Synced'),
                'counts' => is_array($json['counts'] ?? null) ? $json['counts'] : [
                    'groups' => count($payload['groups']),
                    'services' => count($payload['services']),
                    'fields' => count($payload['fields']),
                    'slides' => count($payload['slides']),
                ],
                'response' => $json,
            ];
        } catch (\Throwable $e) {
            Log::error('FRPGH catalog sync exception', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array{full_snapshot: bool, groups: list<array<string, mixed>>, services: list<array<string, mixed>>, fields: list<array<string, mixed>>, slides: list<array<string, mixed>>}
     */
    public function buildPayload(): array
    {
        $groups = GsmServiceGroup::query()
            ->where('service_type', '!=', GsmServiceType::Credit->value)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (GsmServiceGroup $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'slug' => $g->slug,
                'service_type' => ($g->service_type ?? GsmServiceType::Imei)->value,
                'image_url' => $this->absoluteUrl($g->imageUrl()),
                'sort_order' => (int) $g->sort_order,
                'active' => (bool) $g->active,
            ])
            ->values()
            ->all();

        $services = GsmService::query()
            ->with(['activeFields', 'group'])
            ->where('service_type', '!=', GsmServiceType::Credit->value)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $servicePayloads = [];
        $fieldPayloads = [];
        $liveGroupIds = [];

        foreach ($services as $service) {
            $servicePayloads[] = [
                'id' => $service->id,
                'group_id' => $service->gsm_service_group_id,
                'name' => $service->name,
                'slug' => $service->slug,
                'service_type' => ($service->service_type ?? GsmServiceType::Imei)->value,
                'description' => $service->description,
                'image_url' => $this->absoluteUrl($service->imageUrl()),
                'overview' => $service->overview,
                'features' => array_values(array_filter((array) ($service->features ?? []))),
                'what_to_send' => $service->what_to_send,
                'eta_label' => $service->eta_label ?: 'INSTANT',
                'allow_quantity' => (bool) $service->allow_quantity,
                'min_qty' => max(1, (int) ($service->min_qty ?: 1)),
                'max_qty' => max(1, (int) ($service->max_qty ?: 1)),
                'price_ghs' => (float) $service->price_ghs,
                'sort_order' => (int) $service->sort_order,
                'active' => $service->active && $service->show_on_frpgh,
            ];

            if (! ($service->active && $service->show_on_frpgh)) {
                continue;
            }
            $liveGroupIds[(int) $service->gsm_service_group_id] = true;

            foreach ($service->activeFields as $field) {
                /** @var GsmServiceField $field */
                $fieldPayloads[] = [
                    'id' => $field->id,
                    'service_id' => $service->id,
                    'name' => $field->name,
                    'label' => $field->label,
                    'placeholder' => $field->placeholder,
                    'type' => $field->type,
                    'required' => (bool) $field->required,
                    'sort_order' => (int) $field->sort_order,
                    'active' => (bool) $field->active,
                ];
            }
        }

        // A group is only shown on FRPGH when at least one of its services is shown there.
        $groups = array_map(function (array $g) use ($liveGroupIds) {
            $g['active'] = $g['active'] && isset($liveGroupIds[(int) $g['id']]);

            return $g;
        }, $groups);

        $slides = PlaceOrderSlide::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (PlaceOrderSlide $slide) {
                $url = $this->absoluteUrl($slide->imageUrl());

                return [
                    'id' => $slide->id,
                    'image_url' => $url,
                    'sort_order' => (int) $slide->sort_order,
                    'active' => (bool) $slide->active,
                ];
            })
            ->filter(fn (array $s) => $s['image_url'] !== '')
            ->values()
            ->all();

        return [
            'full_snapshot' => true,
            'groups' => $groups,
            'services' => $servicePayloads,
            'fields' => $fieldPayloads,
            'slides' => $slides,
        ];
    }

    private function absoluteUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($url, '/');
    }
}
