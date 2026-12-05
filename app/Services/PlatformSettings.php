<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class PlatformSettings
{
    public const FUNDING_ACCOUNTS_KEY = 'manual_funding_accounts';

    public const WITHDRAWAL_FEE_KEY = 'withdrawal_fee';

    public const AUTO_PAYSTACK_WITHDRAW_KEY = 'auto_paystack_withdraw';

    public const PAYSTACK_FEE_KEY = 'paystack_collection_fee';

    /** Paystack checkout, wallet recharge, and withdrawal on/off flags. */
    public const PAYSTACK_PAYMENTS_KEY = 'paystack_payments';

    /** When locked, buyers cannot start Flutterwave checkout or wallet top-up. */
    public const FLUTTERWAVE_PAYMENTS_KEY = 'flutterwave_payments';

    /** Admin-entered Flutterwave public key, secret, and webhook hash. */
    public const FLUTTERWAVE_KEYS_KEY = 'flutterwave_keys';

    /** When locked, buyers cannot start Korapay checkout or wallet top-up. */
    public const KORAPAY_PAYMENTS_KEY = 'korapay_payments';

    /** Admin-entered Korapay public and secret key. */
    public const KORAPAY_KEYS_KEY = 'korapay_keys';

    /** Junipay collections / payouts on-off, automatic withdrawal payouts, and sandbox mode. */
    public const JUNIPAY_SETTINGS_KEY = 'junipay_settings';

    /** Admin-entered Junipay client ID and RSA private key. */
    public const JUNIPAY_KEYS_KEY = 'junipay_keys';

    /** When false, no buyer or seller can use China / RMB, even if their own switch is on. */
    public const CHINA_RMB_ACCESS_KEY = 'china_rmb_access';

    /** Master switch for GSM Tools. On until an admin turns it off. */
    public const GSM_TOOLS_ACCESS_KEY = 'gsm_tools_access';

    public const SMS_KEY = 'sms_provider';

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::remember("platform_setting.{$key}", 3600, function () use ($key, $default) {
            $setting = PlatformSetting::where('key', $key)->first();
            $value = $setting?->value ?? $default;

            if (is_string($value)) {
                $trimmed = trim($value);
                if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                    $decoded = json_decode($trimmed, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        return $decoded;
                    }
                }
            }

            return $value;
        });
    }

    public static function set(string $key, mixed $value): void
    {
        PlatformSetting::updateOrCreate(
            ['key' => $key],
            ['value' => is_array($value) || is_object($value) ? json_encode($value) : (string) $value],
        );

        Cache::forget("platform_setting.{$key}");
    }

    public static function commissionRate(): float
    {
        return (float) static::get('commission_rate', 0);
    }

    /**
     * Flat / tiered withdrawal fee (per transaction). Admin can change amount / which channels.
     *
     * @return array{
     *   enabled: bool,
     *   amount: float,
     *   momo_amount: float,
     *   applies_to: string,
     *   bank_tiers: list<array{min: float, max: float|null, fee: float}>,
     *   momo_tiers: list<array{min: float, max: float|null, fee: float, mode: string}>|null
     * }
     */
    public static function withdrawalFeeSettings(): array
    {
        $raw = static::get(self::WITHDRAWAL_FEE_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return [
                'enabled' => true,
                'amount' => 10.0,
                'momo_amount' => 0.0,
                'applies_to' => 'bank',
                'bank_tiers' => static::defaultBankFeeTiers(),
                'momo_tiers' => null,
            ];
        }

        $appliesTo = (string) ($decoded['applies_to'] ?? 'bank');
        if (! in_array($appliesTo, ['bank', 'momo', 'all', 'none'], true)) {
            $appliesTo = 'bank';
        }

        $amount = max(0, round((float) ($decoded['amount'] ?? 10), 2));
        $bankTiers = static::normalizeBankFeeTiers($decoded['bank_tiers'] ?? null);
        $enabled = (bool) ($decoded['enabled'] ?? true);

        // Admins often fill bank bands + "Charge bank fee bands" but leave the master
        // toggle off — sellers then see "No fee". Treat configured bank bands as on.
        if (! $enabled && in_array($appliesTo, ['bank', 'all'], true) && static::bankTiersHaveFees($bankTiers)) {
            $enabled = true;
        }

        return [
            'enabled' => $enabled,
            'amount' => $amount,
            'momo_amount' => static::resolveMomoFeeAmount($decoded, $appliesTo, $amount),
            'applies_to' => $appliesTo,
            'bank_tiers' => $bankTiers,
            // null means admin has not saved MoMo bands yet. The standard schedule applies.
            'momo_tiers' => array_key_exists('momo_tiers', $decoded)
                ? static::normalizeMomoFeeTiers($decoded['momo_tiers'])
                : null,
        ];
    }

    /**
     * @param  list<array{min: float, max: float|null, fee: float}>  $tiers
     */
    private static function bankTiersHaveFees(array $tiers): bool
    {
        foreach ($tiers as $tier) {
            if ((float) ($tier['fee'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * MoMo fee is 0 unless admin sets it. Legacy rows that applied the flat
     * `amount` to MoMo (applies_to momo/all) keep that amount until saved again.
     *
     * @param  array<string, mixed>  $decoded
     */
    private static function resolveMomoFeeAmount(array $decoded, string $appliesTo, float $amount): float
    {
        if (array_key_exists('momo_amount', $decoded) && $decoded['momo_amount'] !== null && $decoded['momo_amount'] !== '') {
            return max(0, round((float) $decoded['momo_amount'], 2));
        }

        if (in_array($appliesTo, ['momo', 'all'], true)) {
            return $amount;
        }

        return 0.0;
    }

    /**
     * Default CityShop bank withdrawal fee schedule.
     *
     * @return list<array{min: float, max: float|null, fee: float}>
     */
    public static function defaultBankFeeTiers(): array
    {
        return [
            ['min' => 10.0, 'max' => 999.99, 'fee' => 10.0],
            ['min' => 1000.0, 'max' => 25000.0, 'fee' => 20.0],
        ];
    }

    /**
     * Ghana MoMo cash-out schedule used when admin has not saved bands.
     * GH₵10 is GH₵0.50. GH₵100 is GH₵1. GH₵2,000 is GH₵20.
     *
     * @return list<array{min: float, max: float|null, fee: float, mode: string}>
     */
    public static function defaultMomoFeeTiers(): array
    {
        return [
            ['min' => 1.0, 'max' => 49.99, 'fee' => 0.5, 'mode' => 'flat'],
            ['min' => 50.0, 'max' => 1999.99, 'fee' => 1.0, 'mode' => 'percent'],
            ['min' => 2000.0, 'max' => null, 'fee' => 20.0, 'mode' => 'flat'],
        ];
    }

    /**
     * @return list<array{min: float, max: float|null, fee: float, mode: string}>
     */
    public static function normalizeMomoFeeTiers(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $tiers = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $min = max(0, round((float) ($row['min'] ?? 0), 2));
            $fee = max(0, round((float) ($row['fee'] ?? 0), 2));
            $maxRaw = $row['max'] ?? null;
            $max = $maxRaw === null || $maxRaw === '' ? null : max($min, round((float) $maxRaw, 2));
            $mode = ($row['mode'] ?? '') === 'percent' ? 'percent' : 'flat';
            $tiers[] = ['min' => $min, 'max' => $max, 'fee' => $fee, 'mode' => $mode];
        }

        usort($tiers, fn ($a, $b) => $a['min'] <=> $b['min']);

        return array_values($tiers);
    }

    /**
     * @param  list<array{min: float, max: float|null, fee: float, mode?: string}>  $tiers
     */
    public static function feeFromMomoTiers(float $amount, array $tiers): float
    {
        if ($amount <= 0 || $tiers === []) {
            return 0.0;
        }

        $tier = null;
        foreach ($tiers as $row) {
            $min = (float) $row['min'];
            $max = $row['max'];
            if ($amount + 0.0001 >= $min && ($max === null || $amount <= ((float) $max) + 0.0001)) {
                $tier = $row;
                break;
            }
        }

        if ($tier === null && $amount < (float) $tiers[0]['min']) {
            $tier = $tiers[0];
        }

        if ($tier === null) {
            for ($i = 0; $i < count($tiers) - 1; $i++) {
                $currMax = $tiers[$i]['max'];
                $nextMin = (float) $tiers[$i + 1]['min'];
                if ($currMax !== null && $amount > (float) $currMax && $amount < $nextMin) {
                    $tier = $tiers[$i + 1];
                    break;
                }
            }
        }

        $tier ??= $tiers[array_key_last($tiers)];
        $fee = (float) $tier['fee'];
        if (($tier['mode'] ?? 'flat') === 'percent') {
            return max(0, round($amount * ($fee / 100), 2));
        }

        return max(0, round($fee, 2));
    }

    /**
     * Bands the customer is actually charged. Saved bands win. A saved percent
     * or flat MoMo amount wins over the standard schedule.
     *
     * @param  array{momo_tiers: list<array{min: float, max: float|null, fee: float, mode: string}>|null, momo_amount: float}  $settings
     * @return list<array{min: float, max: float|null, fee: float, mode: string}>
     */
    public static function resolvedMomoFeeTiers(array $settings): array
    {
        // "Disable all flat fees" turns off the GH₵ bands. The MoMo percent is separate.
        if (($settings['applies_to'] ?? '') === 'none') {
            return [];
        }

        if (is_array($settings['momo_tiers'] ?? null)) {
            return $settings['momo_tiers'];
        }

        if (static::momoWithdrawalPercent() > 0 || (float) ($settings['momo_amount'] ?? 0) > 0) {
            return [];
        }

        return static::defaultMomoFeeTiers();
    }

    /**
     * @param  mixed  $raw
     * @return list<array{min: float, max: float|null, fee: float}>
     */
    public static function normalizeBankFeeTiers(mixed $raw): array
    {
        if (! is_array($raw) || $raw === []) {
            return static::defaultBankFeeTiers();
        }

        $tiers = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $min = max(0, round((float) ($row['min'] ?? 0), 2));
            $fee = max(0, round((float) ($row['fee'] ?? 0), 2));
            $maxRaw = $row['max'] ?? null;
            $max = $maxRaw === null || $maxRaw === '' ? null : max($min, round((float) $maxRaw, 2));
            $tiers[] = ['min' => $min, 'max' => $max, 'fee' => $fee];
        }

        if ($tiers === []) {
            return static::defaultBankFeeTiers();
        }

        usort($tiers, fn ($a, $b) => $a['min'] <=> $b['min']);

        return static::ensureTwentyFromThousand(array_values($tiers));
    }

    /**
     * CityShop bank rule: GH₵10 below GH₵1,000, GH₵20 from GH₵1,000.
     * Old admin rows often kept a single GH₵10 band (or first band max 1000),
     * so GH₵1,500 still charged GH₵10.
     *
     * @param  list<array{min: float, max: float|null, fee: float}>  $tiers
     * @return list<array{min: float, max: float|null, fee: float}>
     */
    private static function ensureTwentyFromThousand(array $tiers): array
    {
        if ($tiers === []) {
            return static::defaultBankFeeTiers();
        }

        $onlyDefaultFees = true;
        foreach ($tiers as $tier) {
            $fee = (float) $tier['fee'];
            if ($fee !== 10.0 && $fee !== 20.0) {
                $onlyDefaultFees = false;
                break;
            }
        }

        if (! $onlyDefaultFees) {
            return $tiers;
        }

        $feeAt999 = static::feeFromBankTiers(999, $tiers, 10);
        $feeAt1000 = static::feeFromBankTiers(1000, $tiers, 10);
        $feeAt1500 = static::feeFromBankTiers(1500, $tiers, 10);

        if ($feeAt999 === 10.0 && $feeAt1000 >= 20.0 && $feeAt1500 >= 20.0) {
            return $tiers;
        }

        return static::defaultBankFeeTiers();
    }

    /**
     * Resolve fee from bank amount bands.
     * Between bands → next (higher) fee; above last band → last fee.
     *
     * @param  list<array{min: float, max: float|null, fee: float}>  $tiers
     */
    public static function feeFromBankTiers(float $amount, array $tiers, float $fallback = 0.0): float
    {
        if ($amount <= 0 || $tiers === []) {
            return max(0, $fallback);
        }

        foreach ($tiers as $tier) {
            $min = (float) $tier['min'];
            $max = $tier['max'];
            if ($amount + 0.0001 >= $min && ($max === null || $amount <= ((float) $max) + 0.0001)) {
                return (float) $tier['fee'];
            }
        }

        // Below first band → first fee.
        if ($amount < (float) $tiers[0]['min']) {
            return (float) $tiers[0]['fee'];
        }

        // Between bands → next band fee (e.g. ₵5,000 uses the GH₵20 band, not GH₵10).
        for ($i = 0; $i < count($tiers) - 1; $i++) {
            $currMax = $tiers[$i]['max'];
            $nextMin = (float) $tiers[$i + 1]['min'];
            if ($currMax !== null && $amount > (float) $currMax && $amount < $nextMin) {
                return (float) $tiers[$i + 1]['fee'];
            }
        }

        // Above last band → last fee.
        return (float) $tiers[array_key_last($tiers)]['fee'];
    }

    /**
     * @param  array{
     *   enabled?: bool,
     *   amount?: float|int|string,
     *   momo_amount?: float|int|string,
     *   applies_to?: string,
     *   bank_tiers?: list<array{min?: float|int|string, max?: float|int|string|null, fee?: float|int|string}>,
     *   momo_tiers?: list<array{min?: float|int|string, max?: float|int|string|null, fee?: float|int|string, mode?: string}>
     * }  $data
     */
    public static function saveWithdrawalFeeSettings(array $data): void
    {
        $appliesTo = (string) ($data['applies_to'] ?? 'bank');
        if (! in_array($appliesTo, ['bank', 'momo', 'all', 'none'], true)) {
            $appliesTo = 'bank';
        }

        $bankTiers = static::normalizeBankFeeTiers($data['bank_tiers'] ?? null);
        $enabled = (bool) ($data['enabled'] ?? false);
        // Selecting "Charge bank fee bands" with real fees always turns bank fees on.
        if (in_array($appliesTo, ['bank', 'all'], true) && static::bankTiersHaveFees($bankTiers)) {
            $enabled = true;
        }
        if ($appliesTo === 'none') {
            $enabled = false;
        }

        $stored = [
            'enabled' => $enabled,
            'amount' => max(0, round((float) ($data['amount'] ?? 0), 2)),
            'momo_amount' => max(0, round((float) ($data['momo_amount'] ?? 0), 2)),
            'applies_to' => $appliesTo,
            'bank_tiers' => $bankTiers,
        ];
        if (array_key_exists('momo_tiers', $data)) {
            $stored['momo_tiers'] = static::normalizeMomoFeeTiers($data['momo_tiers']);
        } else {
            $previous = static::get(self::WITHDRAWAL_FEE_KEY);
            $previous = is_array($previous) ? $previous : (is_string($previous) ? json_decode($previous, true) : null);
            if (is_array($previous) && array_key_exists('momo_tiers', $previous)) {
                $stored['momo_tiers'] = static::normalizeMomoFeeTiers($previous['momo_tiers']);
            }
        }

        static::set(self::WITHDRAWAL_FEE_KEY, $stored);
    }

    /**
     * Paystack auto-payout (no admin approval). Fee is flat (like bank) or percent.
     *
     * @return array{enabled: bool, fee_mode: string, fee_flat: float, fee_percent: float}
     */
    public static function autoPaystackWithdrawSettings(): array
    {
        $raw = static::get(self::AUTO_PAYSTACK_WITHDRAW_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return [
                'enabled' => false,
                'fee_mode' => 'flat',
                'fee_flat' => 1.0,
                'fee_percent' => 0.0,
            ];
        }

        $feePercent = max(0, min(25, round((float) ($decoded['fee_percent'] ?? 0), 2)));
        $feeFlat = max(0, min(500, round((float) ($decoded['fee_flat'] ?? 0), 2)));
        $mode = (string) ($decoded['fee_mode'] ?? '');
        if (! in_array($mode, ['flat', 'percent'], true)) {
            // Legacy rows only stored percent — keep percent behaviour if it was set.
            $mode = $feePercent > 0 ? 'percent' : 'flat';
        }

        return [
            'enabled' => (bool) ($decoded['enabled'] ?? false),
            'fee_mode' => $mode,
            'fee_flat' => $feeFlat,
            'fee_percent' => $feePercent,
        ];
    }

    /**
     * @param  array{enabled?: bool, fee_mode?: string, fee_flat?: float|int|string, fee_percent?: float|int|string}  $data
     */
    public static function saveAutoPaystackWithdrawSettings(array $data): void
    {
        $mode = (string) ($data['fee_mode'] ?? 'flat');
        if (! in_array($mode, ['flat', 'percent'], true)) {
            $mode = 'flat';
        }

        static::set(self::AUTO_PAYSTACK_WITHDRAW_KEY, [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'fee_mode' => $mode,
            'fee_flat' => max(0, min(500, round((float) ($data['fee_flat'] ?? 0), 2))),
            'fee_percent' => max(0, min(25, round((float) ($data['fee_percent'] ?? 0), 2))),
        ]);
    }

    public static function autoPaystackWithdrawEnabled(): bool
    {
        return static::autoPaystackWithdrawSettings()['enabled'];
    }

    /**
     * Admin flags for Paystack checkout, wallet recharge, and withdrawals.
     * Legacy rows only had `locked`; that still turns checkout + recharge off together.
     *
     * @return array{locked: bool, checkout_enabled: bool, recharge_enabled: bool, withdrawal_enabled: bool}
     */
    public static function paystackPaymentsSettings(): array
    {
        $raw = static::get(self::PAYSTACK_PAYMENTS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return [
                'locked' => false,
                'checkout_enabled' => true,
                'recharge_enabled' => true,
                'withdrawal_enabled' => true,
            ];
        }

        $locked = (bool) ($decoded['locked'] ?? false);

        return [
            'locked' => $locked,
            'checkout_enabled' => array_key_exists('checkout_enabled', $decoded)
                ? (bool) $decoded['checkout_enabled']
                : ! $locked,
            'recharge_enabled' => array_key_exists('recharge_enabled', $decoded)
                ? (bool) $decoded['recharge_enabled']
                : ! $locked,
            'withdrawal_enabled' => array_key_exists('withdrawal_enabled', $decoded)
                ? (bool) $decoded['withdrawal_enabled']
                : true,
        ];
    }

    /** True when both checkout and recharge are off (legacy “Paystack locked”). */
    public static function paystackPaymentsLocked(): bool
    {
        $settings = static::paystackPaymentsSettings();

        return ! $settings['checkout_enabled'] && ! $settings['recharge_enabled'];
    }

    public static function paystackCheckoutEnabled(): bool
    {
        return static::paystackPaymentsSettings()['checkout_enabled'];
    }

    public static function paystackRechargeEnabled(): bool
    {
        return static::paystackPaymentsSettings()['recharge_enabled'];
    }

    public static function paystackWithdrawalEnabled(): bool
    {
        return static::paystackPaymentsSettings()['withdrawal_enabled'];
    }

    /**
     * @param  array{locked?: bool, checkout_enabled?: bool, recharge_enabled?: bool, withdrawal_enabled?: bool}  $data
     */
    public static function savePaystackPaymentsSettings(array $data): void
    {
        $current = static::paystackPaymentsSettings();
        $hasGranular = array_key_exists('checkout_enabled', $data)
            || array_key_exists('recharge_enabled', $data)
            || array_key_exists('withdrawal_enabled', $data);

        if (array_key_exists('locked', $data) && ! $hasGranular) {
            $on = ! (bool) $data['locked'];
            $current['checkout_enabled'] = $on;
            $current['recharge_enabled'] = $on;
        } else {
            if (array_key_exists('checkout_enabled', $data)) {
                $current['checkout_enabled'] = (bool) $data['checkout_enabled'];
            }
            if (array_key_exists('recharge_enabled', $data)) {
                $current['recharge_enabled'] = (bool) $data['recharge_enabled'];
            }
            if (array_key_exists('withdrawal_enabled', $data)) {
                $current['withdrawal_enabled'] = (bool) $data['withdrawal_enabled'];
            }
        }

        $current['locked'] = ! $current['checkout_enabled'] && ! $current['recharge_enabled'];

        static::set(self::PAYSTACK_PAYMENTS_KEY, [
            'locked' => $current['locked'],
            'checkout_enabled' => $current['checkout_enabled'],
            'recharge_enabled' => $current['recharge_enabled'],
            'withdrawal_enabled' => $current['withdrawal_enabled'],
        ]);
    }

    /**
     * Admin lock for Flutterwave collections (checkout + wallet top-up).
     *
     * @return array{locked: bool}
     */
    public static function flutterwavePaymentsSettings(): array
    {
        $raw = static::get(self::FLUTTERWAVE_PAYMENTS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return ['locked' => false];
        }

        return [
            'locked' => (bool) ($decoded['locked'] ?? false),
        ];
    }

    public static function flutterwavePaymentsLocked(): bool
    {
        return static::flutterwavePaymentsSettings()['locked'];
    }

    /**
     * @param  array{locked?: bool}  $data
     */
    public static function saveFlutterwavePaymentsSettings(array $data): void
    {
        static::set(self::FLUTTERWAVE_PAYMENTS_KEY, [
            'locked' => (bool) ($data['locked'] ?? false),
        ]);
    }

    /**
     * Master switch for Buy RMB and Sell RMB. Off until an admin turns it on.
     */
    public static function chinaRmbGloballyEnabled(): bool
    {
        $raw = static::get(self::CHINA_RMB_ACCESS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return false;
        }

        return (bool) ($decoded['enabled'] ?? false);
    }

    public static function setChinaRmbGloballyEnabled(bool $enabled): void
    {
        static::set(self::CHINA_RMB_ACCESS_KEY, [
            'enabled' => $enabled,
        ]);
    }

    /**
     * Master switch for GSM Tools. Stays on when the setting has never been saved.
     */
    public static function gsmToolsGloballyEnabled(): bool
    {
        $raw = static::get(self::GSM_TOOLS_ACCESS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return true;
        }

        return (bool) ($decoded['enabled'] ?? true);
    }

    public static function setGsmToolsGloballyEnabled(bool $enabled): void
    {
        static::set(self::GSM_TOOLS_ACCESS_KEY, [
            'enabled' => $enabled,
        ]);
    }

    public static function envFlutterwavePublicKey(): string
    {
        return trim((string) config('services.flutterwave.public_key', ''), " \t\n\r\0\x0B\"'");
    }

    public static function envFlutterwaveSecretKey(): string
    {
        return trim((string) config('services.flutterwave.secret_key', ''), " \t\n\r\0\x0B\"'");
    }

    public static function envFlutterwaveWebhookHash(): string
    {
        return trim((string) config('services.flutterwave.webhook_hash', ''), " \t\n\r\0\x0B\"'");
    }

    /**
     * @return array{public_key: string, secret_key: string, webhook_hash: string}
     */
    public static function storedFlutterwaveKeys(): array
    {
        $raw = static::get(self::FLUTTERWAVE_KEYS_KEY);
        if ($raw === null) {
            $raw = static::get('flutterwave_api_keys');
        }
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return [
                'public_key' => '',
                'secret_key' => '',
                'webhook_hash' => '',
            ];
        }

        return [
            'public_key' => static::asString($decoded['public_key'] ?? ''),
            'secret_key' => static::unsealSecret($decoded['secret_key'] ?? ''),
            'webhook_hash' => static::unsealSecret($decoded['webhook_hash'] ?? ''),
        ];
    }

    public static function resolvedFlutterwavePublicKey(): string
    {
        $admin = static::storedFlutterwaveKeys()['public_key'];

        return $admin !== '' ? $admin : static::envFlutterwavePublicKey();
    }

    public static function resolvedFlutterwaveSecretKey(): string
    {
        $admin = static::storedFlutterwaveKeys()['secret_key'];

        return $admin !== '' ? $admin : static::envFlutterwaveSecretKey();
    }

    public static function resolvedFlutterwaveWebhookHash(): string
    {
        $admin = static::storedFlutterwaveKeys()['webhook_hash'];

        return $admin !== '' ? $admin : static::envFlutterwaveWebhookHash();
    }

    /**
     * Status for admin UI (never includes full secrets).
     *
     * @return array{
     *   source: string,
     *   configured: bool,
     *   available: bool,
     *   is_test: bool,
     *   admin_public_set: bool,
     *   admin_secret_set: bool,
     *   admin_hash_set: bool,
     *   env_public_set: bool,
     *   env_secret_set: bool,
     *   public_key_masked: string,
     *   secret_key_masked: string,
     *   webhook_hash_set: bool
     * }
     */
    public static function flutterwaveKeysStatus(): array
    {
        $stored = static::storedFlutterwaveKeys();
        $public = static::resolvedFlutterwavePublicKey();
        $secret = static::resolvedFlutterwaveSecretKey();
        $hash = static::resolvedFlutterwaveWebhookHash();
        $adminReady = $stored['public_key'] !== '' && $stored['secret_key'] !== '';
        $envReady = static::envFlutterwavePublicKey() !== '' && static::envFlutterwaveSecretKey() !== '';

        $source = 'none';
        if ($adminReady) {
            $source = 'admin';
        } elseif ($stored['public_key'] !== '' || $stored['secret_key'] !== '') {
            $source = 'mixed';
        } elseif ($envReady) {
            $source = 'env';
        }

        return [
            'source' => $source,
            'configured' => $public !== '' && $secret !== '',
            'available' => $public !== '' && $secret !== '' && ! static::flutterwavePaymentsLocked(),
            'is_test' => static::isFlutterwaveTestKey($public) || static::isFlutterwaveTestKey($secret),
            'admin_public_set' => $stored['public_key'] !== '',
            'admin_secret_set' => $stored['secret_key'] !== '',
            'admin_hash_set' => $stored['webhook_hash'] !== '',
            'env_public_set' => static::envFlutterwavePublicKey() !== '',
            'env_secret_set' => static::envFlutterwaveSecretKey() !== '',
            'public_key_masked' => static::maskFlutterwaveKey($public),
            'secret_key_masked' => static::maskFlutterwaveKey($secret),
            'webhook_hash_set' => $hash !== '',
        ];
    }

    /**
     * @param  array{public_key?: string, secret_key?: string, webhook_hash?: string}  $data
     */
    public static function saveFlutterwaveApiKeys(array $data): void
    {
        $current = static::storedFlutterwaveKeys();

        $public = array_key_exists('public_key', $data)
            ? static::normalizeFlutterwavePublicKey((string) ($data['public_key'] ?? ''))
            : $current['public_key'];
        if ($public === '') {
            $public = $current['public_key'];
        }

        $secret = array_key_exists('secret_key', $data)
            ? static::normalizeFlutterwaveSecretKey((string) ($data['secret_key'] ?? ''))
            : $current['secret_key'];
        if ($secret === '') {
            $secret = $current['secret_key'];
        }

        $hash = $current['webhook_hash'];
        if (array_key_exists('webhook_hash', $data)) {
            $incoming = trim((string) ($data['webhook_hash'] ?? ''));
            if ($incoming !== '') {
                $hash = $incoming;
            }
        }

        if ($public !== '' && $secret !== '' && static::isFlutterwaveTestKey($public) !== static::isFlutterwaveTestKey($secret)) {
            throw ValidationException::withMessages([
                'secret_key' => 'Public and secret keys must both be live or both be TEST keys.',
            ]);
        }

        static::set(self::FLUTTERWAVE_KEYS_KEY, [
            'public_key' => $public,
            'secret_key' => $secret !== '' ? static::sealSecret($secret) : '',
            'webhook_hash' => $hash !== '' ? static::sealSecret($hash) : '',
        ]);
    }

    public static function clearFlutterwaveApiKeys(): void
    {
        static::set(self::FLUTTERWAVE_KEYS_KEY, [
            'public_key' => '',
            'secret_key' => '',
            'webhook_hash' => '',
        ]);
    }

    public static function normalizeFlutterwavePublicKey(string $key): string
    {
        $key = trim($key, " \t\n\r\0\x0B\"'");
        if ($key === '') {
            return '';
        }

        if (! str_starts_with(strtoupper($key), 'FLWPUBK')) {
            throw ValidationException::withMessages([
                'public_key' => 'Use a Flutterwave public key (starts with FLWPUBK- or FLWPUBK_TEST-).',
            ]);
        }

        return $key;
    }

    public static function normalizeFlutterwaveSecretKey(string $key): string
    {
        $key = trim($key, " \t\n\r\0\x0B\"'");
        if ($key === '') {
            return '';
        }

        if (! str_starts_with(strtoupper($key), 'FLWSECK')) {
            throw ValidationException::withMessages([
                'secret_key' => 'Use a Flutterwave secret key (starts with FLWSECK- or FLWSECK_TEST-).',
            ]);
        }

        return $key;
    }

    public static function isFlutterwaveTestKey(string $key): bool
    {
        $upper = strtoupper($key);

        return str_contains($upper, 'PUBK_TEST') || str_contains($upper, 'SECK_TEST');
    }

    public static function maskFlutterwaveKey(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }

        $len = strlen($key);
        if ($len <= 12) {
            return substr($key, 0, 4).str_repeat('•', max(4, $len - 4));
        }

        return substr($key, 0, 8).str_repeat('•', max(4, $len - 12)).substr($key, -4);
    }

    public static function korapayPaymentsLocked(): bool
    {
        $raw = static::get(self::KORAPAY_PAYMENTS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        return is_array($decoded) && (bool) ($decoded['locked'] ?? false);
    }

    public static function saveKorapayPaymentsSettings(array $data): void
    {
        static::set(self::KORAPAY_PAYMENTS_KEY, [
            'locked' => (bool) ($data['locked'] ?? false),
        ]);
    }

    /**
     * @return array{public_key: string, secret_key: string}
     */
    public static function storedKorapayKeys(): array
    {
        $raw = static::get(self::KORAPAY_KEYS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return ['public_key' => '', 'secret_key' => ''];
        }

        return [
            'public_key' => static::asString($decoded['public_key'] ?? ''),
            'secret_key' => static::unsealSecret($decoded['secret_key'] ?? ''),
        ];
    }

    public static function envKorapayPublicKey(): string
    {
        return trim((string) config('services.korapay.public_key', ''), " \t\n\r\0\x0B\"'");
    }

    public static function envKorapaySecretKey(): string
    {
        return trim((string) config('services.korapay.secret_key', ''), " \t\n\r\0\x0B\"'");
    }

    public static function resolvedKorapayPublicKey(): string
    {
        $admin = static::storedKorapayKeys()['public_key'];

        return $admin !== '' ? $admin : static::envKorapayPublicKey();
    }

    public static function resolvedKorapaySecretKey(): string
    {
        $admin = static::storedKorapayKeys()['secret_key'];

        return $admin !== '' ? $admin : static::envKorapaySecretKey();
    }

    /**
     * Status for admin UI (never includes full secrets).
     *
     * @return array<string, mixed>
     */
    public static function korapayKeysStatus(): array
    {
        $stored = static::storedKorapayKeys();
        $public = static::resolvedKorapayPublicKey();
        $secret = static::resolvedKorapaySecretKey();
        $adminReady = $stored['public_key'] !== '' && $stored['secret_key'] !== '';
        $envReady = static::envKorapayPublicKey() !== '' && static::envKorapaySecretKey() !== '';

        $source = 'none';
        if ($adminReady) {
            $source = 'admin';
        } elseif ($stored['public_key'] !== '' || $stored['secret_key'] !== '') {
            $source = 'mixed';
        } elseif ($envReady) {
            $source = 'env';
        }

        return [
            'source' => $source,
            'configured' => $public !== '' && $secret !== '',
            'available' => $public !== '' && $secret !== '' && ! static::korapayPaymentsLocked(),
            'locked' => static::korapayPaymentsLocked(),
            'is_test' => static::isKorapayTestKey($public) || static::isKorapayTestKey($secret),
            'admin_public_set' => $stored['public_key'] !== '',
            'admin_secret_set' => $stored['secret_key'] !== '',
            'public_key_masked' => static::maskFlutterwaveKey($public),
            'secret_key_masked' => static::maskFlutterwaveKey($secret),
            'webhook_url' => url('/webhooks/korapay'),
        ];
    }

    /**
     * @param  array{public_key?: string, secret_key?: string}  $data
     */
    public static function saveKorapayApiKeys(array $data): void
    {
        $current = static::storedKorapayKeys();

        $public = static::normalizeKorapayKey((string) ($data['public_key'] ?? ''), 'pk_', 'public_key');
        if ($public === '') {
            $public = $current['public_key'];
        }

        $secret = static::normalizeKorapayKey((string) ($data['secret_key'] ?? ''), 'sk_', 'secret_key');
        if ($secret === '') {
            $secret = $current['secret_key'];
        }

        if ($public !== '' && $secret !== '' && static::isKorapayTestKey($public) !== static::isKorapayTestKey($secret)) {
            throw ValidationException::withMessages([
                'secret_key' => 'Public and secret keys must both be live or both be test keys.',
            ]);
        }

        static::set(self::KORAPAY_KEYS_KEY, [
            'public_key' => $public,
            'secret_key' => $secret !== '' ? static::sealSecret($secret) : '',
        ]);
    }

    public static function clearKorapayApiKeys(): void
    {
        static::set(self::KORAPAY_KEYS_KEY, [
            'public_key' => '',
            'secret_key' => '',
        ]);
    }

    public static function normalizeKorapayKey(string $key, string $prefix, string $field): string
    {
        $key = trim($key, " \t\n\r\0\x0B\"'");
        if ($key === '') {
            return '';
        }

        if (! str_starts_with(strtolower($key), $prefix)) {
            $label = $prefix === 'pk_' ? 'public' : 'secret';
            throw ValidationException::withMessages([
                $field => "Use a Korapay {$label} key (starts with {$prefix}live_ or {$prefix}test_).",
            ]);
        }

        return $key;
    }

    public static function isKorapayTestKey(string $key): bool
    {
        return str_contains(strtolower($key), '_test_');
    }

    /**
     * @return array{collections_enabled: bool, rmb_collections_enabled: bool, payouts_enabled: bool, auto_payout: bool, auto_payout_bank: bool, auto_payout_other_momo: bool, sandbox: bool}
     */
    public static function junipaySettings(): array
    {
        $raw = static::get(self::JUNIPAY_SETTINGS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);
        $decoded = is_array($decoded) ? $decoded : [];

        return [
            'collections_enabled' => (bool) ($decoded['collections_enabled'] ?? true),
            'rmb_collections_enabled' => (bool) ($decoded['rmb_collections_enabled'] ?? false),
            'payouts_enabled' => (bool) ($decoded['payouts_enabled'] ?? true),
            'auto_payout' => (bool) ($decoded['auto_payout'] ?? false),
            'auto_payout_bank' => (bool) ($decoded['auto_payout_bank'] ?? true),
            'auto_payout_other_momo' => (bool) ($decoded['auto_payout_other_momo'] ?? true),
            'sandbox' => (bool) ($decoded['sandbox'] ?? config('services.junipay.sandbox', false)),
        ];
    }

    /** Junipay MoMo add-money for the RMB wallet (same keys as CityUnlock; no RMB withdrawal). */
    public static function junipayRmbCollectionsAvailable(): bool
    {
        $settings = static::junipaySettings();

        return $settings['collections_enabled']
            && $settings['rmb_collections_enabled']
            && static::resolvedJunipayClientId() !== ''
            && static::resolvedJunipayPrivateKey() !== '';
    }

    /**
     * Vodafone is stored as telecel. These stay manual together when that switch is off.
     *
     * @return list<string>
     */
    public static function otherMomoNetworks(): array
    {
        return ['telecel', 'vodafone', 'airteltigo', 'at', 'airtel', 'tigo'];
    }

    /**
     * Bank, Vodafone and AirtelTigo can each be kept manual. MTN stays automatic.
     */
    public static function autoPayoutAllowedFor(bool $isBank, ?string $network = null): bool
    {
        $settings = static::junipaySettings();
        if ($isBank) {
            return $settings['auto_payout_bank'];
        }

        $network = strtolower(trim((string) $network));

        return $settings['auto_payout_other_momo'] || ! in_array($network, static::otherMomoNetworks(), true);
    }

    /**
     * @param  array{collections_enabled?: bool, rmb_collections_enabled?: bool, payouts_enabled?: bool, auto_payout?: bool, auto_payout_bank?: bool, auto_payout_other_momo?: bool, sandbox?: bool}  $data
     */
    public static function saveJunipaySettings(array $data): void
    {
        $current = static::junipaySettings();

        static::set(self::JUNIPAY_SETTINGS_KEY, [
            'collections_enabled' => self::junipayFlag($data, 'collections_enabled', $current['collections_enabled']),
            'rmb_collections_enabled' => self::junipayFlag($data, 'rmb_collections_enabled', $current['rmb_collections_enabled']),
            'payouts_enabled' => self::junipayFlag($data, 'payouts_enabled', $current['payouts_enabled']),
            'auto_payout' => self::junipayFlag($data, 'auto_payout', $current['auto_payout']),
            'auto_payout_bank' => self::junipayFlag($data, 'auto_payout_bank', $current['auto_payout_bank']),
            'auto_payout_other_momo' => self::junipayFlag($data, 'auto_payout_other_momo', $current['auto_payout_other_momo']),
            'sandbox' => self::junipayFlag($data, 'sandbox', $current['sandbox']),
        ]);
    }

    /**
     * A posted false must stay off. The null coalesce operator treats false as missing.
     *
     * @param  array<string, mixed>  $data
     */
    private static function junipayFlag(array $data, string $key, bool $current): bool
    {
        if (! array_key_exists($key, $data)) {
            return $current;
        }

        $value = $data[$key];
        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{client_id: string, private_key: string}
     */
    public static function storedJunipayKeys(): array
    {
        $raw = static::get(self::JUNIPAY_KEYS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return ['client_id' => '', 'private_key' => ''];
        }

        return [
            'client_id' => static::asString($decoded['client_id'] ?? ''),
            'private_key' => static::unsealSecret($decoded['private_key'] ?? ''),
        ];
    }

    public static function resolvedJunipayClientId(): string
    {
        $admin = static::storedJunipayKeys()['client_id'];

        return $admin !== '' ? $admin : trim((string) config('services.junipay.client_id', ''), " \t\n\r\0\x0B\"'");
    }

    public static function resolvedJunipayPrivateKey(): string
    {
        $admin = static::storedJunipayKeys()['private_key'];

        return $admin !== '' ? $admin : static::normalizeJunipayPrivateKey((string) config('services.junipay.private_key', ''), false);
    }

    /**
     * Status for admin UI (never includes the private key).
     *
     * @return array<string, mixed>
     */
    public static function junipayStatus(): array
    {
        $stored = static::storedJunipayKeys();
        $clientId = static::resolvedJunipayClientId();
        $configured = $clientId !== '' && static::resolvedJunipayPrivateKey() !== '';
        $settings = static::junipaySettings();

        return [
            'source' => $stored['client_id'] !== '' || $stored['private_key'] !== '' ? 'admin' : ($configured ? 'env' : 'none'),
            'configured' => $configured,
            'collections_enabled' => $settings['collections_enabled'],
            'rmb_collections_enabled' => $settings['rmb_collections_enabled'],
            'payouts_enabled' => $settings['payouts_enabled'],
            'auto_payout' => $settings['auto_payout'],
            'auto_payout_bank' => $settings['auto_payout_bank'],
            'auto_payout_other_momo' => $settings['auto_payout_other_momo'],
            'sandbox' => $settings['sandbox'],
            'collections_available' => $configured && $settings['collections_enabled'],
            'rmb_collections_available' => $configured && $settings['collections_enabled'] && $settings['rmb_collections_enabled'],
            'payouts_available' => $configured && $settings['payouts_enabled'],
            'client_id' => $clientId,
            'admin_private_key_set' => $stored['private_key'] !== '',
            'callback_url' => url('/webhooks/junipay'),
        ];
    }

    /**
     * @param  array{client_id?: string, private_key?: string}  $data
     */
    public static function saveJunipayKeys(array $data): void
    {
        $current = static::storedJunipayKeys();

        $clientId = trim((string) ($data['client_id'] ?? ''), " \t\n\r\0\x0B\"'");
        if ($clientId === '') {
            $clientId = $current['client_id'];
        }

        $privateKey = static::normalizeJunipayPrivateKey((string) ($data['private_key'] ?? ''));
        if ($privateKey === '') {
            $privateKey = $current['private_key'];
        }

        static::set(self::JUNIPAY_KEYS_KEY, [
            'client_id' => $clientId,
            'private_key' => $privateKey !== '' ? static::sealSecret($privateKey) : '',
        ]);
    }

    public static function clearJunipayKeys(): void
    {
        static::set(self::JUNIPAY_KEYS_KEY, ['client_id' => '', 'private_key' => '']);
    }

    /**
     * Accepts a pasted PEM private key (also with literal "\n" from .env) and checks OpenSSL can read it.
     */
    public static function normalizeJunipayPrivateKey(string $key, bool $strict = true): string
    {
        $key = trim(str_replace(['\\n', "\r\n"], "\n", trim($key, " \t\n\r\0\x0B\"'")));
        if ($key === '') {
            return '';
        }

        if (! str_contains($key, 'PRIVATE KEY-----') || openssl_pkey_get_private($key) === false) {
            if (! $strict) {
                return '';
            }

            throw ValidationException::withMessages([
                'private_key' => 'Paste the full Junipay RSA private key, including the -----BEGIN PRIVATE KEY----- and -----END PRIVATE KEY----- lines.',
            ]);
        }

        return $key."\n";
    }

    private static function sealSecret(string $value): string
    {
        return 'enc:'.Crypt::encryptString($value);
    }

    private static function unsealSecret(mixed $value): string
    {
        $value = static::asString($value);
        if ($value === '') {
            return '';
        }

        if (! str_starts_with($value, 'enc:')) {
            return $value;
        }

        try {
            return Crypt::decryptString(substr($value, 4));
        } catch (\Throwable) {
            return '';
        }
    }

    /** Fee charged for a withdrawal to this payout channel (momo|bank). Flat/tier mode only. */
    public static function feeForPayoutType(?string $payoutType, float $amount = 0): float
    {
        $settings = static::withdrawalFeeSettings();
        $type = $payoutType === 'bank' ? 'bank' : 'momo';
        if ($type === 'momo') {
            if ($settings['applies_to'] !== 'none') {
                $tiers = static::resolvedMomoFeeTiers($settings);
                if ($tiers !== []) {
                    return static::feeFromMomoTiers($amount, $tiers);
                }

                if ((float) $settings['momo_amount'] > 0) {
                    return (float) $settings['momo_amount'];
                }
            }

            $percent = static::momoWithdrawalPercent();
            if ($percent > 0) {
                return max(0, round($amount * ($percent / 100), 2));
            }

            return 0.0;
        }

        if (! $settings['enabled'] || $settings['applies_to'] === 'none') {
            return 0.0;
        }

        $applies = $settings['applies_to'];
        if (! ($applies === 'all' || $applies === 'bank')) {
            return 0.0;
        }

        if ($settings['bank_tiers'] !== []) {
            return static::feeFromBankTiers($amount, $settings['bank_tiers'], (float) $settings['amount']);
        }

        return (float) $settings['amount'] > 0 ? (float) $settings['amount'] : 0.0;
    }

    /**
     * Percent charged on MoMo withdrawals when that fee type is turned on.
     * Bank withdrawals stay on the flat bands.
     */
    public static function momoWithdrawalPercent(): float
    {
        $auto = static::autoPaystackWithdrawSettings();
        // The percent is the customer MoMo fee. Paystack auto-send can stay off
        // while Junipay pays the withdrawal.
        if ($auto['fee_mode'] !== 'percent') {
            return 0.0;
        }

        return max(0, (float) $auto['fee_percent']);
    }

    /**
     * Fee the customer pays. Bank uses the flat bands.
     * MoMo uses the percent fee when that is turned on, otherwise the flat MoMo amount.
     */
    public static function feeForWithdrawal(float $amount, ?string $payoutType): float
    {
        return static::feeForPayoutType($payoutType, $amount);
    }

    public static function junipayAutoPayout(): bool
    {
        return static::junipaySettings()['auto_payout']
            && app(\App\Services\JunipayService::class)->payoutsAvailable();
    }

    /**
     * Client-facing fee summary for wallet / withdraw screens.
     *
     * @return array{
     *   mode: string,
     *   enabled: bool,
     *   amount: float,
     *   momo_amount: float,
     *   percent: float,
     *   momo_percent: float,
     *   fee_flat: float,
     *   applies_to: string,
     *   auto_paystack: bool,
     *   auto_junipay: bool,
     *   bank_tiers: list<array{min: float, max: float|null, fee: float}>,
     *   momo_tiers: list<array{min: float, max: float|null, fee: float, mode: string}>
     * }
     */
    public static function withdrawalFeePayload(): array
    {
        $auto = static::autoPaystackWithdrawSettings();
        $flat = static::withdrawalFeeSettings();

        return [
            'mode' => 'flat',
            'enabled' => $flat['enabled'],
            'amount' => $flat['amount'],
            'momo_amount' => $flat['momo_amount'],
            'percent' => 0.0,
            'momo_percent' => static::momoWithdrawalPercent(),
            'fee_flat' => 0.0,
            'applies_to' => $flat['applies_to'],
            'auto_paystack' => (bool) $auto['enabled'],
            'auto_junipay' => static::junipayAutoPayout(),
            'bank_tiers' => $flat['bank_tiers'],
            'momo_tiers' => static::resolvedMomoFeeTiers($flat),
        ];
    }

    /**
     * @return array{
     *   enabled: bool,
     *   instructions: string,
     *   accounts: list<array<string, mixed>>
     * }
     */
    public static function manualFundingAccounts(): array
    {
        $raw = static::get(self::FUNDING_ACCOUNTS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            // No admin setting yet — enable CityShop MoMo defaults so wallet top-up works out of the box.
            $defaultEnabled = filter_var(
                env('MANUAL_WALLET_TOPUP_DEFAULT_ENABLED', true),
                FILTER_VALIDATE_BOOLEAN
            );

            return [
                'enabled' => $defaultEnabled,
                'instructions' => 'Send payment to one of the CityShop Mobile Money accounts below, then submit your proof and transaction reference so we can credit your wallet.',
                'accounts' => static::defaultCityShopMomoAccounts(),
            ];
        }

        $rawAccounts = $decoded['accounts'] ?? [];
        if (! is_array($rawAccounts)) {
            $rawAccounts = [];
        }

        $accounts = array_values(array_map(function ($account) {
            if (! is_array($account)) {
                return null;
            }

            $type = ($account['type'] ?? '') === 'bank' ? 'bank' : 'momo';
            $accountNumber = static::asString($account['account_number'] ?? '');
            $accountName = static::asString($account['account_name'] ?? '');

            // CityShop receive numbers should always show business + Robert Asare.
            $canonical = static::cityShopReceiveAccountName($accountNumber);
            if ($canonical !== null) {
                $accountName = $canonical;
            }

            $label = static::asString($account['label'] ?? '');
            $bankName = static::asString($account['bank_name'] ?? '');

            return [
                'type' => $type,
                'label' => $label,
                'account_name' => $accountName,
                'account_number' => $accountNumber,
                'network' => $type === 'momo'
                    ? (static::normalizeMomoNetwork($account['network'] ?? null) ?? 'mtn')
                    : null,
                'bank_name' => $type === 'bank'
                    ? ($bankName !== '' ? $bankName : ($label !== '' ? $label : null))
                    : null,
            ];
        }, $rawAccounts));

        $accounts = array_values(array_filter($accounts));
        $hadCustomAccounts = count($accounts) > 0;

        // Prefer explicit admin flag; if never set, default on. Empty+disabled = not configured yet.
        $explicitEnabled = array_key_exists('enabled', $decoded);
        $enabled = $explicitEnabled
            ? (bool) $decoded['enabled']
            : filter_var(env('MANUAL_WALLET_TOPUP_DEFAULT_ENABLED', true), FILTER_VALIDATE_BOOLEAN);

        if ($explicitEnabled && ! $enabled && ! $hadCustomAccounts) {
            $enabled = filter_var(env('MANUAL_WALLET_TOPUP_DEFAULT_ENABLED', true), FILTER_VALIDATE_BOOLEAN);
        }

        return [
            'enabled' => $enabled,
            'instructions' => static::asString($decoded['instructions'] ?? '') !== ''
                ? static::asString($decoded['instructions'] ?? '')
                : 'Send payment to one of the CityShop Mobile Money accounts below, then submit your proof and transaction reference so we can credit your wallet.',
            'accounts' => $accounts,
        ];
    }

    /**
     * Canonical MoMo account name for CityShop’s public receive numbers.
     */
    public static function cityShopReceiveAccountName(string $accountNumber): ?string
    {
        $digits = preg_replace('/\D+/', '', $accountNumber) ?? '';

        return match ($digits) {
            '0539790093', '513014', '0273706541' => 'City Unlock Ventures / Robert Asare',
            default => null,
        };
    }

    /**
     * MTN / Telecel / AirtelTigo receive accounts used for manual deposits.
     *
     * @return list<array<string, mixed>>
     */
    public static function defaultCityShopMomoAccounts(): array
    {
        return [
            [
                'type' => 'momo',
                'label' => 'MTN Mobile Money',
                'account_name' => 'City Unlock Ventures / Robert Asare',
                'account_number' => '0539790093',
                'network' => 'mtn',
                'bank_name' => null,
            ],
            [
                'type' => 'momo',
                'label' => 'Telecel Cash',
                'account_name' => 'City Unlock Ventures / Robert Asare',
                'account_number' => '513014',
                'network' => 'telecel',
                'bank_name' => null,
            ],
            [
                'type' => 'momo',
                'label' => 'AirtelTigo Cash',
                'account_name' => 'City Unlock Ventures / Robert Asare',
                'account_number' => '0273706541',
                'network' => 'airteltigo',
                'bank_name' => null,
            ],
        ];
    }

    /**
     * Fill in any missing CityShop MoMo network so buyers never see “Not configured”.
     *
     * @param  list<array<string, mixed>>  $accounts
     * @return list<array<string, mixed>>
     */
    public static function ensureCityShopMomoAccounts(array $accounts): array
    {
        $byNetwork = [];
        foreach ($accounts as $account) {
            if (($account['type'] ?? '') !== 'momo') {
                continue;
            }
            $network = static::normalizeMomoNetwork($account['network'] ?? null);
            if ($network) {
                $byNetwork[$network] = true;
            }
        }

        foreach (static::defaultCityShopMomoAccounts() as $default) {
            $network = $default['network'];
            if (! isset($byNetwork[$network])) {
                $accounts[] = $default;
                $byNetwork[$network] = true;
            }
        }

        return array_values($accounts);
    }

    /**
     * @param  array{enabled?: bool, instructions?: string, accounts?: list<array<string, mixed>>}  $data
     */
    public static function saveManualFundingAccounts(array $data): void
    {
        static::set(self::FUNDING_ACCOUNTS_KEY, [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'instructions' => (string) ($data['instructions'] ?? ''),
            'accounts' => array_values($data['accounts'] ?? []),
        ]);
    }

    private static function asString(mixed $value): string
    {
        if (is_string($value) || is_numeric($value)) {
            return trim((string) $value);
        }

        return '';
    }

    private static function asFloat(mixed $value, float $fallback): float
    {
        return is_numeric($value) ? (float) $value : $fallback;
    }

    /**
     * Normalize free-text / legacy network labels to canonical ids: mtn|telecel|airteltigo.
     */
    public static function normalizeMomoNetwork(mixed $network): ?string
    {
        if (! is_string($network) && ! is_numeric($network)) {
            return null;
        }

        $network = trim((string) $network);
        if ($network === '') {
            return null;
        }

        $raw = mb_strtolower(trim($network));
        $compact = str_replace([' ', '-', '_'], '', $raw);

        if (in_array($compact, ['mtn', 'telecel', 'airteltigo'], true)) {
            return $compact;
        }

        return match (true) {
            str_contains($compact, 'mtn') => 'mtn',
            str_contains($compact, 'telecel'), str_contains($compact, 'vodafone') => 'telecel',
            str_contains($compact, 'airtel'), str_contains($compact, 'tigo') => 'airteltigo',
            default => null,
        };
    }

    /**
     * Paystack collection fee (wallet top-up + checkout). Admin can use one percent/flat fee or range flats.
     *
     * @return array{
     *   enabled: bool,
     *   mode: string,
     *   percent: float,
     *   flat: float,
     *   tiers: list<array{min: float, max: float|null, fee: float}>
     * }
     */
    public static function paystackFeeSettings(): array
    {
        $raw = static::get(self::PAYSTACK_FEE_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        if (! is_array($decoded)) {
            return static::defaultPaystackFeeSettings();
        }

        $mode = static::asString($decoded['mode'] ?? 'percent');
        if (! in_array($mode, ['percent', 'flat', 'tiers'], true)) {
            $mode = 'percent';
        }

        return [
            'enabled' => (bool) ($decoded['enabled'] ?? true),
            'mode' => $mode,
            'percent' => max(0, min(25, round(static::asFloat($decoded['percent'] ?? 1.95, 1.95), 4))),
            'flat' => max(0, round(static::asFloat($decoded['flat'] ?? 0, 0), 2)),
            'tiers' => static::normalizePaystackFeeTiers($decoded['tiers'] ?? null),
        ];
    }

    /**
     * @return array{
     *   enabled: bool,
     *   mode: string,
     *   percent: float,
     *   flat: float,
     *   tiers: list<array{min: float, max: float|null, fee: float}>
     * }
     */
    public static function defaultPaystackFeeSettings(): array
    {
        return [
            'enabled' => true,
            'mode' => 'percent',
            'percent' => 1.95,
            'flat' => 0.0,
            'tiers' => static::defaultPaystackFeeTiers(),
        ];
    }

    /**
     * @return list<array{min: float, max: float|null, fee: float}>
     */
    public static function defaultPaystackFeeTiers(): array
    {
        return [
            ['min' => 1.0, 'max' => 99.99, 'fee' => 1.0],
            ['min' => 100.0, 'max' => 999.99, 'fee' => 2.0],
            ['min' => 1000.0, 'max' => null, 'fee' => 5.0],
        ];
    }

    /**
     * @param  mixed  $raw
     * @return list<array{min: float, max: float|null, fee: float}>
     */
    public static function normalizePaystackFeeTiers(mixed $raw): array
    {
        if (! is_array($raw) || $raw === []) {
            return static::defaultPaystackFeeTiers();
        }

        $tiers = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $min = max(0, round(static::asFloat($row['min'] ?? 0, 0), 2));
            $fee = max(0, round(static::asFloat($row['fee'] ?? 0, 0), 2));
            $maxRaw = $row['max'] ?? null;
            $max = $maxRaw === null || $maxRaw === '' || ! is_numeric($maxRaw)
                ? null
                : max($min, round((float) $maxRaw, 2));
            $tiers[] = ['min' => $min, 'max' => $max, 'fee' => $fee];
        }

        if ($tiers === []) {
            return static::defaultPaystackFeeTiers();
        }

        usort($tiers, fn ($a, $b) => $a['min'] <=> $b['min']);

        return array_values($tiers);
    }

    /**
     * @param  array{
     *   enabled?: bool,
     *   mode?: string,
     *   percent?: float|int|string,
     *   flat?: float|int|string,
     *   tiers?: list<array{min?: float|int|string, max?: float|int|string|null, fee?: float|int|string}>
     * }  $data
     */
    public static function savePaystackFeeSettings(array $data): void
    {
        $mode = (string) ($data['mode'] ?? 'percent');
        if (! in_array($mode, ['percent', 'flat', 'tiers'], true)) {
            $mode = 'percent';
        }

        static::set(self::PAYSTACK_FEE_KEY, [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'mode' => $mode,
            'percent' => max(0, min(25, round((float) ($data['percent'] ?? 1.95), 4))),
            'flat' => max(0, round((float) ($data['flat'] ?? 0), 2)),
            'tiers' => static::normalizePaystackFeeTiers($data['tiers'] ?? null),
        ]);
    }

    /**
     * Client-facing Paystack fee summary for wallet / checkout screens.
     *
     * @return array{
     *   enabled: bool,
     *   mode: string,
     *   percent: float,
     *   flat: float,
     *   tiers: list<array{min: float, max: float|null, fee: float}>
     * }
     */
    public static function paystackFeePayload(): array
    {
        return static::paystackFeeSettings();
    }

    /**
     * @return array{driver: string, failover: bool, alert_mobile_1: string, alert_mobile_2: string}
     */
    public static function smsSettings(): array
    {
        $raw = static::get(self::SMS_KEY);
        $decoded = is_array($raw)
            ? $raw
            : (is_string($raw) ? json_decode($raw, true) : null);

        $envDriver = static::normalizeSmsDriver((string) config('services.sms.driver', 'formula_dc'));
        $driver = is_array($decoded)
            ? static::normalizeSmsDriver((string) ($decoded['driver'] ?? $envDriver))
            : $envDriver;

        return [
            'driver' => $driver,
            'failover' => is_array($decoded) ? (bool) ($decoded['failover'] ?? false) : false,
            'code_channel' => is_array($decoded)
                ? static::normalizeCodeChannel((string) ($decoded['code_channel'] ?? 'sms'))
                : 'sms',
            'alert_mobile_1' => is_array($decoded) ? (string) ($decoded['alert_mobile_1'] ?? '') : '',
            'alert_mobile_2' => is_array($decoded) ? (string) ($decoded['alert_mobile_2'] ?? '') : '',
            'alert_mobile_3' => is_array($decoded) ? (string) ($decoded['alert_mobile_3'] ?? '') : '',
            'alert_mobile_4' => is_array($decoded) ? (string) ($decoded['alert_mobile_4'] ?? '') : '',
        ];
    }

    /**
     * @param  array{driver?: string, failover?: bool, alert_mobile_1?: string, alert_mobile_2?: string, alert_mobile_3?: string, alert_mobile_4?: string}  $data
     */
    public static function saveSmsSettings(array $data): void
    {
        $driver = static::normalizeSmsDriver((string) ($data['driver'] ?? 'formula_dc'));
        $current = static::smsSettings();
        $failover = array_key_exists('failover', $data)
            ? (bool) $data['failover']
            : ($driver === 'txtconnect' ? false : $current['failover']);

        static::set(self::SMS_KEY, [
            'driver' => $driver,
            'failover' => $failover,
            'code_channel' => array_key_exists('code_channel', $data)
                ? static::normalizeCodeChannel((string) $data['code_channel'])
                : $current['code_channel'],
            'alert_mobile_1' => array_key_exists('alert_mobile_1', $data)
                ? trim((string) $data['alert_mobile_1'])
                : $current['alert_mobile_1'],
            'alert_mobile_2' => array_key_exists('alert_mobile_2', $data)
                ? trim((string) $data['alert_mobile_2'])
                : $current['alert_mobile_2'],
            'alert_mobile_3' => array_key_exists('alert_mobile_3', $data)
                ? trim((string) $data['alert_mobile_3'])
                : $current['alert_mobile_3'],
            'alert_mobile_4' => array_key_exists('alert_mobile_4', $data)
                ? trim((string) $data['alert_mobile_4'])
                : $current['alert_mobile_4'],
        ]);
    }

    /** Extra Ghana numbers that always get admin SMS (withdrawal, deposit, China transfer, GSM Tools, Ghana Card). */
    public static function adminAlertNumbers(): array
    {
        $settings = static::smsSettings();

        return array_values(array_filter([
            $settings['alert_mobile_1'],
            $settings['alert_mobile_2'],
            $settings['alert_mobile_3'],
            $settings['alert_mobile_4'],
        ], fn ($phone) => is_string($phone) && trim($phone) !== ''));
    }

    public static function smsDriver(): string
    {
        return static::smsSettings()['driver'];
    }

    public static function smsFailoverEnabled(): bool
    {
        return static::smsSettings()['failover'];
    }

    public static function normalizeCodeChannel(string $channel): string
    {
        return in_array($channel, ['sms', 'email', 'both'], true) ? $channel : 'sms';
    }

    private static function normalizeSmsDriver(string $driver): string
    {
        $driver = strtolower(trim($driver));

        return match ($driver) {
            'txtconnect', 'txt_connect', 'txt-connect' => 'txtconnect',
            'formula_dc', 'formula', 'formula-dc' => 'formula_dc',
            default => 'formula_dc',
        };
    }
}
