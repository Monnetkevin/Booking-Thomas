<?php

namespace App\Services\Message;

use App\Exceptions\Booking\GuestEmailMissingException;
use App\Exceptions\Message\AttachmentsTooHeavyException;
use App\Exceptions\Message\AttachmentUnreadableException;
use App\Exceptions\Message\MessageNotSentException;
use App\Mail\GuestMessage;
use App\Models\Booking;
use App\Models\User;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Notifications\HostNotifier;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Message libre de l'hôte au voyageur d'une réservation, avec photos ou PDF. Envoyé tout de suite,
 * sans file d'attente : les fichiers ne sont jamais écrits sur le site, et un échec est dit à
 * l'hôte. Sa copie (copie cachée, mêmes pièces jointes) est sa preuve.
 */
class GuestMessageService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly AttachmentPreparer $attachments,
        private readonly HostNotifier $host,
        private readonly Mailer $mailer,
    ) {}

    /**
     * @param  list<UploadedFile>  $files
     *
     * @throws GuestEmailMissingException
     * @throws AttachmentUnreadableException|AttachmentsTooHeavyException
     * @throws MessageNotSentException envoi non confirmé par la messagerie : rien n'est noté
     */
    public function send(Booking $booking, User $author, string $subject, string $text, array $files): void
    {
        if (blank($booking->guest_email)) {
            throw new GuestEmailMissingException;
        }
        $attachments = $this->attachments->prepare($files);
        $hostEmails = $this->host->recipients();
        $mail = (new GuestMessage($booking, $subject, $text, $attachments, $hostEmails[0] ?? null))
            // Sans adresse réglée pour l'hôte, la preuve va à l'auteur.
            ->bcc($hostEmails ?: [$author->email]);

        try {
            // L'envoi en dernier : raté, il annule aussi la trace.
            DB::transaction(function () use ($booking, $author, $subject, $mail): void {
                $this->bookings->recordMessage($booking, $author, $subject);
                $this->mailer->to([['email' => $booking->guest_email, 'name' => $booking->guest_name]])->sendNow($mail);
            });
        } catch (TransportExceptionInterface $e) {
            report($e);

            throw new MessageNotSentException;
        }
    }
}
