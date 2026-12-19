<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\CancelBookingRequest;
use App\Http\Requests\Public\StoreBookingRequest;
use App\Http\Resources\Public\BookingTrackingResource;
use App\Http\Resources\Public\PendingBookingResource;
use App\Models\Booking;
use App\Services\Booking\BookingCancellationService;
use App\Services\Booking\BookingConfirmationPdf;
use App\Services\Booking\BookingService;
use App\Services\Catalog\PublicCatalogService;
use App\Services\Payment\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * POST /api/bookings : réservation en attente de paiement (nuits bloquées seulement au
 * paiement), et page de paiement Stripe vers laquelle rediriger le voyageur.
 * GET /api/bookings/{référence} : suivi par le voyageur, depuis son lien signé.
 * GET /api/bookings/{référence}/pdf : confirmation PDF (lien signé).
 * POST /api/bookings/{référence}/cancel : annulation par le voyageur (lien signé).
 */
class BookingController extends Controller
{
    public function __construct(
        private readonly PublicCatalogService $catalog,
        private readonly BookingService $bookings,
        private readonly BookingConfirmationPdf $pdf,
        private readonly CheckoutService $checkout,
        private readonly BookingCancellationService $cancellation,
    ) {}

    public function store(StoreBookingRequest $request): JsonResponse
    {
        $apartment = $this->catalog->findPublished($request->string('apartment')->toString());

        $booking = $this->bookings->createPending(
            $apartment,
            $request->stay(),
            $request->guest(),
            app()->getLocale(),
            $request->input('captcha_token'),
            $request->ip(),
            $request->extras(),
            $request->filled('coupon') ? $request->string('coupon')->toString() : null,
            $request->acceptedDeposit(),
        );

        $checkout = $this->checkout->start($booking);

        return (new PendingBookingResource($booking, $checkout))->response()->setStatusCode(201);
    }

    /** Confirmation PDF, seulement pour une réservation confirmée (lien signé). */
    public function pdf(Booking $booking): Response
    {
        abort_unless($this->bookings->hasConfirmation($booking), 404);

        return response($this->pdf->render($booking), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->pdf->filename($booking).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Annulation par le voyageur, au remboursement qu'il a vu sur sa page de suivi. Signature
     * vérifiée par le middleware « signed:relative » de la route (pas de compte : pas de Policy).
     */
    public function cancel(CancelBookingRequest $request, Booking $booking): BookingTrackingResource
    {
        return $this->tracking($this->cancellation->cancelByGuest($booking, $request->expectedRefund()));
    }

    /** Signature vérifiée par le middleware « signed:relative » de la route. */
    public function show(Booking $booking): BookingTrackingResource
    {
        return $this->tracking($booking);
    }

    /** Suivi, avec ce que le voyageur peut encore annuler en ligne ou ce qui lui a été remboursé. */
    private function tracking(Booking $booking): BookingTrackingResource
    {
        $booking = $this->bookings->forTracking($booking);

        return new BookingTrackingResource($booking, $this->cancellation->guestRefund($booking), $this->cancellation->refunded($booking));
    }
}
