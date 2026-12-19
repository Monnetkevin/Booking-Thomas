<?php

namespace App\Services\Message;

use App\Exceptions\Message\AttachmentsTooHeavyException;
use App\Exceptions\Message\AttachmentUnreadableException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\Image\Enums\ImageDriver;
use Spatie\Image\Exceptions\CouldNotLoadImage;
use Spatie\Image\Image;

/**
 * Fichiers joints par l'hôte, sans rien écrire sur le site : les photos sont redressées, réduites
 * et refaites en JPEG (donc sans la position GPS ni les autres données du téléphone) ; les PDF
 * partent tels quels.
 */
class AttachmentPreparer
{
    /** Plus grand côté d'une photo, en pixels. */
    private const MAX_SIDE = 1600;

    /** Au-delà (50 mégapixels), la photo ne tient pas en mémoire. */
    private const MAX_PIXELS = 50_000_000;

    /** Total des pièces jointes : un e-mail plus lourd est refusé par beaucoup de messageries. */
    public const MAX_TOTAL_BYTES = 10 * 1024 * 1024;

    /**
     * @param  list<UploadedFile>  $files
     * @return list<MailAttachment>
     *
     * @throws AttachmentUnreadableException photo abîmée ou de plus de 50 mégapixels
     * @throws AttachmentsTooHeavyException plus de 10 Mo, photos réduites
     */
    public function prepare(array $files): array
    {
        $attachments = [];
        $total = 0;
        foreach ($files as $index => $file) {
            $attachment = $file->getMimeType() === 'application/pdf' ? $this->pdf($file, $index + 1) : $this->photo($file, $index + 1);
            $total += strlen($attachment->contents);
            if ($total > self::MAX_TOTAL_BYTES) {
                throw new AttachmentsTooHeavyException;
            }
            $attachments[] = $attachment;
        }

        return $attachments;
    }

    private function pdf(UploadedFile $file, int $rank): MailAttachment
    {
        $name = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 80, '');

        return new MailAttachment(($name !== '' ? $name : "document-$rank").'.pdf', 'application/pdf', $file->getContent());
    }

    private function photo(UploadedFile $file, int $rank): MailAttachment
    {
        [$width, $height] = getimagesize($file->getRealPath()) ?: [0, 0];
        if ($width * $height > self::MAX_PIXELS) {
            throw new AttachmentUnreadableException($file->getClientOriginalName());
        }
        try {
            $image = Image::useImageDriver(ImageDriver::Gd)->loadFile($file->getRealPath());
        } catch (CouldNotLoadImage) {
            throw new AttachmentUnreadableException($file->getClientOriginalName());
        }
        if (max($image->getWidth(), $image->getHeight()) > self::MAX_SIDE) {
            $image->getWidth() >= $image->getHeight() ? $image->width(self::MAX_SIDE) : $image->height(self::MAX_SIDE);
        }
        // Fond blanc : en JPEG, une zone transparente (capture, devis en PNG) deviendrait noire.
        $image->background('#ffffff');

        return new MailAttachment("photo-$rank.jpg", 'image/jpeg', (string) base64_decode($image->quality(80)->base64('jpeg', false), true));
    }
}
