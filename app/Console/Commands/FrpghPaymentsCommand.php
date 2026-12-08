<?php

namespace App\Console\Commands;

use App\Services\FrpghAdminService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Manage frpgh.com payment methods and SMS from SSH (same as CityUnlock admin > FRPGH > Settings).
 *
 *   php artisan frpgh:payments                                  # show status
 *   php artisan frpgh:payments --import-keys --on=junipay,paystack,manual --sms=txtconnect
 *   php artisan frpgh:payments --off=flutterwave
 *   php artisan frpgh:payments --alert-phones="0591456140, 0241234567" --test-sms=0591456140
 *   php artisan frpgh:payments --sender=FRPGH --test-sms=0591456140   # TxtConnect-approved sender ID
 */
class FrpghPaymentsCommand extends Command
{
    private const METHODS = ['junipay', 'paystack', 'flutterwave', 'manual'];

    protected $signature = 'frpgh:payments
        {--import-keys : Copy CityUnlock\'s Junipay, Paystack, Flutterwave and SMS keys to FRPGH}
        {--on= : Payment methods to switch on (comma list: junipay,paystack,flutterwave,manual)}
        {--off= : Payment methods to switch off}
        {--sms= : SMS provider: off, formula_dc or txtconnect}
        {--alert-phones= : Admin alert numbers, comma separated (empty string clears)}
        {--sender= : SMS sender ID exactly as approved by TxtConnect / Formula DC (max 11 characters)}
        {--test-sms= : Send a test SMS from FRPGH to this number}';

    protected $description = 'Turn FRPGH (frpgh.com) payment methods and SMS on or off, and show their status';

    public function handle(FrpghAdminService $frpgh): int
    {
        $client = $frpgh->client();
        if (! $client->enabled()) {
            $this->error('FRPGH is not configured. Set FRPGH_ADMIN_URL and FRPGH_ADMIN_SECRET (32+ characters) in .env, then run php artisan config:cache.');

            return self::FAILURE;
        }

        $on = $this->methods('on');
        $off = $this->methods('off');
        if ($on === null || $off === null) {
            return self::FAILURE;
        }
        if ($both = array_intersect($on, $off)) {
            $this->error('A method cannot be in both --on and --off: '.implode(', ', $both));

            return self::FAILURE;
        }

        if ($this->option('import-keys')) {
            $r = $frpgh->importCityUnlockKeys();
            $r['ok'] ? $this->info($r['message']) : $this->error('Copy keys failed: '.$r['message']);
            if (! $r['ok']) {
                return self::FAILURE;
            }
        }

        $settings = [];
        foreach ($on as $m) {
            $settings[$m.'_enabled'] = true;
        }
        foreach ($off as $m) {
            $settings[$m.'_enabled'] = false;
        }
        if ($this->option('sms') !== null) {
            $settings['sms_provider'] = (string) $this->option('sms');
        }
        if ($this->option('sender') !== null) {
            $settings['sms_sender'] = trim((string) $this->option('sender'));
        }
        if ($this->option('alert-phones') !== null) {
            $settings['admin_alert_phones'] = (string) $this->option('alert-phones');
        }

        if ($settings !== []) {
            $v = Validator::make($settings, FrpghAdminService::rules('settings'));
            if ($v->fails()) {
                $this->error($v->errors()->first());

                return self::FAILURE;
            }
            $r = $client->post('/settings', FrpghAdminService::settingsPayload($v->validated()));
            if (! $r['ok']) {
                $this->error('Saving FRPGH settings failed: '.$r['message']);

                return self::FAILURE;
            }
            $this->info($r['message']);
        }

        if ($phone = $this->option('test-sms')) {
            $r = $client->post('/settings/test-sms', ['phone' => (string) $phone]);
            $r['ok'] ? $this->info('Test SMS: '.$r['message']) : $this->warn('Test SMS failed: '.$r['message']);
        }

        return $this->status($frpgh) ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<string>|null */
    private function methods(string $option): ?array
    {
        $raw = trim((string) $this->option($option));
        if ($raw === '') {
            return [];
        }
        $list = array_values(array_unique(array_filter(array_map(fn ($m) => strtolower(trim($m)), explode(',', $raw)))));
        if ($bad = array_diff($list, self::METHODS)) {
            $this->error('Unknown payment method: '.implode(', ', $bad).'. Use: '.implode(', ', self::METHODS));

            return null;
        }

        return $list;
    }

    private function status(FrpghAdminService $frpgh): bool
    {
        $r = $frpgh->client()->get('/settings');
        if (! $r['ok']) {
            $this->error('Could not read FRPGH settings: '.$r['message']);

            return false;
        }

        $s = (array) ($r['data']['settings'] ?? []);
        $secrets = (array) ($r['data']['secrets_set'] ?? []);
        $live = (array) ($r['data']['methods_live'] ?? []);
        $keys = [
            'junipay' => ($s['junipay_client_id'] ?? '') !== '' && ! empty($secrets['junipay_private_key']),
            'paystack' => ! empty($secrets['paystack_secret_key']),
            'flutterwave' => ! empty($secrets['flutterwave_secret_key']),
            'manual' => true,
        ];
        $names = ['junipay' => 'Junipay MoMo prompt', 'paystack' => 'Paystack', 'flutterwave' => 'Flutterwave', 'manual' => 'Manual MoMo'];

        $rows = [];
        foreach (self::METHODS as $m) {
            $switched = $m === 'manual' ? ($s['manual_enabled'] ?? '1') === '1' : ($s[$m.'_enabled'] ?? '0') === '1';
            $rows[] = [
                $names[$m],
                $switched ? 'on' : 'off',
                $m === 'manual' ? 'MoMo '.($s['momo_number'] ?? '') : ($keys[$m] ? 'saved' : 'MISSING'),
                ! empty($live[$m]) ? 'YES' : 'no',
            ];
        }
        $this->newLine();
        $this->table(['Payment method', 'Switch', 'Keys', 'Customers see it'], $rows);

        foreach (['junipay', 'paystack', 'flutterwave'] as $m) {
            if (($s[$m.'_enabled'] ?? '0') === '1' && ! $keys[$m]) {
                $this->warn($names[$m].' is switched on but its keys are missing, so customers will not see it. Run with --import-keys.');
            }
        }

        $provider = (string) ($s['sms_provider'] ?? 'off');
        $smsKey = $provider === 'formula_dc' ? ! empty($secrets['formula_dc_api_key']) : ($provider === 'txtconnect' ? ! empty($secrets['txtconnect_api_key']) : false);
        $this->table(['SMS', 'Value'], [
            ['Provider', $provider],
            ['API key', $provider === 'off' ? '-' : ($smsKey ? 'saved' : 'MISSING')],
            ['Sender ID', (string) ($s['sms_sender'] ?? 'FRPGH')],
            ['Admin alert numbers', (string) (($s['admin_alert_phones'] ?? '') ?: 'none')],
        ]);
        if (empty($r['data']['encryption_ready'])) {
            $this->warn('FRP_ENCRYPTION_KEY is not set on frpgh.com, so keys cannot be saved there.');
        }

        return true;
    }
}
