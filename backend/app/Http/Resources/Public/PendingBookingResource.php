<?php

namespace App\Http\Resources\Public;

use App\Models\Booking;
use App\Services\Booking\BookingLinks;
use App\Services\Payment\CheckoutService;
use App\Services\Payment\CheckoutSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Réservation tout juste créée, et page de paiement vers laquelle rediriger le voyageur.
 *
 * @mixin Booking
 */
class PendingBookingResource extends JsonResource
{
    public function __construct(Booking $booking, private readonly CheckoutSession $checkout)
    {
        parent::__construct($booking);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'total' => $this->total_amount,
            'currency' => 'EUR',
            // Page de paiement Stripe (hébergée), ouverte jusqu'à checkout_expires_at, peu avant expires_at.
            'checkout_url' => $this->checkout->url,
            'checkout_expires_at' => app(CheckoutService::class)->closesAt($this->resource)?->toIso8601String(),
            // Page de suivi du voyageur (lien signé, aussi envoyé par e-mail).
            'tracking_url' => app(BookingLinks::class)->trackingUrl($this->resource),
        ];
    }
}
