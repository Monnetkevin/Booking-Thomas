<?php

namespace App\Repositories\Contracts;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Services\Booking\BookingFilters;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface BookingRepositoryInterface
{
    public function referenceExists(string $reference): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Booking;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Booking $booking, array $attributes): Booking;

    /**
     * Met à jour une réservation seulement si elle est encore dans un des statuts $from en base
     * (mise à jour conditionnelle atomique). Renvoie false si une autre opération (paiement,
     * expiration, validation) est passée avant ; le modèle est rechargé dans tous les cas.
     *
     * @param  BookingStatus|list<BookingStatus>  $from
     * @param  array<string, mixed>  $attributes
     */
    public function transition(Booking $booking, BookingStatus|array $from, array $attributes): bool;

    public function findByReference(string $reference): ?Booking;

    /**
     * Réservations en attente dont le délai de paiement est dépassé.
     *
     * @return Collection<int, Booking>
     */
    public function overduePending(CarbonInterface $now): Collection;

    /**
     * Réservations à valider dont le délai de l'hôte est dépassé.
     *
     * @return Collection<int, Booking>
     */
    public function overdueApprovals(CarbonInterface $now): Collection;

    /**
     * Réservations à valider sans rappel, dont l'échéance tombe entre $now (exclu : passée,
     * elle sera refusée, pas rappelée) et $until.
     *
     * @return Collection<int, Booking>
     */
    public function approvalsToRemind(CarbonInterface $now, CarbonInterface $until): Collection;

    /**
     * Réservations du back-office, arrivées les plus proches d'abord, avec leur logement.
     *
     * @return LengthAwarePaginator<int, Booking>
     */
    public function paginateForAdmin(BookingFilters $filters, int $perPage): LengthAwarePaginator;

    /**
     * Même liste sans pagination (export), limitée.
     *
     * @return Collection<int, Booking>
     */
    public function allForAdmin(BookingFilters $filters, int $limit): Collection;

    /**
     * Nombre de réservations par onglet (toutes, à venir, en cours, terminées, annulées),
     * avec les autres filtres.
     *
     * @return array<string, int>
     */
    public function countByStage(BookingFilters $filters): array;

    /** Charge ce qu'affiche la fiche d'une réservation (logement, paiements). */
    public function loadDetails(Booking $booking): Booking;

    /**
     * Recherche rapide (référence, nom ou e-mail du voyageur), séjours les plus récents d'abord.
     *
     * @return Collection<int, Booking>
     */
    public function search(string $term, int $limit): Collection;

    /**
     * Fait passer une réservation de confirmée à annulée, seulement si elle l'est encore en
     * base (mise à jour conditionnelle) ; false si une autre opération est passée avant.
     */
    public function cancelIfConfirmed(Booking $booking): bool;

    /** Règlement reçu hors ligne (espèces, virement) : paiement réussi, sans Stripe. */
    public function recordOfflinePayment(Booking $booking, int $amount): void;

    /**
     * Remboursement réussi : sur la carte (paiement et remboursement Stripe donnés) ou versé hors
     * ligne (virement). Clé unique : un remboursement déjà enregistré sous cette clé est refusé.
     */
    public function recordRefund(Booking $booking, int $amount, ?string $paymentIntentId = null, ?string $stripeRefundId = null, ?string $key = null, PaymentType $type = PaymentType::Refund): void;

    /**
     * Débit réussi de la caution sans demande enregistrée, une seule ligne par paiement Stripe et par clé ; false s'il est déjà enregistré.
     */
    public function recordDepositCharge(Booking $booking, string $paymentIntentId, int $amount, string $key): bool;

    /** Trace d'un e-mail écrit au voyageur : objet et auteur, sans le texte. */
    public function recordMessage(Booking $booking, User $author, string $subject): void;

    /** Débit de la caution en attente : demande à la banque en cours, ou lien de paiement envoyé. */
    public function recordPendingDeposit(Booking $booking, int $amount, string $key, string $reason, ?string $checkoutSessionId = null): Payment;

    /** Efface un débit en attente qui n'a pas eu lieu. */
    public function discardPendingDeposit(string $key): void;

    /**
     * Réservations avec un débit à vérifier : carte restée sans réponse, ou lien fermé depuis un jour.
     *
     * @return Collection<int, Booking>
     */
    public function withUncertainDeposit(): Collection;

    /** Débit en attente réussi, ou lien expiré ; false s'il n'est pas (ou plus) en attente. */
    public function settleDeposit(string $key, PaymentStatus $status, ?string $paymentIntentId = null): bool;

    /** Réservation d'un paiement par carte (Stripe) : séjour ou débit de la caution. */
    public function findByPaymentIntent(string $paymentIntentId): ?Booking;

    /** Remboursement Stripe réussi marqué échoué ; false s'il n'y en a pas (événement déjà traité). */
    public function markRefundFailed(string $stripeRefundId): bool;

    /** Montant autorisé sur la carte (Stripe), une seule ligne par autorisation. */
    public function recordAuthorization(Booking $booking, string $paymentIntentId, int $amount): void;

    /** Autorisation de carte (Stripe) d'une réservation payée, à débiter ou annuler. */
    public function authorizationOf(Booking $booking): ?string;

    /**
     * Réservations dont la carte enregistrée chez Stripe ne sert plus : refusées, annulées,
     * anonymisées, ou parties avant $departedBefore ; sauf débit de la carte resté sans réponse. Une
     * réservation expirée n'a de carte que le temps de traiter un paiement en retard, qui la fait
     * accepter ou refuser.
     *
     * @return Collection<int, Booking>
     */
    public function withUnusedCard(CarbonInterface $departedBefore): Collection;

    /** Nouvel état d'un paiement Stripe (débité, autorisation annulée). */
    public function updatePaymentStatus(string $paymentIntentId, PaymentStatus $status): void;

    /**
     * Réservations qui peuvent rapporter (confirmées, terminées, ou annulées avec une somme
     * gardée) qui arrivent dans [from, to[, avec paid_amount et refunded_amount.
     *
     * @return Collection<int, Booking>
     */
    public function earningArrivingBetween(CarbonInterface $from, CarbonInterface $to): Collection;

    /**
     * Passe en « terminées » les réservations confirmées dont le départ est passé (avant ce jour).
     *
     * @return int nombre de réservations terminées
     */
    public function completeDepartedBefore(CarbonInterface $day): int;

    /**
     * Séjours terminés à inviter à laisser un avis : réservations du site (en ligne ou saisies à
     * la main) avec un e-mail, parties entre ces deux jours inclus, sans invitation envoyée.
     *
     * @return Collection<int, Booking>
     */
    public function awaitingReviewInvitation(CarbonInterface $from, CarbonInterface $to): Collection;

    /**
     * Réservations du même voyageur (même e-mail, sans tenir compte de la casse), avec
     * logement, options et avis ; la réservation seule si l'e-mail n'a pas été saisi.
     *
     * @return Collection<int, Booking>
     */
    public function sameGuest(Booking $booking): Collection;

    /**
     * Efface les coordonnées du voyageur de ces réservations (nom remplacé, e-mail, téléphone,
     * message, notes, motifs de débit de la caution et objets des messages effacés). Dates, logement, montants et pays restent.
     *
     * @param  list<int>  $bookingIds
     */
    public function anonymize(array $bookingIds, string $placeholderName): void;

    /**
     * Réservations à anonymiser : départ avant cette date, voyageur pas encore anonymisé.
     *
     * @return list<int>
     */
    public function idsToAnonymize(CarbonInterface $departedBefore): array;
}
