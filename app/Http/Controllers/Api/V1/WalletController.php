<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Enums\WalletTopUpStatus;
use App\Enums\WalletTransactionType;
use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\Wallet;
use App\Models\WalletTopUpRequest;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
use App\Services\AdminNotifier;
use App\Services\FlutterwaveService;
use App\Services\KycService;
use App\Services\PaymentPinService;
use App\Services\PaystackService;
use App\Services\PlatformSettings;
use App\Services\RmbWalletGuard;
use App\Services\WalletService;
use App\Services\WalletTransactionService;
use App\Services\WithdrawalAccountService;
use App\Services\WithdrawalPayoutService;
use App\Support\GhanaBanks;
use App\Support\HostedGateways;
use App\Support\PaymentReference;
use App\Support\PayoutNetwork;
use App\Support\WithdrawalPresentation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WalletController extends Controller
{
    /** Same floor the web wallet enforces. */
    private const MINIMUM_WITHDRAWAL = 10;

    public function __construct(
        private PaystackService $paystack,
        private FlutterwaveService $flutterwave,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $wallet = WalletService::ensure($user);
        $funding = $this->safe(fn () => PlatformSettings::manualFundingAccounts(), [
            'enabled' => false,
            'accounts' => [],
        ]);
        $paystackOn = $this->safe(fn () => $this->paystack->isRechargeOffered(), false);
        $flutterwaveOn = $this->safe(fn () => $this->flutterwave->isAvailable(), false);
        $paystackFee = $this->safe(fn () => $this->paystack->rechargeFeePayload(), [
            'enabled' => false,
            'mode' => 'percent',
            'percent' => 0.0,
            'flat' => 0.0,
            'tiers' => [],
        ]);
        $kyc = $this->safe(fn () => KycService::payload($user, withPhotos: false), [
            'status' => 'unverified',
            'status_label' => 'Not verified',
            'can_store_funds' => false,
            'can_submit' => true,
        ]);
        $canUseRmb = $this->safe(fn () => $user->canUseRmbWallet(), false);
        $canUseGsm = $this->safe(fn () => $user->canUseGsmTools(), false);
        $accounts = is_array($funding['accounts'] ?? null) ? $funding['accounts'] : [];

        return response()->json([
            'data' => [
                'available_balance' => (float) $wallet->available_balance,
                'pending_balance' => (float) $wallet->pending_balance,
                'total_earnings' => (float) $wallet->total_earnings,
                'withdrawn_amount' => (float) $wallet->withdrawn_amount,
                'rmb_balance' => (float) ($wallet->rmb_balance ?? 0),
                'paystack_configured' => $paystackOn,
                'paystack_fee' => $paystackFee,
                'flutterwave_configured' => $flutterwaveOn,
                'korapay_configured' => app(\App\Services\KorapayService::class)->isAvailable(),
                'junipay_configured' => app(\App\Services\JunipayService::class)->isAvailable(),
                'online_gateways' => [
                    'paystack' => $paystackOn,
                    'flutterwave' => $flutterwaveOn,
                    'korapay' => app(\App\Services\KorapayService::class)->isAvailable(),
                    'junipay' => app(\App\Services\JunipayService::class)->isAvailable(),
                ],
                'manual_top_up_enabled' => ($funding['enabled'] ?? false) && count($accounts) > 0,
                'kyc' => $kyc,
                'can_use_rmb_wallet' => $canUseRmb,
                'can_use_gsm_tools' => $canUseGsm,
            ],
        ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Wallet extras (fees, KYC, China/RMB) must not take down the balance.
     *
     * @template T
     * @param  callable(): T  $callback
     * @param  T  $fallback
     * @return T
     */
    private function safe(callable $callback, mixed $fallback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            report($e);

            return $fallback;
        }
    }

    /**
     * Wallet ledger, newest first, with the running balance around each entry —
     * the same view the web wallet page shows.
     */
    public function transactions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $wallet = WalletService::ensure($user);
        $perPage = min(max((int) $request->integer('per_page', 20), 1), 50);
        $currency = strtoupper(trim((string) $request->query('currency', 'all')));

        $transactions = WalletTransaction::where('user_id', $user->id)
            ->where('type', '!=', WalletTransactionType::WithdrawalCompleted)
            ->when(in_array($currency, ['GHS', 'RMB'], true), fn ($q) => $q->where('currency', $currency))
            ->with('withdrawal:id,status,momo_number,fee,network,payout_channel,junipay_trans_id,junipay_reference,junipay_status,updated_at')
            ->latest()
            ->paginate($perPage);

        app(WithdrawalPayoutService::class)->refreshJunipayOnTransactions($transactions->getCollection());

        WalletTransactionService::attachRunningBalances(
            $user->id,
            $transactions->getCollection(),
            (float) $wallet->available_balance,
            (float) $wallet->pending_balance,
            (float) $wallet->rmb_balance,
        );
        WalletTransactionService::attachCounterpartyMobiles($transactions->getCollection());

        return response()->json([
            'data' => $transactions->getCollection()->map(fn (WalletTransaction $tx) => [
                'id' => $tx->id,
                'type' => $tx->type?->value ?? (string) $tx->getRawOriginal('type'),
                'type_label' => WalletTransactionService::displayTypeLabel($tx),
                'amount' => (float) $tx->amount,
                'currency' => strtoupper((string) ($tx->currency ?? 'GHS')),
                'description' => WalletTransactionService::displayDescription($tx),
                'reference' => $tx->reference,
                'created_at' => $tx->created_at?->toIso8601String(),
                'balance_before' => $tx->getAttribute('balance_before'),
                'balance_after' => $tx->getAttribute('balance_after'),
                'rmb_before' => $tx->getAttribute('rmb_before'),
                'rmb_after' => $tx->getAttribute('rmb_after'),
                'counterparty' => WalletTransactionService::counterpartyPayload($tx),
            ])->values(),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
            ],
        ]);
    }

    /**
     * Look up one ledger row by transfer/payment reference (chat receipts).
     */
    public function transactionByReference(Request $request, string $reference): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $reference = trim($reference);
        abort_if($reference === '', 404);

        $wallet = WalletService::ensure($user);
        $tx = WalletTransaction::where('user_id', $user->id)
            ->where('reference', $reference)
            ->where('type', '!=', WalletTransactionType::WithdrawalCompleted)
            ->with('withdrawal:id,status,momo_number,fee')
            ->latest('id')
            ->first();

        if (! $tx) {
            return response()->json(['message' => 'Transaction not found.'], 404);
        }

        WalletTransactionService::attachRunningBalances(
            $user->id,
            collect([$tx]),
            (float) $wallet->available_balance,
            (float) $wallet->pending_balance,
            (float) $wallet->rmb_balance,
        );
        WalletTransactionService::attachCounterpartyMobiles(collect([$tx]));

        return response()->json([
            'transaction' => [
                'id' => $tx->id,
                'type' => $tx->type?->value ?? (string) $tx->getRawOriginal('type'),
                'type_label' => WalletTransactionService::displayTypeLabel($tx),
                'amount' => (float) $tx->amount,
                'currency' => strtoupper((string) ($tx->currency ?? 'GHS')),
                'description' => WalletTransactionService::displayDescription($tx),
                'reference' => $tx->reference,
                'created_at' => $tx->created_at?->toIso8601String(),
                'balance_before' => $tx->getAttribute('balance_before'),
                'balance_after' => $tx->getAttribute('balance_after'),
                'rmb_before' => $tx->getAttribute('rmb_before'),
                'rmb_after' => $tx->getAttribute('rmb_after'),
                'counterparty' => WalletTransactionService::counterpartyPayload($tx),
            ],
        ]);
    }

    /** Quote GHS ↔ RMB convert (buyers only). */
    public function convertQuote(Request $request): JsonResponse
    {
        abort_unless($request->user()?->canUseRmbWallet(), 403);

        $validated = $request->validate([
            'direction' => ['required', 'in:ghs_to_rmb,rmb_to_ghs'],
            'amount' => ['required', 'numeric', 'min:1'],
        ]);

        try {
            $quote = WalletService::convertQuote($validated['direction'], (float) $validated['amount']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $wallet = WalletService::ensure($request->user());

        return response()->json([
            'data' => [
                ...$quote,
                'available_balance' => (float) $wallet->available_balance,
                'rmb_balance' => (float) $wallet->rmb_balance,
            ],
        ]);
    }

    /** Instant GHS ↔ RMB convert (buyers only). Requires KYC + payment PIN. */
    public function convert(Request $request): JsonResponse
    {
        abort_unless($request->user()?->canUseRmbWallet(), 403);

        if ($denied = RmbWalletGuard::denyJson($request->user())) {
            return $denied;
        }

        $validated = $request->validate([
            'direction' => ['required', 'in:ghs_to_rmb,rmb_to_ghs'],
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_pin' => ['required', 'string', 'regex:/^\d{4}$/'],
        ]);

        PaymentPinService::assertValidForAction($request->user(), $validated['payment_pin']);
        RmbWalletGuard::assertConvertVelocity($request->user());

        try {
            $result = WalletService::convert(
                $request->user(),
                $validated['direction'],
                (float) $validated['amount'],
                RmbWalletGuard::requestMeta($request),
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => $result['message'],
            'data' => $result,
        ]);
    }

    /**
     * Everything the app needs to draw the withdraw screen: how much can leave
     * the wallet, whether a request is already in flight, and past payouts.
     */
    public function withdrawals(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $wallet = WalletService::ensure($user);
        $withdrawals = Withdrawal::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (Withdrawal $item) => app(WithdrawalPayoutService::class)->refreshJunipay($item));

        return response()->json([
            'data' => $withdrawals->map(fn (Withdrawal $item) => $this->withdrawalPayload($item))->values(),
            'summary' => [
                'available_balance' => (float) $wallet->available_balance,
                'pending_balance' => (float) $wallet->pending_balance,
                'withdrawn_amount' => (float) $wallet->withdrawn_amount,
                'minimum' => self::MINIMUM_WITHDRAWAL,
                'has_pending' => $withdrawals->contains(
                    fn (Withdrawal $item) => in_array(
                        $item->status,
                        [WithdrawalStatus::Pending, WithdrawalStatus::Processing],
                        true,
                    ),
                ),
                'default_momo_number' => $user->mobile,
                'default_account_name' => null,
                'banks' => collect(GhanaBanks::OPTIONS)
                    ->map(fn (string $label, string $id) => ['id' => $id, 'label' => $label])
                    ->values()
                    ->all(),
                'withdrawal_fee' => PlatformSettings::withdrawalFeePayload(),
                'withdrawal_accounts' => WithdrawalAccountService::listFor($user),
                'withdrawal_restricted' => (bool) $user->withdrawal_restricted,
                'withdrawal_restriction_note' => $user->withdrawalRestrictionMessage(),
            ],
        ]);
    }

    public function storeWithdrawalAccount(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $payoutType = $request->input('payout_type');
        if (! in_array($payoutType, ['momo', 'bank'], true)) {
            $payoutType = GhanaBanks::isBank($request->input('network')) ? 'bank' : 'momo';
            $request->merge(['payout_type' => $payoutType]);
        }

        $validated = $request->validate([
            'payout_type' => ['required', 'in:momo,bank'],
            'network' => [
                'required',
                'string',
                $payoutType === 'bank'
                    ? GhanaBanks::validationRule()
                    : 'in:mtn,telecel,airteltigo',
            ],
            'account_number' => ['required', 'string', 'max:30'],
            'account_name' => ['required', 'string', 'max:255', 'not_regex:/^\d+([.,]\d+)?$/'],
        ], [
            'account_name.not_regex' => 'Enter the name registered on the account, not a number.',
        ]);

        $account = WithdrawalAccountService::remember(
            $user,
            $validated['payout_type'],
            $validated['network'],
            $validated['account_number'],
            $validated['account_name'],
        );

        return response()->json([
            'message' => 'Withdrawal account saved.',
            'data' => [
                'id' => $account->id,
                'type' => $account->type,
                'network' => $account->network,
                'network_label' => $account->networkLabel(),
                'account_number' => $account->account_number,
                'account_name' => $account->account_name,
                'is_default' => (bool) $account->is_default,
            ],
        ], 201);
    }

    public function destroyWithdrawalAccount(Request $request, \App\Models\SellerPayoutMethod $withdrawalAccount): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);
        abort_unless($withdrawalAccount->user_id === $user->id, 403);
        WithdrawalAccountService::forget($user, $withdrawalAccount->id);

        return response()->json(['message' => 'Withdrawal account removed.']);
    }

    public function showWithdrawal(Request $request, Withdrawal $withdrawal): JsonResponse
    {
        abort_unless($withdrawal->user_id === $request->user()->id, 403);
        $withdrawal = app(WithdrawalPayoutService::class)->refreshJunipay($withdrawal);

        return response()->json([
            'data' => $this->withdrawalPayload($withdrawal),
        ]);
    }

    /**
     * Mirrors the web buyer withdrawal: the amount leaves the available balance
     * straight away and only comes back if an admin rejects the request.
     */
    public function withdraw(Request $request, \App\Services\WithdrawalRequestService $withdrawals): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $payoutType = $request->input('payout_type');
        // Infer bank when the client sends a bank code without payout_type.
        if (! in_array($payoutType, ['momo', 'bank'], true)) {
            $payoutType = GhanaBanks::isBank($request->input('network')) ? 'bank' : 'momo';
            $request->merge(['payout_type' => $payoutType]);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:'.self::MINIMUM_WITHDRAWAL],
            'payout_type' => ['required', 'in:momo,bank'],
            'momo_number' => ['required', 'string', 'max:30'],
            'account_name' => ['required', 'string', 'max:255', 'not_regex:/^\d+([.,]\d+)?$/'],
            'network' => [
                'required',
                'string',
                $payoutType === 'bank'
                    ? GhanaBanks::validationRule()
                    : 'in:mtn,telecel,airteltigo',
            ],
            'payment_pin' => ['required', 'string', 'regex:/^\d{4}$/'],
            'payout_mode' => ['nullable', 'in:automatic,manual'],
        ], [
            'account_name.not_regex' => 'Enter the name registered on the account, not a number.',
        ]);

        PaymentPinService::assertValidForAction($user, $validated['payment_pin']);

        try {
            $result = $withdrawals->submit($user, [
                'amount' => (float) $validated['amount'],
                'payout_type' => $validated['payout_type'],
                'momo_number' => $validated['momo_number'],
                'account_name' => $validated['account_name'],
                'network' => $validated['network'],
                'payout_mode' => $validated['payout_mode'] ?? 'automatic',
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => $result['message'],
            'data' => $this->withdrawalPayload($result['withdrawal']),
            'wallet' => [
                'available_balance' => (float) $result['wallet']->available_balance,
                'pending_balance' => (float) $result['wallet']->pending_balance,
            ],
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function withdrawalPayload(Withdrawal $withdrawal): array
    {
        $view = WithdrawalPresentation::forUser($withdrawal);

        return array_merge($view, [
            'momo_number' => $withdrawal->momo_number,
            'account_name' => $withdrawal->account_name,
            'network' => $withdrawal->network,
            'network_label' => PayoutNetwork::label($withdrawal->network),
            'payout_channel_label' => match ($withdrawal->payout_channel) {
                'paystack' => 'Paystack',
                'bank' => 'Bank transfer',
                'momo' => 'Mobile Money',
                'manual' => 'Manual payout',
                default => $withdrawal->payout_channel
                    ? ucfirst((string) $withdrawal->payout_channel)
                    : 'Manual payout',
            },
        ]);
    }

    public function manualFunding(Request $request): JsonResponse
    {
        $settings = PlatformSettings::manualFundingAccounts();

        return response()->json([
            'enabled' => $settings['enabled'],
            'instructions' => $settings['instructions'],
            'accounts' => $settings['accounts'],
            'paystack_configured' => $this->paystack->isRechargeOffered(),
            'flutterwave_configured' => $this->flutterwave->isAvailable(),
            'korapay_configured' => app(\App\Services\KorapayService::class)->isAvailable(),
            'junipay_configured' => app(\App\Services\JunipayService::class)->isAvailable(),
            'requests' => WalletTopUpRequest::where('user_id', $request->user()->id)
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn (WalletTopUpRequest $item) => $this->manualTopUpPayload($item))
                ->values(),
        ]);
    }

    public function showManualTopUp(Request $request, WalletTopUpRequest $topUp): JsonResponse
    {
        abort_unless((int) $topUp->user_id === (int) $request->user()->id, 403);

        return response()->json(['data' => $this->manualTopUpPayload($topUp)]);
    }

    public function cancelManualTopUp(Request $request, WalletTopUpRequest $topUp): JsonResponse
    {
        abort_unless((int) $topUp->user_id === (int) $request->user()->id, 403);

        if ($topUp->status !== WalletTopUpStatus::Pending) {
            return response()->json(['message' => 'Only pending deposits can be cancelled.'], 422);
        }

        $topUp->update([
            'status' => WalletTopUpStatus::Cancelled,
            'admin_notes' => 'Cancelled by user.',
            'reviewed_at' => now(),
        ]);

        return response()->json([
            'message' => 'Deposit request cancelled.',
            'data' => $this->manualTopUpPayload($topUp->fresh()),
        ]);
    }

    public function initializePaystackTopUp(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:5', 'max:50000'],
            'method' => ['required', 'in:momo,card'],
            'gsm' => ['sometimes', 'boolean'],
        ]);

        if (! $request->boolean('gsm') && ($denied = KycService::denyStoreFundsResponse($user))) {
            return $denied;
        }

        if (! $this->paystack->isRechargeOffered()) {
            return response()->json(['message' => $this->paystack->unavailableMessage('recharge')], 503);
        }

        $callbackUrl = url('/api/v1/paystack/mobile-return');

        try {
            $data = $this->paystack->initializeWalletTopUp(
                $user,
                (float) $validated['amount'],
                $validated['method'],
                $callbackUrl,
                null,
                ['source' => 'mobile_app'],
            );

            return response()->json([
                'authorization_url' => $data['authorization_url'],
                'access_code' => $data['access_code'],
                'reference' => $data['reference'],
                'callback_url' => $callbackUrl,
                'amount' => $data['credit'],
                'fee' => $data['fee'],
                'charge' => $data['charge'],
                'currency' => 'GHS',
            ]);
        } catch (\Throwable $e) {
            Log::error('API wallet top-up init failed', ['error' => $e->getMessage()]);
            $message = $e instanceof \RuntimeException
                ? $e->getMessage()
                : 'Could not start payment. Please try again.';

            return response()->json(['message' => $message], 500);
        }
    }

    public function verifyPaystackTopUp(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:100'],
        ]);

        $reference = $validated['reference'];

        try {
            $data = $this->paystack->verifyTransaction($reference);

            if (($data['status'] ?? '') !== 'success') {
                return response()->json(['message' => 'Payment was not successful.'], 422);
            }

            $metadata = $data['metadata'] ?? [];
            if (($metadata['type'] ?? '') !== 'wallet_topup') {
                return response()->json(['message' => 'Invalid wallet top-up.'], 422);
            }

            if ((int) ($metadata['user_id'] ?? 0) !== $user->id) {
                return response()->json(['message' => 'Payment does not belong to your account.'], 403);
            }

            $paid = round(((int) ($data['amount'] ?? 0)) / 100, 2);
            $credit = $this->paystack->topUpCreditFromMetadata($metadata, $paid);
            if ($credit < 5) {
                return response()->json(['message' => 'Invalid payment amount.'], 422);
            }

            $expected = isset($metadata['expected_amount']) ? (float) $metadata['expected_amount'] : null;
            if ($expected !== null && ! $this->paystack->amountsMatch($paid, $expected)) {
                return response()->json(['message' => 'Payment amount could not be verified.'], 422);
            }

            $method = (string) ($metadata['method'] ?? 'momo');
            $credited = WalletService::creditFromVerifiedTopUp($user->id, $credit, $reference, $method);
            $wallet = WalletService::ensure($user);

            return response()->json([
                'message' => $credited
                    ? 'GH₵'.number_format($credit, 2).' credited to your wallet.'
                    : 'Payment already credited.',
                'amount' => $credit,
                'reference' => $reference,
                'already_credited' => ! $credited,
                'wallet' => [
                    'available_balance' => (float) $wallet->available_balance,
                    'pending_balance' => (float) $wallet->pending_balance,
                    'total_earnings' => (float) $wallet->total_earnings,
                    'withdrawn_amount' => (float) $wallet->withdrawn_amount,
                    'paystack_configured' => $this->paystack->isRechargeOffered(),
                    'paystack_fee' => $this->paystack->rechargeFeePayload(),
                    'flutterwave_configured' => $this->flutterwave->isAvailable(),
                    'korapay_configured' => app(\App\Services\KorapayService::class)->isAvailable(),
                    'junipay_configured' => app(\App\Services\JunipayService::class)->isAvailable(),
                    'manual_top_up_enabled' => PlatformSettings::manualFundingAccounts()['enabled'] ?? false,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('API wallet top-up verify failed', ['error' => $e->getMessage(), 'reference' => $reference]);

            return response()->json(['message' => 'Payment verification failed.'], 422);
        }
    }

    public function initializeFlutterwaveTopUp(Request $request): JsonResponse
    {
        $gateway = HostedGateways::fromRequest($request);

        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:5', 'max:50000'],
            'method' => ['required', 'in:momo,card'],
            'gsm' => ['sometimes', 'boolean'],
            'wallet_currency' => ['sometimes', 'in:GHS,RMB,ghs,rmb'],
        ]);

        $walletCurrency = strtoupper((string) ($validated['wallet_currency'] ?? 'GHS'));
        $isRmb = $walletCurrency === 'RMB';

        if ($isRmb) {
            if ($gateway->name() !== 'junipay') {
                return response()->json(['message' => 'RMB wallet add money is Junipay Mobile Money only.'], 422);
            }
            if (! PlatformSettings::junipayRmbCollectionsAvailable()) {
                return response()->json(['message' => 'RMB wallet Junipay add money is turned off.'], 503);
            }
            if (! $user->canUseRmbWallet()) {
                return response()->json(['message' => 'China / RMB is not available for this account.'], 403);
            }
            if ($validated['method'] !== 'momo') {
                return response()->json(['message' => 'RMB wallet add money supports Mobile Money only.'], 422);
            }
        }

        if (! $request->boolean('gsm') && ($denied = KycService::denyStoreFundsResponse($user))) {
            return $denied;
        }

        if (! $gateway->isAvailable()) {
            return response()->json(['message' => $gateway->unavailableMessage()], 503);
        }

        $callbackUrl = url('/api/v1/flutterwave/mobile-return');
        $extraMeta = ['source' => 'mobile_app'];
        $rmbCredit = null;

        try {
            if ($isRmb) {
                $quote = WalletService::convertQuote('ghs_to_rmb', (float) $validated['amount']);
                $rmbCredit = (float) $quote['amount_rmb'];
                $extraMeta = array_merge($extraMeta, [
                    'wallet_currency' => 'RMB',
                    'rmb_credit' => $rmbCredit,
                    'ghs_per_rmb' => $quote['rate'],
                    'purpose' => 'rmb_wallet_topup',
                ]);
            }

            $data = $gateway->initializeWalletTopUp(
                $user,
                (float) $validated['amount'],
                $validated['method'],
                $callbackUrl,
                null,
                $extraMeta,
            );

            return response()->json([
                'authorization_url' => $data['authorization_url'],
                'reference' => $data['reference'],
                'callback_url' => $callbackUrl,
                'amount' => $data['credit'],
                'rmb_credit' => $rmbCredit,
                'fee' => $data['fee'],
                'charge' => $data['charge'],
                'currency' => $isRmb ? 'RMB' : 'GHS',
                'wallet_currency' => $walletCurrency,
                'gateway' => $gateway->name(),
            ]);
        } catch (\Throwable $e) {
            Log::error('API Flutterwave wallet top-up init failed', ['error' => $e->getMessage()]);
            $message = $e instanceof \RuntimeException
                ? $e->getMessage()
                : 'Could not start payment. Please try again.';

            return response()->json(['message' => $message], 500);
        }
    }

    public function verifyFlutterwaveTopUp(Request $request): JsonResponse
    {
        $gateway = HostedGateways::fromRequest($request);

        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:100'],
        ]);

        $reference = $validated['reference'];

        try {
            $data = $gateway->verifyByReference($reference);

            if (! $gateway->isSuccessful($data)) {
                return response()->json(['message' => 'Payment was not successful.'], 422);
            }

            $metadata = $gateway->normalizeMeta($data);
            if (($metadata['type'] ?? '') !== 'wallet_topup') {
                return response()->json(['message' => 'Invalid wallet top-up.'], 422);
            }

            if ((int) ($metadata['user_id'] ?? 0) !== $user->id) {
                return response()->json(['message' => 'Payment does not belong to your account.'], 403);
            }

            $paid = $gateway->paidAmountGhs($data);
            $credit = $gateway->topUpCreditFromMetadata($metadata, $paid);
            if ($credit < 5) {
                return response()->json(['message' => 'Invalid payment amount.'], 422);
            }

            $expected = isset($metadata['expected_amount']) ? (float) $metadata['expected_amount'] : null;
            if ($expected !== null && ! $gateway->amountsMatch($paid, $expected)) {
                return response()->json(['message' => 'Payment amount could not be verified.'], 422);
            }

            $method = (string) ($metadata['method'] ?? 'momo');
            $walletCurrency = strtoupper((string) ($metadata['wallet_currency'] ?? 'GHS'));
            $isRmb = $walletCurrency === 'RMB';
            $rmbCredit = isset($metadata['rmb_credit']) ? (float) $metadata['rmb_credit'] : 0;

            if ($isRmb) {
                if ($rmbCredit <= 0) {
                    return response()->json(['message' => 'Invalid RMB credit amount.'], 422);
                }
                $credited = WalletService::creditRmbFromVerifiedTopUp($user->id, $rmbCredit, $reference, $method);
            } else {
                $credited = WalletService::creditFromVerifiedTopUp($user->id, $credit, $reference, $method);
            }
            $wallet = WalletService::ensure($user);

            return response()->json([
                'message' => $credited
                    ? ($isRmb
                        ? '¥'.number_format($rmbCredit, 2).' credited to your RMB wallet.'
                        : 'GH₵'.number_format($credit, 2).' credited to your wallet.')
                    : 'Payment already credited.',
                'amount' => $isRmb ? $rmbCredit : $credit,
                'reference' => $reference,
                'already_credited' => ! $credited,
                'wallet_currency' => $walletCurrency,
                'wallet' => [
                    'available_balance' => (float) $wallet->available_balance,
                    'rmb_balance' => (float) $wallet->rmb_balance,
                    'pending_balance' => (float) $wallet->pending_balance,
                    'total_earnings' => (float) $wallet->total_earnings,
                    'withdrawn_amount' => (float) $wallet->withdrawn_amount,
                    'paystack_configured' => $this->paystack->isRechargeOffered(),
                    'paystack_fee' => $this->paystack->rechargeFeePayload(),
                    'flutterwave_configured' => $this->flutterwave->isAvailable(),
                    'korapay_configured' => app(\App\Services\KorapayService::class)->isAvailable(),
                    'junipay_configured' => app(\App\Services\JunipayService::class)->isAvailable(),
                    'manual_top_up_enabled' => PlatformSettings::manualFundingAccounts()['enabled'] ?? false,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('API Flutterwave wallet top-up verify failed', ['error' => $e->getMessage(), 'reference' => $reference]);

            return response()->json(['message' => 'Payment verification failed.'], 422);
        }
    }

    public function manualTopUp(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [UserRole::Buyer, UserRole::Seller], true), 403);

        $settings = PlatformSettings::manualFundingAccounts();

        if (! $request->boolean('gsm') && ($denied = KycService::denyStoreFundsResponse($user))) {
            return $denied;
        }

        if (! $settings['enabled'] || count($settings['accounts']) === 0) {
            return response()->json(['message' => 'Manual top-up is not available right now.'], 422);
        }

        if (WalletTopUpRequest::where('user_id', $user->id)->where('status', WalletTopUpStatus::Pending)->exists()) {
            return response()->json(['message' => 'You already have a pending manual top-up.'], 422);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:10', 'max:500000'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'network' => ['required', 'string', 'in:mtn,telecel,airteltigo'],
            'user_note' => ['nullable', 'string', 'max:500'],
            'proof' => ['required', 'image', 'max:5120'],
        ]);

        $proofPath = $request->file('proof')->store('wallet-top-up-proofs', 'public');

        $topUp = WalletTopUpRequest::create([
            'user_id' => $user->id,
            'amount' => $validated['amount'],
            'payment_reference' => trim((string) ($validated['payment_reference'] ?? '')),
            'sender_name' => null,
            'sender_number' => null,
            'network' => $validated['network'],
            'proof_path' => $proofPath,
            'user_note' => $validated['user_note'] ?? null,
            'status' => WalletTopUpStatus::Pending,
        ]);

        try {
            AdminNotifier::depositProof($user, $topUp);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'message' => 'Payment proof submitted for verification.',
            'data' => $this->manualTopUpPayload($topUp),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function manualTopUpPayload(WalletTopUpRequest $item): array
    {
        return [
            'id' => $item->id,
            'amount' => (float) $item->amount,
            'payment_reference' => $item->payment_reference,
            'network' => $item->network,
            'user_note' => $item->user_note,
            'status' => $item->status->value,
            'admin_notes' => $item->admin_notes,
            'proof_url' => $item->proof_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($item->proof_path) : null,
            'created_at' => $item->created_at?->toIso8601String(),
            'reviewed_at' => $item->reviewed_at?->toIso8601String(),
        ];
    }
}
