<?php

namespace App\Mail;

use App\Models\Booking;
use App\Services\Message\MailAttachment;
use App\Support\StayDates;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;

/** Message libre de l'hôte au voyageur, à propos de sa réservation ; il répond directement à l'hôte. */
class GuestMessage extends TransactionalMail
{
    /**
     * @param  list<MailAttachment>  $files
     */
    public function __construct(
        public readonly Booking $booking,
        public readonly string $messageSubject,
        public readonly string $text,
        private readonly array $files = [],
        private readonly ?string $hostEmail = null,
    ) {
        $this->prepare($booking->locale);
    }

    protected function markdownView(): string
    {
        return 'mail.guest-message';
    }

    protected function subjectLine(): string
    {
        return "{$this->messageSubject} ({$this->booking->reference})";
    }

    protected function replyToAddress(): ?Address
    {
        return $this->hostEmail ? new Address($this->hostEmail, (string) config('app.name')) : null;
    }

    protected function reason(): string
    {
        return __('mail.booking.reason', ['reference' => $this->booking->reference]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return array_map(fn (MailAttachment $file) => Attachment::fromData(fn () => $file->contents, $file->name)->withMime($file->mime), $this->files);
    }

    protected function viewData(): array
    {
        $locale = (string) $this->locale;

        return [
            'text' => self::withLineBreaks($this->text),
            'apartment' => $this->booking->apartment->getTranslation('name', $locale),
            'dates' => StayDates::range($this->booking->arrival, $this->booking->departure, $locale),
        ];
    }
}
