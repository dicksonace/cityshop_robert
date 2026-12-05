<?php

namespace App\Http\Controllers\Shop;

use App\Enums\WalletTransactionType;
use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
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
use App\Support\WithdrawalPresentation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function __construct(
        private PaystackService $paystack,
        private FlutterwaveService $flutterwave,
    ) {}

    private function safeWalletFlag(callable $callback): bool
    {
        try {
            return (bool) $callback();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function safeWalletValue(callable $callback, mixed $fallback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            report($e);

            return $fallback;
        }
    }

    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->user()->isSeller()) {
            return redirect()->route('seller.wallet');
        }

        abort_unless($request->user()->isBuyer(), 403);

        $userId = $request->user()->id;
        $wallet = WalletService::ensure($request->user());
        $currency = strtoupper(trim((string) $request->query('currency', 'all')));

        $transactions = WalletTransaction::where('user_id', $userId)
            ->where('type', '!=', WalletTransactionType::WithdrawalCompleted)
            ->when(in_array($currency, ['GHS', 'RMB'], true), fn ($q) => $q->where('currency', $currency))
            ->with('withdrawal:id,status,momo_number,fee,network,payout_channel,junipay_trans_id,junipay_reference,junipay_status,updated_at')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        app(WithdrawalPayoutService::class)->refreshJunipayOnTransactions($transactions->getCollection());

        WalletTransactionService::attachRunningBalances(
            $userId,
            $transactions->getCollection(),
            (float) $wallet->available_balance,
            (float) $wallet->pending_balance,
            (float) $wallet->rmb_balance,
        );
        $transactions->getCollection()->each(function (WalletTransaction $tx) {
            $tx->setAttribute('type_label', WalletTransactionService::displayTypeLabel($tx));
            $tx->setAttribute('description', WalletTransactionService::displayDescription($tx));
            $tx->setAttribute('currency', strtoupper((string) ($tx->currency ?? 'GHS')));
        });

        $withdrawals = Withdrawal::where('user_id', $userId)
            ->latest()
            ->paginate(5, ['*'], 'withdrawals_page')
            ->withQueryString();

        $hasPendingWithdrawal = Withdrawal::where('user_id', $userId)
            ->whereIn('status', [WithdrawalStatus::Pending, WithdrawalStatus::Processing])
            ->exists();

        try {
            $funding = PlatformSettings::manualFundingAccounts();
        } catch (\Throwable $e) {
            report($e);
            $funding = ['enabled' => false, 'accounts' => [], 'instructions' => ''];
        }

        $accounts = is_array($funding['accounts'] ?? null) ? $funding['accounts'] : [];
        $manualOn = (bool) ($funding['enabled'] ?? false) && count($accounts) > 0;

        return Inertia::render('shop/wallet', [
            'wallet' => $wallet->toFrontendArray(),
            'transactions' => $transactions,
            'currencyFilter' => in_array($currency, ['GHS', 'RMB'], true) ? $currency : 'all',
            'withdrawals' => $withdrawals,
            'hasPendingWithdrawal' => $hasPendingWithdrawal,
            'paystackConfigured' => $this->safeWalletFlag(fn () => $this->paystack->isRechargeOffered()),
            'paystackPublicKey' => config('services.paystack.public_key'),
            'paystackFee' => $this->safeWalletValue(fn () => $this->paystack->rechargeFeePayload(), [
                'enabled' => false,
                'mode' => 'percent',
                'percent' => 0.0,
                'flat' => 0.0,
                'tiers' => [],
            ]),
            'flutterwaveConfigured' => $this->safeWalletFlag(fn () => $this->flutterwave->isAvailable()),
            'korapayConfigured' => app(\App\Services\KorapayService::class)->isAvailable(),
            'junipayConfigured' => app(\App\Services\JunipayService::class)->isAvailable(),
            'manualTopUpEnabled' => $manualOn,
            'manualFundingAccounts' => $manualOn ? $accounts : [],
            'hasPaymentPin' => PaymentPinService::hasPin($request->user()),
            'kyc' => $this->safeWalletValue(fn () => KycService::payload($request->user(), withPhotos: false), [
                'status' => 'unverified',
                'status_label' => 'Not verified',
                'can_store_funds' => false,
                'can_submit' => true,
            ]),
            'canUseRmbWallet' => $this->safeWalletFlag(fn () => (bool) $request->user()->canUseRmbWallet()),
        ]);
    }

    public function createWithdraw(Request $request): Response
    {
        abort_unless($request->user()->isBuyer(), 403);

        $userId = $request->user()->id;
        $wallet = WalletService::ensure($request->user());

        $withdrawals = Withdrawal::where('user_id', $userId)
            ->latest()
            ->paginate(10, ['*'], 'withdrawals_page')
            ->withQueryString();

        $hasPendingWithdrawal = Withdrawal::where('user_id', $userId)
            ->whereIn('status', [WithdrawalStatus::Pending, WithdrawalStatus::Processing])
            ->exists();

        return Inertia::render('shop/wallet-withdraw', [
            'wallet' => $wallet->toFrontendArray(),
            'withdrawals' => $withdrawals,
            'hasPendingWithdrawal' => $hasPendingWithdrawal,
            'withdrawalFee' => PlatformSettings::withdrawalFeePayload(),
            'hasPaymentPin' => PaymentPinService::hasPin($request->user()),
            'withdrawalAccounts' => WithdrawalAccountService::listFor($request->user()),
            'withdrawalRestricted' => (bool) $request->user()->withdrawal_restricted,
            'withdrawalRestrictionNote' => $request->user()->withdrawalRestrictionMessage(),
        ]);
    }

    public function storeWithdrawalAccount(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isBuyer(), 403);

        $validated = $request->validate([
            'payout_type' => ['required', 'in:momo,bank'],
            'network' => [
                'required',
                'string',
                $request->input('payout_type') === 'bank'
                    ? GhanaBanks::validationRule()
                    : 'in:mtn,telecel,airteltigo',
            ],
            'account_number' => ['required', 'string', 'max:30'],
            'account_name' => ['required', 'string', 'max:255', 'not_regex:/^\d+([.,]\d+)?$/'],
        ], [
            'account_name.not_regex' => 'Enter the name registered on the account, not a number.',
        ]);

        WithdrawalAccountService::remember(
            $request->user(),
            $validated['payout_type'],
            $validated['network'],
            $validated['account_number'],
            $validated['account_name'],
        );

        return back()->with('success', 'Withdrawal account saved. It will be here next time.');
    }

    public function destroyWithdrawalAccount(Request $request, \App\Models\SellerPayoutMethod $withdrawalAccount): RedirectResponse
    {
        abort_unless($request->user()->isBuyer(), 403);
        abort_unless($withdrawalAccount->user_id === $request->user()->id, 403);
        WithdrawalAccountService::forget($request->user(), $withdrawalAccount->id);

        return back()->with('success', 'Withdrawal account removed.');
    }

    public function addFunds(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->isBuyer(), 403);

        if (! $request->boolean('gsm')) {
            if ($request->expectsJson()) {
                if ($denied = KycService::denyStoreFundsResponse($request->user())) {
                    return $denied;
                }
            } elseif (! KycService::canStoreFunds($request->user())) {
                return back()->with('error', KycService::denyStoreFundsMessage($request->user()));
            }
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:5', 'max:50000'],
            'method' => ['required', 'in:momo,card'],
        ]);

        if (! $this->paystack->isRechargeOffered()) {
            $message = $this->paystack->unavailableMessage('recharge');

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503)
                : back()->with('error', $message);
        }

        try {
            $data = $this->paystack->initializeWalletTopUp(
                $request->user(),
                (float) $validated['amount'],
                $validated['method'],
                route('wallet.callback'),
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'authorization_url' => $data['authorization_url'],
                    'access_code' => $data['access_code'],
                    'reference' => $data['reference'],
                    'email' => $data['email'],
                    'amount' => $data['credit'],
                    'fee' => $data['fee'],
                    'charge' => $data['charge'],
                ]);
            }

            return Inertia::location($data['authorization_url']);
        } catch (\Throwable $e) {
            Log::error('Wallet top-up init failed', ['error' => $e->getMessage()]);
            $message = $e instanceof \RuntimeException
                ? $e->getMessage()
                : 'Could not start payment. Please try again.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 500)
                : back()->with('error', $message);
        }
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isBuyer(), 403);

        $reference = $request->query('reference');

        if (! $reference) {
            return redirect()->route('wallet.index')->with('error', 'Invalid payment reference.');
        }

        try {
            $data = $this->paystack->verifyTransaction($reference);

            if ($data['status'] !== 'success') {
                return redirect()->route('wallet.index')->with('error', 'Payment was not successful.');
            }

            $metadata = $data['metadata'] ?? [];
            if (($metadata['type'] ?? '') !== 'wallet_topup') {
                return redirect()->route('wallet.index')->with('error', 'Invalid wallet top-up.');
            }

            if ((int) ($metadata['user_id'] ?? 0) !== $request->user()->id) {
                return redirect()->route('wallet.index')->with('error', 'Payment does not belong to your account.');
            }

            $paid = round(((int) ($data['amount'] ?? 0)) / 100, 2);
            $method = (string) ($metadata['method'] ?? 'momo');
            $expected = isset($metadata['expected_amount']) ? (float) $metadata['expected_amount'] : null;
            $credit = $this->paystack->topUpCreditFromMetadata($metadata, $paid);

            if ($expected !== null && ! $this->paystack->amountsMatch($paid, $expected)) {
                Log::warning('Wallet top-up amount mismatch', [
                    'reference' => $reference,
                    'paid' => $paid,
                    'expected' => $expected,
                ]);

                return redirect()->route('wallet.index')->with('error', 'Payment amount could not be verified.');
            }

            WalletService::creditFromVerifiedTopUp($request->user()->id, $credit, $reference, $method);

            return redirect()->route('wallet.index')
                ->with('success', 'GH₵'.number_format($credit, 2).' credited to your wallet.');
        } catch (\Throwable $e) {
            Log::error('Wallet callback error', ['error' => $e->getMessage()]);

            return redirect()->route('wallet.index')->with('error', 'Payment verification failed.');
        }
    }

    public function addFundsFlutterwave(Request $request): RedirectResponse|JsonResponse
    {
        $gateway = HostedGateways::fromRequest($request);

        abort_unless($request->user()->isBuyer(), 403);

        if (! $request->boolean('gsm')) {
            if ($request->expectsJson()) {
                if ($denied = KycService::denyStoreFundsResponse($request->user())) {
                    return $denied;
                }
            } elseif (! KycService::canStoreFunds($request->user())) {
                return back()->with('error', KycService::denyStoreFundsMessage($request->user()));
            }
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:5', 'max:50000'],
            'method' => ['required', 'in:momo,card'],
            'wallet_currency' => ['sometimes', 'in:GHS,RMB,ghs,rmb'],
        ]);

        $walletCurrency = strtoupper((string) ($validated['wallet_currency'] ?? 'GHS'));
        $isRmb = $walletCurrency === 'RMB';
        $extraMeta = [];

        if ($isRmb) {
            if ($gateway->name() !== 'junipay') {
                return back()->with('error', 'RMB wallet add money is Junipay Mobile Money only.');
            }
            if (! PlatformSettings::junipayRmbCollectionsAvailable()) {
                return back()->with('error', 'RMB wallet Junipay add money is turned off.');
            }
            if (! $request->user()->canUseRmbWallet()) {
                return back()->with('error', 'China / RMB is not available for this account.');
            }
            if ($validated['method'] !== 'momo') {
                return back()->with('error', 'RMB wallet add money supports Mobile Money only.');
            }
            try {
                $quote = WalletService::convertQuote('ghs_to_rmb', (float) $validated['amount']);
            } catch (\RuntimeException $e) {
                return back()->with('error', $e->getMessage());
            }
            $extraMeta = [
                'wallet_currency' => 'RMB',
                'rmb_credit' => (float) $quote['amount_rmb'],
                'ghs_per_rmb' => $quote['rate'],
                'purpose' => 'rmb_wallet_topup',
            ];
        }

        if (! $gateway->isAvailable()) {
            $message = $gateway->unavailableMessage();

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503)
                : back()->with('error', $message);
        }

        try {
            $data = $gateway->initializeWalletTopUp(
                $request->user(),
                (float) $validated['amount'],
                $validated['method'],
                route('wallet.'.$gateway->name().'.callback'),
                null,
                $extraMeta,
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'authorization_url' => $data['authorization_url'],
                    'reference' => $data['reference'],
                    'email' => $data['email'],
                    'amount' => $data['credit'],
                    'rmb_credit' => $extraMeta['rmb_credit'] ?? null,
                    'fee' => $data['fee'],
                    'charge' => $data['charge'],
                    'gateway' => $gateway->name(),
                    'wallet_currency' => $walletCurrency,
                ]);
            }

            return Inertia::location($data['authorization_url']);
        } catch (\Throwable $e) {
            Log::error('Flutterwave wallet top-up init failed', ['error' => $e->getMessage()]);
            $message = $e instanceof \RuntimeException
                ? $e->getMessage()
                : 'Could not start payment. Please try again.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 500)
                : back()->with('error', $message);
        }
    }

    public function flutterwaveCallback(Request $request): RedirectResponse
    {
        $gateway = HostedGateways::fromRequest($request);

        abort_unless($request->user()?->isBuyer(), 403);

        $reference = (string) ($request->query('tx_ref') ?: $request->query('reference') ?: '');

        if ($reference === '') {
            return redirect()->route('wallet.index')->with('error', 'Invalid payment reference.');
        }

        try {
            $data = $gateway->verifyByReference($reference);

            if (! $gateway->isSuccessful($data)) {
                return redirect()->route('wallet.index')->with('error', 'Payment was not successful.');
            }

            $metadata = $gateway->normalizeMeta($data);
            if (($metadata['type'] ?? '') !== 'wallet_topup') {
                return redirect()->route('wallet.index')->with('error', 'Invalid wallet top-up.');
            }

            if ((int) ($metadata['user_id'] ?? 0) !== $request->user()->id) {
                return redirect()->route('wallet.index')->with('error', 'Payment does not belong to your account.');
            }

            $paid = $gateway->paidAmountGhs($data);
            $method = (string) ($metadata['method'] ?? 'momo');
            $expected = isset($metadata['expected_amount']) ? (float) $metadata['expected_amount'] : null;
            $credit = $gateway->topUpCreditFromMetadata($metadata, $paid);

            if ($expected !== null && ! $gateway->amountsMatch($paid, $expected)) {
                Log::warning('Flutterwave wallet top-up amount mismatch', [
                    'reference' => $reference,
                    'paid' => $paid,
                    'expected' => $expected,
                ]);

                return redirect()->route('wallet.index')->with('error', 'Payment amount could not be verified.');
            }

            $walletCurrency = strtoupper((string) ($metadata['wallet_currency'] ?? 'GHS'));
            if ($walletCurrency === 'RMB') {
                $rmbCredit = isset($metadata['rmb_credit']) ? (float) $metadata['rmb_credit'] : 0;
                if ($rmbCredit <= 0) {
                    return redirect()->route('wallet.china-rmb.index')->with('error', 'Invalid RMB credit amount.');
                }
                WalletService::creditRmbFromVerifiedTopUp($request->user()->id, $rmbCredit, $reference, $method);

                return redirect()->route('wallet.china-rmb.index')
                    ->with('success', '¥'.number_format($rmbCredit, 2).' credited to your RMB wallet.');
            }

            WalletService::creditFromVerifiedTopUp($request->user()->id, $credit, $reference, $method);

            return redirect()->route('wallet.index')
                ->with('success', 'GH₵'.number_format($credit, 2).' credited to your wallet.');
        } catch (\Throwable $e) {
            Log::error('Flutterwave wallet callback error', ['error' => $e->getMessage()]);

            return redirect()->route('wallet.index')->with('error', 'Payment verification failed.');
        }
    }

    public function withdraw(Request $request, \App\Services\WithdrawalRequestService $withdrawals): RedirectResponse
    {
        abort_unless($request->user()->isBuyer(), 403);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:10'],
            'payout_type' => ['required', 'in:momo,bank'],
            'momo_number' => ['required', 'string', 'max:30'],
            'account_name' => ['required', 'string', 'max:255', 'not_regex:/^\d+([.,]\d+)?$/'],
            'network' => [
                'required',
                'string',
                $request->input('payout_type') === 'bank'
                    ? GhanaBanks::validationRule()
                    : 'in:mtn,telecel,airteltigo',
            ],
            'payment_pin' => ['required', 'string', 'regex:/^\d{4}$/'],
        ], [
            'account_name.not_regex' => 'Enter the name registered on the account, not a number.',
        ]);

        PaymentPinService::assertValidForAction($request->user(), $validated['payment_pin']);

        try {
            $result = $withdrawals->submit($request->user(), [
                'amount' => (float) $validated['amount'],
                'payout_type' => $validated['payout_type'],
                'momo_number' => $validated['momo_number'],
                'account_name' => $validated['account_name'],
                'network' => $validated['network'],
            ]);
        } catch (\InvalidArgumentException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'amount' => [$e->getMessage()],
            ]);
        }

        return redirect()
            ->route('wallet.withdrawals.show', $result['withdrawal'])
            ->with('success', $result['message']);
    }

    public function showWithdrawal(Request $request, Withdrawal $withdrawal): Response|JsonResponse
    {
        abort_unless($withdrawal->user_id === $request->user()->id, 403);

        $view = WithdrawalPresentation::forUser(app(WithdrawalPayoutService::class)->refreshJunipay($withdrawal));

        if ($request->boolean('json') || $request->wantsJson()) {
            return response()->json(['data' => $view]);
        }

        return Inertia::render('shop/wallet/withdrawal-show', [
            'withdrawal' => $view,
        ]);
    }

    public function convertForm(Request $request): Response
    {
        abort_unless($request->user()?->canUseRmbWallet(), 403);

        $wallet = WalletService::ensure($request->user());

        $ghsToRmb = null;
        $rmbToGhs = null;
        try {
            $ghsToRmb = WalletService::convertQuote('ghs_to_rmb', 100);
        } catch (\RuntimeException) {
        }
        try {
            $rmbToGhs = WalletService::convertQuote('rmb_to_ghs', 100);
        } catch (\RuntimeException) {
        }

        return Inertia::render('shop/wallet/convert', [
            'wallet' => $wallet->toFrontendArray(),
            'sampleQuotes' => [
                'ghs_to_rmb' => $ghsToRmb,
                'rmb_to_ghs' => $rmbToGhs,
            ],
            'hasPaymentPin' => PaymentPinService::hasPin($request->user()),
            'kyc' => KycService::payload($request->user(), withPhotos: false),
        ]);
    }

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

    public function convert(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()?->canUseRmbWallet(), 403);

        if ($denied = RmbWalletGuard::denyRedirect($request->user())) {
            if ($request->expectsJson()) {
                return RmbWalletGuard::denyJson($request->user()) ?? response()->json(['message' => 'KYC required'], 403);
            }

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
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $result['message'],
                'data' => $result,
            ]);
        }

        return redirect()
            ->route('wallet.china-rmb.index')
            ->with('success', $result['message']);
    }
}
