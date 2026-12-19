<?php

namespace App\Mail;

use App\Models\Booking;
use App\Support\Money;
use App\Support\StayDates;
use Illuminate\Mail\Mailables\Address;

/** Remboursement fait par l'hôte (geste, demande acceptée), prévenu au voyageur dans sa langue. */
class RefundIssuedGuest extends TransactionalMail
{
    public function __construct(
        public readonly Booking $booking,
        public readonly int $amount,
        public readonly bool $byCard,
        public readonly ?string $hostMessage = null,
        public readonly ?string $hostEmail = null,
    ) {
        $this->prepare($booking->locale);
    }

    protected function markdownView(): string
    {
        return 'mail.refund-issued-guest';
    }

    protected function subjectLine(): string
    {
        return __('mail.refund_issued.subject', ['reference' => $this->booking->reference]);
    }

    protected function replyToAddress(): ?Address
    {
        return $this->hostEmail ? new Address($this->hostEmail, (string) config('app.name')) : null;
    }

    protected function reason(): string
    {
        return __('mail.booking.reason', ['reference' => $this->booking->reference]);
    }

    protected function viewData(): array
    {
        $locale = (string) $this->locale;

        return [
            'guestName' => $this->booking->guest_name,
            'reference' => $this->booking->reference,
            'apartment' => $this->booking->apartment->getTranslation('name', $locale),
            'dates' => StayDates::range($this->booking->arrival, $this->booking->departure, $locale),
            'amount' => Money::format($this->amount, $locale),
            'byCard' => $this->byCard,
            'hostMessage' => $this->hostMessage !== null ? self::withLineBreaks($this->hostMessage) : null,
        ];
    }
}
