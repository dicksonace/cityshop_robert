<?php

namespace App\Notifications;

use App\Channels\SmsChannel;
use App\Models\Wallet;
use App\Support\NotificationPrivacy;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RmbWalletFundedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public float $amount,
        public string $method,
        public string $reference,
        public ?float $availableBalance = null,
        public ?CarbonInterface $creditedAt = null,
    ) {}

    public function via(object $notifiable): array
    {
        $channels = ['mail'];
        if (filled($notifiable->mobile ?? null)) {
            $channels[] = SmsChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = '¥'.number_format($this->amount, 2);
        $method = NotificationPrivacy::fundingMethod($this->method);
        $when = NotificationPrivacy::stamp($this->creditedAt);
        $rmb = $this->availableBalanceRmb($notifiable);

        return (new MailMessage)
            ->subject("{$amount} credited to your CityUnlock RMB wallet")
            ->greeting('Hello '.(filled($notifiable->name ?? null) ? $notifiable->name : 'there').'!')
            ->line("{$amount} has been credited to your RMB wallet via {$method}.")
            ->line("Available Balance: RMB {$rmb}")
            ->line('Ref: '.$this->reference)
            ->line("Date: {$when}")
            ->action('View China / RMB', url('/wallet/china-rmb'));
    }

    public function toSms(object $notifiable): string
    {
        $when = NotificationPrivacy::stamp($this->creditedAt);
        $rmb = $this->availableBalanceRmb($notifiable);

        return 'CityUnlock: ¥'.number_format($this->amount, 2)
            ." credited to your RMB wallet.\nAvailable Balance: RMB {$rmb}\nRef: {$this->reference}.\nDate: {$when}.";
    }

    private function availableBalanceRmb(object $notifiable): string
    {
        $balance = $this->availableBalance;
        if ($balance === null) {
            $balance = (float) ($notifiable->wallet?->rmb_balance
                ?? Wallet::query()->where('user_id', $notifiable->id)->value('rmb_balance')
                ?? 0);
        }

        return number_format($balance, 2, '.', '');
    }
}
