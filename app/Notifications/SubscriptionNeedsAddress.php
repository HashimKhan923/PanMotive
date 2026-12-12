<?php

namespace App\Notifications;

use App\Models\Subscription;
use App\Notifications\Concerns\QueuesEmail;
use App\Notifications\Messages\PanmotiveMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** A Subscribe & Save delivery couldn't go out because of its address; the subscription is paused. */
class SubscriptionNeedsAddress extends Notification implements ShouldQueue
{
    use Queueable, QueuesEmail;

    public function __construct(public Subscription $subscription, public ?string $blockedState = null) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function why(): string
    {
        return $this->blockedState
            ? 'The seller can\'t ship this part to '.$this->blockedState.'.'
            : 'We don\'t have a delivery address for it.';
    }

    public function toMail(object $notifiable): PanmotiveMail
    {
        return PanmotiveMail::to($notifiable)
            ->subject('Your Subscribe & Save delivery is paused: check the address')
            ->preheader('Nothing was charged.')
            ->line("Your repeat delivery of \"{$this->subscription->product?->title}\" is paused. {$this->why()}")
            ->line('You haven\'t been charged. Update the delivery address, then press Resume.')
            ->action('Update address', route('subscriptions.index'))
            ->reason('You’re getting this email because you have a Subscribe & Save subscription on Panmotive.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription_needs_address',
            'title' => 'Subscription paused: check the address',
            'body' => ($this->subscription->product?->title ?? 'Your subscription').'. '.$this->why(),
            'url' => route('subscriptions.index'),
        ];
    }
}
