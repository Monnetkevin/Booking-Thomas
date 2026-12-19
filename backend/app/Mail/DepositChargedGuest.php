<?php

namespace App\Mail;

use App\Models\Booking;
use App\Support\Money;
use App\Support\StayDates;
use Illuminate\Mail\Mailables\Address;

/** Débit de la caution, annoncé au voyageur dans sa langue avec son montant et son motif. */
class DepositChargedGuest extends TransactionalMail
{
    public function __construct(
        public readonly Booking $booking,
        public readonly int $amount,
        public readonly ?string $chargeReason = null,
        public readonly ?string $hostEmail = null,
    ) {
        $this->prepare($booking->locale);
    }

    protected function markdownView(): string
    {
        return 'mail.deposit-charged-guest';
    }

    protected function subjectLine(): string
    {
        return __('deposit.mail.subject', ['reference' => $this->booking->reference]);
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
            // Pas « amount » : la propriété publique, en centimes, prendrait sa place dans la vue.
            'charged' => Money::format($this->amount, $locale),
            'deposit' => Money::format($this->booking->deposit_amount, $locale),
            'chargeReason' => $this->chargeReason,
        ];
    }
}
