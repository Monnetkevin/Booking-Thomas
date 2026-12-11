<?php

namespace App\Services\Booking;

use App\Enums\ApartmentStatus;
use App\Enums\AuditAction;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\DeclineReason;
use App\Events\BookingAwaitingApproval;
use App\Events\BookingConfirmed;
use App\Events\BookingDeclined;
use App\Exceptions\Booking\StayNotAllowedException;
use App\Exceptions\Coupon\CouponInvalidException;
use App\Exceptions\DatesUnavailableException;
use App\Exceptions\Extra\ExtraNotAvailableException;
use App\Models\Apartment;
use App\Models\Booking;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Repositories\Contracts\ExtraRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BlockConflictService;
use App\Services\Coupon\CouponRedeemer;
use App\Services\Extra\ExtraChoice;
use App\Services\Security\HumanVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie d'une réservation directe.
 *
 * Création : défi anti-robot, devis recalculé par le serveur (jamais un montant venu du
 * navigateur), puis la réservation « pending », sans bloquer ses nuits : un voyageur qui
 * ferme la page de paiement ne retient rien. Son code promo ne compte dans les limites qu'une
 * fois la réservation validée par l'hôte ; sans paiement, elle expire au bout de 40 minutes.
 *
 * Paiement : la carte est autorisée ; sous un verrou par logement, si les nuits (et le
 * battement de ménage) sont encore libres, elles sont bloquées et la réservation passe
 * « awaiting_approval » : l'hôte a 24 h pour la valider, la carte n'est débitée qu'à la
 * validation. Sinon (un autre voyageur a payé avant, arrivée passée) : refus sans débit.
 * Jamais de confirmation directe au paiement.
 *
 * Chaque passage d'un statut à l'autre ne touche qu'une réservation encore dans le statut
 * de départ en base (mise à jour conditionnelle) : un paiement reçu au même instant que
 * l'expiration reste accepté (il part d'« en attente » comme d'« expirée »).
 */
class BookingService
{
    /**
     * Délai avant l'expiration d'une demande non payée. Plus long que la page de paiement
     * Stripe (CheckoutService::SESSION_MINUTES) : jamais expirée tant que le voyageur peut payer.
     */
    public const HOLD_MINUTES = 40;

    /**
     * Délai de l'hôte pour valider une réservation payée (décision du client du 7 déc. 2026),
     * jamais au-delà de l'heure d'arrivée : voir approvalDeadline().
     */
    public const APPROVAL_HOURS = 24;

