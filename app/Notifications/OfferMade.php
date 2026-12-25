<?php

namespace App\Notifications;

use App\Enums\OfferStatus;
use App\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class OfferMade extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly Offer $offer) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** A message that was delayed until after the offer closed would only confuse. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->offer->refresh()->status === OfferStatus::Open;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $request = $this->offer->repairRequest;

        return (new MailMessage)
            ->subject("Can you take a $request->skill repair on $request->day?")
            ->line($request->details)
            ->line("Area: $request->area. Please answer before {$this->offer->expires_at->format('H:i')} UTC, or it goes to someone else.")
            ->action('Answer', self::link($this->offer));
    }

    /**
     * Only this link can answer the offer. It stays valid after the offer has closed, so that a
     * late visitor is told what happened instead of seeing an error.
     */
    public static function link(Offer $offer): string
    {
        return URL::signedRoute('offers.answer', $offer);
    }
}
