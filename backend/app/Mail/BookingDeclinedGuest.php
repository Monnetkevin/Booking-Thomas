<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesBooking;
use App\Models\Booking;
use Illuminate\Mail\Mailables\Address;

/**
 * Demande de réservation qui n'aboutit pas (refus de l'hôte, sans réponse dans le délai,
 * nuits prises entre-temps), au voyageur dans sa langue : autorisation annulée, rien débité.
 */
class BookingDeclinedGuest extends TransactionalMail
{
    use DescribesBooking;

    public function __construct(public readonly Booking $booking, public readonly ?string $hostEmail = null)
    {
        $this->prepare($booking->locale);
    }

    /**
     * Pas de confirmation PDF : la réservation n'a pas abouti.
     *
     * @return list<never>
     */
    public function attachments(): array
    {
        return [];
    }

    protected function markdownView(): string
    {
        return 'mail.booking-declined-guest';
    }

    protected function subjectLine(): string
    {
        return __('mail.booking_declined.subject', ['apartment' => $this->summary((string) $this->locale)['apartment'], 'reference' => $this->booking->reference]);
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
        return ['summary' => $this->summary((string) $this->locale), 'guestName' => $this->booking->guest_name];
    }
}
