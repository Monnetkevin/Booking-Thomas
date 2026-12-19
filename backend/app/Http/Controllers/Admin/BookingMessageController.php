<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Bookings\SendGuestMessageRequest;
use App\Models\Booking;
use App\Models\User;
use App\Services\Message\GuestMessageService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Message de l'hôte au voyageur d'une réservation, avec pièces jointes. */
class BookingMessageController extends Controller
{
    public function __construct(private readonly GuestMessageService $messages) {}

    public function store(SendGuestMessageRequest $request, Booking $booking): Response
    {
        Gate::authorize('messageGuest', $booking);
        /** @var User $author */
        $author = $request->user();
        $this->messages->send($booking, $author, $request->subject(), $request->text(), $request->attachments());

        return response()->noContent();
    }
}
