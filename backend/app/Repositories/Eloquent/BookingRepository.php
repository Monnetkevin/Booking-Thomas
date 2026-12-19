<?php

namespace App\Repositories\Eloquent;

use App\Enums\BookingStage;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\BookingMessage;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Booking\BookingFilters;
use App\Services\Deposit\DepositLinkService;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class BookingRepository implements BookingRepositoryInterface
{
    public function referenceExists(string $reference): bool
    {
        return Booking::query()->where('reference', $reference)->exists();
    }

    public function create(array $attributes): Booking
    {
        return Booking::query()->create($attributes);
    }

    public function update(Booking $booking, array $attributes): Booking
    {
        $booking->update($attributes);

        return $booking;
    }

    public function transition(Booking $booking, BookingStatus|array $from, array $attributes): bool
    {
        $changed = Booking::query()
            ->whereKey($booking->getKey())
            ->whereIn('status', is_array($from) ? $from : [$from])
            ->update($attributes) === 1;

        $booking->refresh();

        return $changed;
    }

    public function findByReference(string $reference): ?Booking
    {
        return Booking::query()->where('reference', $reference)->first();
    }

    public function overduePending(CarbonInterface $now): Collection
    {
        return Booking::query()
            ->where('status', BookingStatus::Pending)
            ->where('expires_at', '<', $now)
            ->get();
    }

    public function overdueApprovals(CarbonInterface $now): Collection
    {
        return Booking::query()
            ->where('status', BookingStatus::AwaitingApproval)
            ->where('expires_at', '<', $now)
            ->get();
    }

    public function approvalsToRemind(CarbonInterface $now, CarbonInterface $until): Collection
    {
        return Booking::query()
            ->where('status', BookingStatus::AwaitingApproval)
            ->whereNull('approval_reminded_at')
            ->where('expires_at', '>', $now)
            ->where('expires_at', '<=', $until)
            ->get();
    }

    public function paginateForAdmin(BookingFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $this->adminQuery($filters)->paginate($perPage);
    }

    public function allForAdmin(BookingFilters $filters, int $limit): Collection
    {
        return $this->adminQuery($filters)->limit($limit)->get();
    }

    public function countByStage(BookingFilters $filters): array
    {
        $base = $filters->withoutStage();
        $counts = ['all' => $this->filtered($base)->count()];
        foreach (BookingStage::cases() as $stage) {
            $counts[$stage->value] = $this->filtered($base->withStage($stage))->count();
        }

        return $counts;
    }

    /**
     * Liste du back-office : filtres, sommes payées et remboursées, arrivées les plus proches d'abord.
     *
     * @return Builder<Booking>
     */
    private function adminQuery(BookingFilters $filters): Builder
    {
        return $this->withPaymentSums($this->filtered($filters)->with('apartment:id,name'))
            ->orderBy('arrival')
            ->orderBy('id');
    }

    /**
     * Ajoute paid_amount et refunded_amount : paiements et remboursements réussis.
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    private function withPaymentSums(Builder $query): Builder
    {
        $succeeded = fn (PaymentType $type) => fn (Builder $query) => $query->where('status', PaymentStatus::Succeeded)->where('type', $type);

        return $query
            ->withSum(['payments as paid_amount' => $succeeded(PaymentType::Payment)], 'amount')
            ->withSum(['payments as refunded_amount' => $succeeded(PaymentType::Refund)], 'amount');
    }

    /**
     * @return Builder<Booking>
     */
    private function filtered(BookingFilters $filters): Builder
    {
        $sold = [BookingStatus::Confirmed->value, BookingStatus::Completed->value];
        $today = $filters->today ?? now()->toDateString();

        return Booking::query()
            ->when($filters->status, fn (Builder $query, $status) => $query->where('status', $status->value))
            ->when($filters->apartmentId, fn (Builder $query, $id) => $query->where('apartment_id', $id))
            ->when($filters->source, fn (Builder $query, $source) => $query->where('source', $source->value))
            // Séjours qui touchent [from, to[ : arrivée avant la fin, départ après le début.
            ->when($filters->to, fn (Builder $query, $to) => $query->where('arrival', '<', $to))
            ->when($filters->from, fn (Builder $query, $from) => $query->where('departure', '>', $from))
            ->when($filters->search, fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $this->matching($q, $search)))
            ->when($filters->stage, fn (Builder $query, BookingStage $stage) => match ($stage) {
                BookingStage::ToApprove => $query->where('status', BookingStatus::AwaitingApproval),
                BookingStage::Upcoming => $query->where('status', BookingStatus::Confirmed)->where('arrival', '>', $today),
                BookingStage::Ongoing => $query->whereIn('status', $sold)->where('arrival', '<=', $today)->where('departure', '>', $today),
                BookingStage::Past => $query->whereIn('status', $sold)->where('departure', '<=', $today),
                BookingStage::Cancelled => $query->where('status', BookingStatus::Cancelled),
            });
    }

    public function search(string $term, int $limit): Collection
    {
        return Booking::query()
            ->with('apartment:id,name')
            ->where(fn (Builder $query) => $this->matching($query, $term))
            ->orderByDesc('arrival')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Référence, nom ou e-mail du voyageur, sans jokers SQL venus de la saisie.
     *
     * @param  Builder<Booking>  $query
     */
    private function matching(Builder $query, string $term): void
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $query->where('reference', 'ilike', $like)
            ->orWhere('guest_name', 'ilike', $like)
            ->orWhere('guest_email', 'ilike', $like);
    }

    public function loadDetails(Booking $booking): Booking
    {
        return $booking->load(['apartment', 'messages.user', 'payments' => fn ($query) => $query->orderBy('id')]);
    }

    public function cancelIfConfirmed(Booking $booking): bool
    {
        $attributes = ['status' => BookingStatus::Cancelled, 'cancelled_at' => now()];
        $updated = Booking::query()->whereKey($booking->id)->where('status', BookingStatus::Confirmed)->update($attributes);
        if ($updated === 1) {
            $booking->forceFill($attributes)->syncOriginal();

            return true;
        }
        $booking->refresh();

        return false;
    }

    public function recordOfflinePayment(Booking $booking, int $amount): void
    {
        $booking->payments()->create(['type' => PaymentType::Payment, 'amount' => $amount, 'status' => PaymentStatus::Succeeded]);
    }

    public function recordRefund(Booking $booking, int $amount, ?string $paymentIntentId = null, ?string $stripeRefundId = null, ?string $key = null, PaymentType $type = PaymentType::Refund): void
    {
        $booking->payments()->create([
            'type' => $type, 'amount' => $amount, 'status' => PaymentStatus::Succeeded,
            'stripe_payment_intent_id' => $paymentIntentId, 'stripe_refund_id' => $stripeRefundId, 'idempotency_key' => $key,
        ]);
    }

    public function recordDepositCharge(Booking $booking, string $paymentIntentId, int $amount, string $key): bool
    {
        // Index uniques (paiement Stripe, clé) : le webhook et l'envoi de l'hôte n'en font qu'un.
        return Payment::query()->insertOrIgnore([
            'booking_id' => $booking->id,
            'type' => PaymentType::Deposit->value,
            'amount' => $amount,
            'status' => PaymentStatus::Succeeded->value,
            'stripe_payment_intent_id' => $paymentIntentId,
            'idempotency_key' => $key,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    public function recordMessage(Booking $booking, User $author, string $subject): void
    {
        $booking->messages()->create(['user_id' => $author->id, 'subject' => $subject]);
    }

    public function recordPendingDeposit(Booking $booking, int $amount, string $key, string $reason, ?string $checkoutSessionId = null): Payment
    {
        return $booking->payments()->create([
            'type' => PaymentType::Deposit, 'amount' => $amount, 'status' => PaymentStatus::Pending, 'idempotency_key' => $key, 'reason' => $reason,
            'stripe_checkout_session_id' => $checkoutSessionId,
        ]);
    }

    public function discardPendingDeposit(string $key): void
    {
        $this->pendingDeposits()->where('idempotency_key', $key)->delete();
    }

    public function withUncertainDeposit(): Collection
    {
        return Booking::query()
            ->whereIn('id', $this->uncertainDeposits()->select('booking_id'))
            ->orWhereIn('id', $this->pendingDeposits()->where('created_at', '<=', now()->subDay())->select('booking_id'))
            ->get();
    }

    /** @return Builder<Payment> */
    private function pendingDeposits(): Builder
    {
        return Payment::query()->where('type', PaymentType::Deposit)->where('status', PaymentStatus::Pending);
    }

    /** @return Builder<Payment> débits de la carte sans réponse, hors liens (payés sans la carte enregistrée) */
    private function uncertainDeposits(): Builder
    {
        return $this->pendingDeposits()->whereNotLike('idempotency_key', DepositLinkService::KEY_PREFIX.'%');
    }

    public function settleDeposit(string $key, PaymentStatus $status, ?string $paymentIntentId = null): bool
    {
        return $this->pendingDeposits()
            ->where('idempotency_key', $key)
            ->update(['status' => $status, 'stripe_payment_intent_id' => $paymentIntentId]) > 0;
    }

    public function markRefundFailed(string $stripeRefundId): bool
    {
        return Payment::query()
            ->where('stripe_refund_id', $stripeRefundId)
            ->where('status', PaymentStatus::Succeeded)
            ->update(['status' => PaymentStatus::Failed]) > 0;
    }

    public function findByPaymentIntent(string $paymentIntentId): ?Booking
    {
        return Booking::query()
            ->whereHas('payments', fn ($query) => $query->where('stripe_payment_intent_id', $paymentIntentId)->whereIn('type', [PaymentType::Payment, PaymentType::Deposit]))
            ->first();
    }

    public function recordAuthorization(Booking $booking, string $paymentIntentId, int $amount): void
    {
        // Index unique (une ligne par autorisation) : un traitement en double n'en ajoute pas.
        Payment::query()->insertOrIgnore([
            'booking_id' => $booking->id,
            'type' => PaymentType::Payment->value,
            'amount' => $amount,
            'status' => PaymentStatus::Authorized->value,
            'stripe_payment_intent_id' => $paymentIntentId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function authorizationOf(Booking $booking): ?string
    {
        return $booking->payments()
            ->where('type', PaymentType::Payment)
            ->whereNotNull('stripe_payment_intent_id')
            ->latest('id')
            ->value('stripe_payment_intent_id');
    }

    public function withUnusedCard(CarbonInterface $departedBefore): Collection
    {
        return Booking::query()
            ->whereNotNull('stripe_customer_id')
            ->where(fn (Builder $query) => $query
                ->whereIn('status', [BookingStatus::Declined, BookingStatus::Cancelled])
                ->orWhereNotNull('anonymized_at')
                ->orWhere('departure', '<', $departedBefore->toDateString()))
            ->whereNotIn('id', $this->uncertainDeposits()->select('booking_id'))
            ->get();
    }

    public function updatePaymentStatus(string $paymentIntentId, PaymentStatus $status): void
    {
        // Seulement si le statut change : la date du changement (historique) reste celle du premier.
        Payment::query()
            ->where('stripe_payment_intent_id', $paymentIntentId)
            ->where('type', PaymentType::Payment)
            ->where('status', '!=', $status)
            ->update(['status' => $status]);
    }

    public function earningArrivingBetween(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $this->withPaymentSums(Booking::query())
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::Cancelled])
            ->where('arrival', '>=', $from->toDateString())
            ->where('arrival', '<', $to->toDateString())
            ->get();
    }

    public function completeDepartedBefore(CarbonInterface $day): int
    {
        return Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->where('departure', '<', $day->toDateString())
            ->update(['status' => BookingStatus::Completed]);
    }

    public function awaitingReviewInvitation(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return Booking::query()
            ->where('status', BookingStatus::Completed)
            ->whereNotNull('guest_email')
            ->whereBetween('departure', [$from->toDateString(), $to->toDateString()])
            ->whereDoesntHave('review')
            ->with('apartment')
            ->get();
    }

    public function sameGuest(Booking $booking): Collection
    {
        return Booking::query()
            ->with(['apartment', 'extras', 'review', 'payments', 'messages'])
            ->when(
                $booking->guest_email !== null,
                fn (Builder $query) => $query->whereRaw('lower(guest_email) = ?', [mb_strtolower((string) $booking->guest_email)]),
                fn (Builder $query) => $query->whereKey($booking->id),
            )
            ->orderBy('arrival')
            ->get();
    }

    public function anonymize(array $bookingIds, string $placeholderName): void
    {
        Booking::query()->whereKey($bookingIds)->update([
            'guest_name' => $placeholderName,
            'guest_email' => null,
            'guest_phone' => null,
            'guest_message' => null,
            'housekeeping_notes' => null,
            // Pas stripe_customer_id : la tâche quotidienne en a besoin pour retirer la carte de Stripe.
            'anonymized_at' => now(),
        ]);
        // Sans toucher à updated_at : date du mouvement dans l'historique.
        Payment::query()->whereIn('booking_id', $bookingIds)->whereNotNull('reason')->toBase()->update(['reason' => null]);
        BookingMessage::query()->whereIn('booking_id', $bookingIds)->update(['subject' => null]);
    }

    public function idsToAnonymize(CarbonInterface $departedBefore): array
    {
        /** @var list<int> */
        return Booking::query()
            ->whereNull('anonymized_at')
            ->where('departure', '<', $departedBefore->toDateString())
            ->pluck('id')
            ->all();
    }
}
