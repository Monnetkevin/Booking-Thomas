<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Bookings\ChargeDepositRequest;
use App\Http\Requests\Admin\Bookings\RefundDepositRequest;
use App\Models\Booking;
use App\Services\Deposit\DepositChargeService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Caution d'une réservation : débit en cas de dégât, remboursement d'un débit. La fiche est relue ensuite. */
class BookingDepositController extends Controller
{
    public function __construct(private readonly DepositChargeService $deposits) {}

    public function charge(ChargeDepositRequest $request, Booking $booking): Response
    {
        Gate::authorize('manageDeposit', $booking);
        $this->deposits->charge($booking, $request->amount(), $request->reason(), $request->key());

        return response()->noContent();
    }

    public function refund(RefundDepositRequest $request, Booking $booking): Response
    {
        Gate::authorize('manageDeposit', $booking);
        $this->deposits->refund($booking, $request->paymentId(), $request->amount(), $request->key());

        return response()->noContent();
    }
}
