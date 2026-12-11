<?php

namespace App\Services\Booking;

use App\Enums\AuditAction;
use App\Exceptions\Payment\RefundFailedException;
use App\Exceptions\Refund\RefundExceedsPaidException;
use App\Mail\RefundIssuedGuest;
use App\Models\Booking;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\HostNotifier;
use App\Services\Payment\CardRefunder;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\DB;

/**
 * Remboursement décidé par l'hôte, total ou partiel, pour n'importe quelle raison (geste,
 * souci pendant le séjour, trop-perçu), sans toucher à la réservation : rendu sur la carte si
 * elle a été débitée (au plus ce qui reste de son débit), sinon, ou au choix de l'hôte (carte
 * refusée par la banque), noté comme versé hors ligne (au plus l'encaissé net).
 */
class BookingRefundService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly AvailabilityRepositoryInterface $availability,
        private readonly RefundCalculator $calculator,
        private readonly CardRefunder $cardRefunder,
        private readonly AuditLogger $audit,
        private readonly HostNotifier $host,
        private readonly Mailer $mailer,
    ) {}

    /** Ce qui reste à rembourser, hors ligne et sur la carte (paiements chargés) ; null : rien. */
    public function refundable(Booking $booking): ?Refundable
    {
        $refundable = $this->calculator->refundable($booking);

        return $refundable->paid > 0 ? $refundable : null;
    }

    /**
     * Rembourse $amount centimes. Sous le verrou du logement (celui de l'annulation) : encaissé
     * relu, puis remboursement rendu sur la carte (CardRefunder) ou noté hors ligne.
     *
     * @param  bool  $offline  versé hors application (virement, espèces), même payée par carte
     * @param  string|null  $message  message au voyageur (e-mail) ; pas au journal, qui n'est pas
     *                                effacé à l'anonymisation
     * @param  string  $key  clé de la fenêtre de remboursement, enregistrée avec lui : un double
     *                       envoi ou un nouvel essai déjà abouti ne fait rien de plus (ni e-mail ni journal)
     *
     * @throws RefundExceedsPaidException plus que l'encaissé (ou que ce qui reste du débit de la carte)
     * @throws RefundFailedException carte non remboursée : rien n'est enregistré
     */
    public function refund(Booking $booking, int $amount, bool $offline, ?string $message, bool $notifyGuest, string $key): Booking
    {
        $idempotencyKey = "refund-{$key}";
        // Même fenêtre renvoyée (double envoi, réponse perdue) : déjà remboursé, rien de plus. Deux
        // envois au même instant : l'index unique de la clé refuse le second.
        if ($this->bookings->loadDetails($booking)->payments->contains('idempotency_key', $idempotencyKey)) {
            return $booking;
        }
        $byCard = DB::transaction(function () use ($booking, $amount, $offline, $idempotencyKey): bool {
            $this->availability->lockApartment($booking->apartment_id);
            $refundable = $this->calculator->refundable($this->bookings->loadDetails($booking));
            $card = $offline ? null : $refundable->cardPaymentIntentId;
            if ($amount > ($card !== null ? $refundable->card : $refundable->paid)) {
                throw new RefundExceedsPaidException;
            }
            $card !== null
                ? $this->cardRefunder->refund($booking, $card, $amount, $idempotencyKey)
                : $this->bookings->recordRefund($booking, $amount, key: $idempotencyKey);

            return $card !== null;
        });

        $this->audit->record(AuditAction::BookingRefunded, $booking, null, ['refunded' => $amount, 'by_card' => $byCard]);
        if ($notifyGuest && filled($booking->guest_email)) {
            $this->mailer->to([['email' => $booking->guest_email, 'name' => $booking->guest_name]])
                ->queue(new RefundIssuedGuest($booking, $amount, $byCard, $message, $this->host->recipients()[0] ?? null));
        }

        return $booking->refresh();
    }
}
