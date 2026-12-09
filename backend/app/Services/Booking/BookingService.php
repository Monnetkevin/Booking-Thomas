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
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;
use App\Services\Security\HumanVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie d'une réservation directe.
 *
 * Création : défi anti-robot, devis recalculé par le serveur (jamais un montant venu du
 * navigateur), puis la réservation « pending », sans bloquer ses nuits : un voyageur qui
 * ferme la page de paiement ne retient rien. Son code promo compte dès la création, et
 * redevient disponible quand elle expire (40 minutes sans paiement, tâche planifiée) ou est refusée.
 *
 * Paiement : la carte est autorisée ; sous un verrou par logement, si les nuits (et le
 * battement de ménage) sont encore libres, elles sont bloquées et la réservation passe
 * « awaiting_approval » : l'hôte a 24 h pour la valider, la carte n'est débitée qu'à la
 * validation. Sinon (un autre voyageur a payé avant, arrivée passée) : refus sans débit.
 * Jamais de confirmation directe au paiement.
 *
 * Chaque passage d'un statut à l'autre ne touche qu'une réservation encore dans le statut
 * de départ en base (mise à jour conditionnelle) : si le webhook de paiement et la tâche
 * d'expiration tombent au même instant, une seule des deux l'emporte.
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
        private readonly PaymentGateway $payments,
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
     * Carte autorisée : si ses nuits sont encore libres, elles sont bloquées et la réservation
     * attend la validation de l'hôte (24 h au plus) ; « demande reçue » au voyageur, « réservation
     * à valider » à l'hôte. Vaut aussi pour un paiement arrivé après l'expiration (webhook en
     * retard ; le code promo libéré n'est pas recompté). Renvoie false sinon : nuits prises par
     * un autre paiement, logement supprimé ou dépublié, heure d'arrivée passée, ou réservation
     * plus en attente de paiement (événement reçu deux fois) ; à l'appelant de refuser le paiement.
     */
    public function awaitApproval(Booking $booking): bool
    {
        $approved = DB::transaction(function () use ($booking): bool {
            $this->availability->lockApartment($booking->apartment_id);
            // Statut relu sous le verrou : expirée entre-temps, elle est reprise si ses nuits sont libres.
            $from = $booking->refresh()->status;
            if (! in_array($from, [BookingStatus::Pending, BookingStatus::Expired], true)) {
                return false;
            }
            if (! $this->approvalDeadline($booking)->isFuture() || ! $this->stillBookable($booking) || ! $this->nightsFree($booking)) {
                return false;
            }
            if (! $this->bookings->transition($booking, $from, $this->awaitingApproval($this->approvalDeadline($booking)))) {
                return false;
            }
            $this->availability->blockForBooking($booking);

            return true;
        });

        if ($approved) {
            $this->availabilityService->flushApartment($booking->apartment_id);
            BookingAwaitingApproval::dispatch($booking);
        }

        return $approved;
    }

    /**
     * Paiement non retenu par awaitApproval (nuits prises par un autre paiement ou une
     * plateforme, logement plus en ligne, heure d'arrivée passée) : la réservation est refusée, comme par l'hôte, et
     * l'autorisation annulée, voyageur et hôte prévenus après la transaction (BookingDeclined).
     * Sans effet si elle n'est plus en attente de paiement ni expirée (déjà traitée).
     */
    public function refusePayment(Booking $booking): bool
    {
        return DB::transaction(function () use ($booking): bool {
            $from = $booking->refresh()->status;
            if (! in_array($from, [BookingStatus::Pending, BookingStatus::Expired], true)
                || ! $this->bookings->transition($booking, $from, ['status' => BookingStatus::Declined, 'expires_at' => null])) {
                return false;
            }
            $this->coupons->release($booking);
            $this->audit->record(AuditAction::BookingDeclined, $booking, null, ['reason' => DeclineReason::LatePayment->value]);
            BookingDeclined::dispatch($booking, DeclineReason::LatePayment);

            return true;
        });
    }

    /** Logement toujours en ligne : ni supprimé ni dépublié pendant le paiement. */
    private function stillBookable(Booking $booking): bool
    {
        $apartment = $booking->apartment()->first();

        return $apartment !== null && ! $apartment->trashed() && $apartment->status === ApartmentStatus::Published;
    }

    /** Nuits de la réservation (et battement de ménage) encore libres. */
    public function nightsFree(Booking $booking): bool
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
     * bloquées pour de bon, et le voyageur comme l'hôte reçoivent la confirmation avec le
     * PDF. Sans effet sur une réservation qui n'attend plus de validation en base (déjà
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
     * Ferme la page de paiement d'une réservation expirée, une fois l'expiration validée en base
     * (jamais pendant la transaction ni sous le verrou du logement). Stripe injoignable :
     * l'expiration reste acquise, la page se fermera d'elle-même (CheckoutService::SESSION_MINUTES).
     */
    private function closeCheckout(Booking $booking): void
    {
        if ($booking->stripe_checkout_session_id === null) {
            return;
        }
        try {
            $this->payments->expireCheckout($booking->stripe_checkout_session_id);
        } catch (PaymentUnavailableException $e) {
            report($e);
        }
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
            // Verrou du logement, comme toute libération de nuits (voir expire()).
            $this->availability->lockApartment($booking->apartment_id);
            if (! $this->bookings->transition($booking, BookingStatus::AwaitingApproval, ['status' => BookingStatus::Declined, 'expires_at' => null])) {
                return false;
            }
            $this->availability->releaseBooking($booking);
            $this->coupons->release($booking);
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
     * prestataire injoignable, nuits prises avant l'ouverture du paiement) : son code promo ne
     * compte plus et sa page de paiement est fermée. Elle ne bloque aucune nuit. Renvoie false
     * si elle n'était plus en attente (payée entre-temps).
     */
    public function expire(Booking $booking): bool
    {
        return DB::transaction(function () use ($booking): bool {
            // Verrou du logement, comme awaitApproval : un paiement reçu au même instant voit le
            // statut final (expirée, donc reprise si ses nuits sont libres), jamais un état mêlé.
            $this->availability->lockApartment($booking->apartment_id);
            if (! $this->bookings->transition($booking, BookingStatus::Pending, ['status' => BookingStatus::Expired])) {
                return false;
            }
            $this->coupons->release($booking);
            // Après la transaction la plus externe, qui peut encore être annulée.
            DB::afterCommit(fn () => $this->closeCheckout($booking));

            return true;
        });
    }
}
