<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Bookings\ChargeDepositRequest;
use App\Http\Requests\Admin\Bookings\RefundDepositRequest;
use App\Models\Booking;
use App\Services\Deposit\DepositChargeService;
use App\Services\Deposit\DepositLinkService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Caution d'une réservation : débit en cas de dégât, lien de paiement, remboursement d'un débit. La fiche est relue ensuite. */
class BookingDepositController extends Controller
{
    public function __construct(
        private readonly DepositChargeService $deposits,
        private readonly DepositLinkService $links,
    ) {}

    public function charge(ChargeDepositRequest $request, Booking $booking): Response
    {
        Gate::authorize('manageDeposit', $booking);
        $this->deposits->charge($booking, $request->amount(), $request->reason(), $request->key());

        return response()->noContent();
    }

    /** Lien de paiement envoyé au voyageur, quand sa banque a refusé le débit. */
    public function link(ChargeDepositRequest $request, Booking $booking): Response
    {
        Gate::authorize('manageDeposit', $booking);
        $this->links->send($booking, $request->amount(), $request->reason(), $request->key());

        return response()->noContent();
    }

    public function refund(RefundDepositRequest $request, Booking $booking): Response
    {
        Gate::authorize('manageDeposit', $booking);
        $this->deposits->refund($booking, $request->paymentId(), $request->amount(), $request->offline(), $request->key());

        return response()->noContent();
    }
}
