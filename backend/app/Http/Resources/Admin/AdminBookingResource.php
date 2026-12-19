<?php

namespace App\Http\Resources\Admin;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Booking\Refundable;
use App\Services\Booking\RefundProposal;
use App\Services\Deposit\Deposit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fiche d'une réservation pour l'hôte : voyageur, séjour, détail du prix, paiements,
 * conditions d'annulation et remboursement proposé si on l'annule aujourd'hui, et ce qui
 * reste à rembourser ; état de la caution.
 *
 * @mixin Booking
 */
class AdminBookingResource extends JsonResource
{
    /**
     * @param  list<array<string, mixed>>  $history
     */
    public function __construct(
        Booking $booking,
        private readonly ?RefundProposal $refund = null,
        private readonly array $history = [],
        private readonly ?Refundable $refundable = null,
        private readonly ?Deposit $deposit = null,
    ) {
        parent::__construct($booking);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new AdminBookingListResource($this->resource))->toArray($request),
            'guest_email' => $this->guest_email,
            'guest_phone' => $this->guest_phone,
            'guest_country' => $this->guest_country,
            'guest_message' => $this->guest_message,
            'locale' => $this->locale,
            'adults' => $this->adults,
            'children' => $this->children,
            'housekeeping_notes' => $this->housekeeping_notes,
            // Heure convenue (null = celle du logement, donnée à côté pour l'afficher par défaut).
            'check_out_time' => $this->check_out_time === null ? null : substr($this->check_out_time, 0, 5),
            'apartment_check_out_time' => substr((string) $this->apartment->check_out_time, 0, 5),
            'accommodation_amount' => $this->accommodation_amount,
            'cleaning_fee' => $this->cleaning_fee,
            'extras_amount' => $this->extras_amount,
            'tourist_tax' => $this->tourist_tax,
            'discount_amount' => $this->discount_amount,
            'price_lines' => $this->price_breakdown['lines'] ?? [],
            'cancellation_policy' => $this->cancellation_policy,
            'payments' => $this->payments->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'type' => $payment->type->value,
                'status' => $payment->status->value,
                'amount' => $payment->amount,
                // Débit de la caution : son motif, et ce qui peut encore en être rendu.
                'reason' => $payment->reason,
                'deposit_link' => $payment->isDepositLink(),
                'deposit_refundable' => Deposit::refundable($this->resource, $payment),
                'created_at' => $payment->created_at?->toIso8601String(),
            ])->values()->all(),
            // Réservation payée à valider : refusée automatiquement à cette échéance.
            'approval_deadline' => $this->status === BookingStatus::AwaitingApproval ? $this->expires_at?->toIso8601String() : null,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'anonymized_at' => $this->anonymized_at?->toIso8601String(),
            'refund_proposal' => $this->refund?->toArray(),
            'refundable' => $this->refundable?->toArray(),
            'deposit' => $this->deposit === null ? null : [
                ...$this->deposit->toArray(),
                'accepted_at' => $this->deposit_accepted_at?->toIso8601String(),
            ],
            // Dernier e-mail écrit au voyageur : rappelé avant un débit de la caution.
            'last_message_at' => $this->messages->max('created_at')?->toIso8601String(),
            'history' => $this->history,
        ];
    }
}
