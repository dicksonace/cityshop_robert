<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Signed client for the frpgh.com admin API (frpgh-net/api/admin/index.php).
 *
 * FRPGH keeps its own database (customers, wallets, orders, payments). This admin manages it
 * remotely: every request is HMAC-SHA256 signed with FRPGH_ADMIN_SECRET over
 * "timestamp\nMETHOD\nroute\nbody", and carries the acting admin's name for FRPGH's audit log.
 */
class FrpghAdminClient
{
    public function enabled(): bool
    {
        return $this->url() !== '' && strlen($this->secret()) >= 32;
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    public function get(string $route, array $query = [], int $timeout = 25): array
    {
        return $this->send('GET', $route, $query, null, $timeout);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    public function post(string $route, array $body = [], int $timeout = 25): array
    {
        return $this->send('POST', $route, [], $body, $timeout);
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @param  array<string, mixed>|null  $body
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    private function send(string $method, string $route, array $query, ?array $body, int $timeout = 25): array
    {
        if (! $this->enabled()) {
            return $this->fail(503, 'FRPGH is not connected. Set FRPGH_ADMIN_URL and FRPGH_ADMIN_SECRET (32+ characters) in .env.');
        }

        $route = '/'.trim($route, '/');
        $raw = $body === null ? '' : (string) json_encode($body === [] ? new \stdClass : $body, JSON_UNESCAPED_UNICODE);
        $ts = (string) time();
        $signature = hash_hmac('sha256', $ts."\n".$method."\n".$route."\n".$raw, $this->secret());

        $query = array_filter($query, fn ($v) => $v !== null && $v !== '');
        $url = $this->url().'?'.http_build_query(['r' => $route] + $query);

        try {
            $request = Http::timeout($timeout)->connectTimeout(min(5, $timeout))
                ->acceptJson()
                ->withHeaders([
                    'X-FRP-Timestamp' => $ts,
                    'X-FRP-Signature' => $signature,
                    'X-FRP-Admin' => $this->actor(),
                ]);

            $response = $method === 'GET'
                ? $request->get($url)
                : $request->withBody($raw, 'application/json')->send($method, $url);
        } catch (ConnectionException $e) {
            Log::warning('FRPGH admin API unreachable', ['route' => $route, 'error' => $e->getMessage()]);

            return $this->fail(502, 'Could not reach frpgh.com. Please try again.');
        }

        $json = $response->json();
        if (! is_array($json)) {
            Log::warning('FRPGH admin API bad response', ['route' => $route, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

            return $this->fail($response->status() ?: 502, 'frpgh.com returned an unexpected response (HTTP '.$response->status().').');
        }

        return [
            'ok' => (bool) ($json['success'] ?? false) && $response->successful(),
            'status' => $response->status(),
            'message' => (string) ($json['message'] ?? ''),
            'data' => is_array($json['data'] ?? null) ? $json['data'] : [],
        ];
    }

    /**
     * Pending counts for the sidebar badges. Cached for a minute (including failures) with a short
     * timeout, so a slow or offline frpgh.com never slows down the CityUnlock admin.
     *
     * @return array{frpgh_pending_orders: int, frpgh_pending_funding: int}
     */
    public function badgeCounts(): array
    {
        if (! $this->enabled()) {
            return ['frpgh_pending_orders' => 0, 'frpgh_pending_funding' => 0];
        }

        return Cache::remember('frpgh:badge_counts', 60, function () {
            $r = $this->get('/stats', [], 4);

            return [
                'frpgh_pending_orders' => (int) ($r['data']['orders_pending'] ?? 0),
                'frpgh_pending_funding' => (int) ($r['data']['funding_pending'] ?? 0),
            ];
        });
    }

    private function actor(): string
    {
        $user = auth()->user();

        return $user ? trim(($user->name ?? 'Admin').' <'.($user->email ?? '').'> #'.$user->id) : 'CityUnlock system';
    }

    /** @return array{ok: bool, status: int, message: string, data: array<string, mixed>} */
    private function fail(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message, 'data' => []];
    }

    private function url(): string
    {
        return rtrim((string) config('services.frpgh.admin_url', ''), '/');
    }

    private function secret(): string
    {
        return (string) config('services.frpgh.admin_secret', '');
    }
}
