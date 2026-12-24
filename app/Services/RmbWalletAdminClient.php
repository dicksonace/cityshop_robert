<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Signed client for the RMB Wallet admin API (rmb-wallet/api/admin/index.php).
 *
 * RMB Wallet keeps its own database and its own web admin. This client lets the CityUnlock admin app
 * work on it: every request is HMAC-SHA256 signed with RMB_WALLET_ADMIN_SECRET over
 * "timestamp\nMETHOD\nroute\nbody" and carries the acting admin's name for RMB Wallet's log.
 * Actions run RMB Wallet's own web admin handlers, so behaviour matches its web admin exactly.
 */
class RmbWalletAdminClient
{
    private const COUNTS_KEY = 'rmbwallet:counts';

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
    public function post(string $route, array $body = []): array
    {
        $r = $this->send('POST', $route, [], $body, 40);
        self::forgetCounts();

        return $r;
    }

    /**
     * Pending counts for the admin home screen (refreshes every few seconds).
     * Cached 15 s for all admins; a failure is cached 60 s and the tiles are hidden.
     *
     * @return array{users_pending: int, deposits_pending: int, transfers_open: int, withdrawals_open: int, usdt_withdrawals_open: int, rmb_sells_open: int}|null
     */
    public function counts(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $cached = Cache::get(self::COUNTS_KEY);
        if (is_array($cached)) {
            return $cached['ok'] ? $cached['counts'] : null;
        }

        $r = $this->send('GET', '/stats', [], null, 4);
        if (! $r['ok']) {
            Cache::put(self::COUNTS_KEY, ['ok' => false], 60);

            return null;
        }
        $counts = [];
        foreach (['users_pending', 'deposits_pending', 'transfers_open', 'withdrawals_open', 'usdt_withdrawals_open', 'rmb_sells_open'] as $k) {
            $counts[$k] = (int) ($r['data'][$k] ?? 0);
        }
        Cache::put(self::COUNTS_KEY, ['ok' => true, 'counts' => $counts], 15);

        return $counts;
    }

    public static function forgetCounts(): void
    {
        Cache::forget(self::COUNTS_KEY);
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @param  array<string, mixed>|null  $body
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    private function send(string $method, string $route, array $query, ?array $body, int $timeout = 25): array
    {
        if (! $this->enabled()) {
            return $this->fail(503, 'RMB Wallet is not connected. Set RMB_WALLET_ADMIN_URL and RMB_WALLET_ADMIN_SECRET (32+ characters) in .env.');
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
                    'X-RMB-Timestamp' => $ts,
                    'X-RMB-Signature' => $signature,
                    'X-RMB-Admin' => $this->actor(),
                ]);

            $response = $method === 'GET'
                ? $request->get($url)
                : $request->withBody($raw, 'application/json')->send($method, $url);
        } catch (ConnectionException $e) {
            Log::warning('RMB Wallet admin API unreachable', ['route' => $route, 'error' => $e->getMessage()]);

            return $this->fail(502, 'Could not reach RMB Wallet. Please try again.');
        }

        $json = $response->json();
        if (! is_array($json)) {
            Log::warning('RMB Wallet admin API bad response', ['route' => $route, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

            return $this->fail($response->status() ?: 502, 'RMB Wallet returned an unexpected response (HTTP '.$response->status().').');
        }

        return [
            'ok' => (bool) ($json['success'] ?? false) && $response->successful(),
            // The web admin handlers answer HTTP 200 with success=false; treat that as a 422 for the app.
            'status' => $response->successful() && ! ($json['success'] ?? false) ? 422 : $response->status(),
            'message' => (string) ($json['message'] ?? ''),
            'data' => is_array($json['data'] ?? null) ? $json['data'] : [],
        ];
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
        return rtrim((string) config('services.rmbwallet.admin_url', ''), '/');
    }

    private function secret(): string
    {
        return (string) config('services.rmbwallet.admin_secret', '');
    }
}