    /** Statuts d'où part un paiement : en attente, ou expirée (paiement arrivé en retard). */
    private const UNPAID = [BookingStatus::Pending, BookingStatus::Expired];

    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly AvailabilityRepositoryInterface $availability,
        private readonly AvailabilityService $availabilityService,
        private readonly BlockConflictService $conflicts,
        private readonly QuoteService $quotes,
        private readonly StayRules $rules,
        private readonly CancellationTerms $cancellation,
        private readonly BookingReferenceGenerator $references,
        private readonly HumanVerifier $humans,
        private readonly ExtraRepositoryInterface $extras,
        private readonly CouponRedeemer $coupons,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, email: string, phone?: string|null, country: string, message?: string|null}  $guest
     * @param  list<ExtraChoice>  $choices  options choisies, vérifiées et chiffrées par le serveur
     * @param  string|null  $coupon  code promo saisi (sinon, meilleure offre automatique)
     *
     * @throws ValidationException défi anti-robot échoué
     * @throws ExtraNotAvailableException option indisponible ou commandée trop tard
     * @throws CouponInvalidException code qui ne s'applique pas, ou limite atteinte
     * @throws StayNotAllowedException séjour hors règles (capacité, séjour minimum, dates…)
     * @throws DatesUnavailableException nuits déjà prises
     */
    public function createPending(Apartment $apartment, Stay $stay, array $guest, string $locale, ?string $captchaToken, ?string $ip, array $choices = [], ?string $coupon = null): Booking
    {
        if (! $this->humans->verify($captchaToken, $ip)) {
            throw ValidationException::withMessages(['captcha' => __('booking.captcha_failed')]);
        }

        $quote = $this->quotes->quote($apartment, $stay, $choices, $coupon, $guest['email']);

        if (! $this->rules->isFree($apartment, $stay)) {
            throw DatesUnavailableException::taken();
        }

        return DB::transaction(function () use ($apartment, $stay, $guest, $locale, $quote): Booking {
            $booking = $this->bookings->create([
                'reference' => $this->references->generate(),
                'apartment_id' => $apartment->id,
                'source' => BookingSource::Direct,
                'status' => BookingStatus::Pending,
                'guest_name' => $guest['name'],
                'guest_email' => $guest['email'],
                'guest_phone' => $guest['phone'] ?? null,
                'guest_country' => $guest['country'],
                'guest_message' => $guest['message'] ?? null,
                'locale' => $locale,
                'adults' => $stay->adults,
                'children' => $stay->children,
                'arrival' => $stay->arrival->toDateString(),
                'departure' => $stay->departure->toDateString(),
                'accommodation_amount' => $quote->accommodation,
                'cleaning_fee' => $quote->cleaningFee,
                'extras_amount' => $quote->extras,
                'discount_amount' => $quote->discount,
                'extras_discount_amount' => $quote->extrasDiscount,
                'tourist_tax' => $quote->touristTax,
                'total_amount' => $quote->total,
                'price_breakdown' => $quote->toArray(),
                'cancellation_policy' => $this->cancellation->snapshot($apartment->cancellation_policy),
                'expires_at' => now()->addMinutes(self::HOLD_MINUTES),
            ]);
            $this->extras->recordForBooking($booking, $quote->extraItems);
            $this->coupons->redeem($quote, $booking, $guest['email']);

            return $booking;
        });
    }

    /**
     * Carte autorisée, sous le verrou du logement (celui de toute prise de nuits) : si les nuits
     * (et le battement de ménage) sont encore libres, le logement en ligne et l'arrivée à venir,
     * elles sont bloquées et la réservation attend la validation de l'hôte (24 h au plus) ;
     * sinon (un autre voyageur a payé avant, plateforme, logement retiré, arrivée passée) elle
     * est refusée et l'autorisation annulée (BookingDeclined). Vaut aussi pour un paiement
     * arrivé après l'expiration. Sans effet sur une réservation déjà traitée (événement reçu
     * deux fois) : les deux passages partent d'« en attente » ou « expirée » seulement.
     */
    public function paymentAuthorized(Booking $booking): void
    {
        $awaiting = DB::transaction(function () use ($booking): bool {
            $this->availability->lockApartment($booking->apartment_id);
            $deadline = $this->approvalDeadline($booking);
            if ($deadline->isFuture() && $this->stillBookable($booking) && $this->nightsFree($booking)
                && $this->bookings->transition($booking, self::UNPAID, $this->awaitingApproval($deadline))) {
                $this->availability->blockForBooking($booking);
                BookingAwaitingApproval::dispatch($booking);

                return true;
            }
            if ($this->bookings->transition($booking, self::UNPAID, ['status' => BookingStatus::Declined, 'expires_at' => null])) {
                $this->audit->record(AuditAction::BookingDeclined, $booking, null, ['reason' => DeclineReason::LatePayment->value]);
                BookingDeclined::dispatch($booking, DeclineReason::LatePayment);
            }

            return false;
        });

        if ($awaiting) {
            $this->availabilityService->flushApartment($booking->apartment_id);
        }
    }

    /** Logement toujours en ligne : ni supprimé ni dépublié pendant le paiement. */
    private function stillBookable(Booking $booking): bool
    {
        $apartment = $booking->apartment;

        return $apartment !== null && ! $apartment->trashed() && $apartment->status === ApartmentStatus::Published;
    }

    /** Nuits de la réservation (et battement de ménage) encore libres. */
    private function nightsFree(Booking $booking): bool
    {
        $stay = Stay::fromStrings($booking->arrival->toDateString(), $booking->departure->toDateString(), $booking->adults, $booking->children);

        return $this->rules->isFree($booking->apartment, $stay);
    }

    /**
     * Passage « à valider » jusqu'à l'échéance. À moins de 12 h de l'échéance (arrivée proche),
     * la notification « à valider » tient lieu de rappel : pas de second e-mail une minute après.
     *
     * @return array<string, mixed>
     */
    private function awaitingApproval(CarbonImmutable $deadline): array
    {
        return [
            'status' => BookingStatus::AwaitingApproval,
            // Échéance de la validation par l'hôte, au-delà de laquelle la réservation est refusée.
            'expires_at' => $deadline,
            'approval_reminded_at' => $deadline->lte(now()->addHours(BookingApprovalService::REMINDER_HOURS)) ? now() : null,
        ];
    }

    /**
     * Échéance de la validation : 24 h, ramenées à l'heure d'arrivée si elle tombe avant. Un
     * voyageur n'arrive jamais sans réponse ; payé après l'heure d'arrivée, il est refusé sans frais.
     */
    private function approvalDeadline(Booking $booking): CarbonImmutable
    {
        $arrival = CarbonImmutable::parse($booking->arrival->toDateString(), (string) config('app.timezone'))
            ->setTimeFromTimeString((string) ($booking->apartment->check_in_time ?: '00:00'));

        return CarbonImmutable::now()->addHours(self::APPROVAL_HOURS)->min($arrival);
    }

    /**
     * Confirme une réservation validée par l'hôte, carte débitée : les nuits restent
     * bloquées pour de bon, et le voyageur reçoit la confirmation avec le PDF. Sans effet sur une réservation qui n'attend plus de validation en base (déjà
     * confirmée, ou refusée entre-temps), pour qu'un événement reçu deux fois n'envoie pas
     * deux e-mails.
     */
    public function confirm(Booking $booking): Booking
    {
        DB::transaction(function () use ($booking): void {
            $confirmed = $this->bookings->transition($booking, BookingStatus::AwaitingApproval, [
                'status' => BookingStatus::Confirmed,
                'confirmed_at' => now(),
                'expires_at' => null,
            ]);
            if ($confirmed) {
                BookingConfirmed::dispatch($booking);
            }
        });

        return $booking;
    }

    /**
     * Refuse une réservation à valider : nuits libérées, conflits qu'elles portaient levés,
     * refus et motif au journal (historique de la fiche). L'autorisation de la carte est annulée et le voyageur prévenu après la transaction
     * (BookingDeclined). Sans effet si elle n'attend plus de validation en base (validée ou
     * déjà refusée entre-temps).
     */
    public function decline(Booking $booking, DeclineReason $reason): bool
    {
        $declined = DB::transaction(function () use ($booking, $reason): bool {
            // Verrou du logement, comme toute prise ou libération de nuits.
            $this->availability->lockApartment($booking->apartment_id);
            if (! $this->bookings->transition($booking, BookingStatus::AwaitingApproval, ['status' => BookingStatus::Declined, 'expires_at' => null])) {
                return false;
            }
            $this->availability->releaseBooking($booking);
            $this->conflicts->release($booking->apartment_id, $booking->arrival, $booking->departure);
            $this->audit->record(AuditAction::BookingDeclined, $booking, null, ['reason' => $reason->value]);
            BookingDeclined::dispatch($booking, $reason);

            return true;
        });

        if ($declined) {
            $this->availabilityService->flushApartment($booking->apartment_id);
        }

        return $declined;
    }

    /**
     * Refuse les réservations restées sans réponse de l'hôte dans le délai : aucun débit.
     *
     * @return int nombre de réservations refusées
     */
    public function declineOverdueApprovals(): int
    {
        return $this->bookings->overdueApprovals(now())
            ->filter(fn (Booking $booking) => $this->decline($booking, DeclineReason::Timeout))
            ->count();
    }

    /** Une confirmation (e-mail, PDF) existe pour les réservations confirmées ou terminées. */
    public function hasConfirmation(Booking $booking): bool
    {
        return in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true);
    }

    /** Charge ce qu'affiche la page de suivi du voyageur (logement et photos). */
    public function forTracking(Booking $booking): Booking
    {
        return $booking->load('apartment.media');
    }

    /**
     * Expire les réservations en attente non payées à temps.
     *
     * @return int nombre de réservations expirées
     */
    public function expireOverdue(): int
    {
        return $this->bookings->overduePending(now())
            ->filter(fn (Booking $booking) => $this->expire($booking))
            ->count();
    }

    /**
     * Expire une réservation en attente de paiement (délai dépassé, page de paiement fermée,
     * prestataire injoignable) : elle ne bloque aucune nuit et son code promo ne compte pas.
     * Sa page de paiement, si elle existe, est déjà fermée ou se ferme d'elle-même. Renvoie false
     * si elle n'était plus en attente (payée entre-temps).
     */
    public function expire(Booking $booking): bool
    {
        return $this->bookings->transition($booking, BookingStatus::Pending, ['status' => BookingStatus::Expired]);
    }
}
