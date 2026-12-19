<?php

namespace App\Mail;

use App\Models\Booking;
use App\Support\Money;
use App\Support\StayDates;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/** Lien de paiement de la caution, quand la banque du voyageur a refusé le débit. */
class DepositLinkGuest extends TransactionalMail
{
    public function __construct(
        public readonly Booking $booking,
        public readonly int $amount,
        public readonly string $chargeReason,
        public readonly string $url,
        public readonly CarbonInterface $expiresAt,
        public readonly ?string $hostEmail = null,
    ) {
        $this->prepare($booking->locale);
    }

    protected function markdownView(): string
    {
        return 'mail.deposit-link-guest';
    }

    protected function subjectLine(): string
    {
        return __('deposit.link.subject', ['reference' => $this->booking->reference]);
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
            'requested' => Money::format($this->amount, $locale),
            'until' => StayDates::day($this->expiresAt, $locale).', '.$this->expiresAt->format('H:i'),
        ];
    }
}
