<?php

use App\Mail\GuestMessage;
use App\Models\Booking;
use App\Models\BookingMessage;
use App\Models\User;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Services\Message\AttachmentPreparer;
use App\Services\Privacy\GuestPrivacyService;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    app(SettingRepositoryInterface::class)->put('notifications.admin_emails', ['hote@example.com']);
    $this->admin = User::factory()->create(['name' => 'Thomas']);
    $this->booking = Booking::factory()->create(['guest_email' => 'camille@example.com', 'locale' => 'fr', 'arrival' => '2026-01-10', 'departure' => '2026-01-12', 'status' => 'completed']);
});

function messageGuest(Booking $booking, array $data = [])
{
    return test()->actingAs(test()->admin)->post("/api/admin/bookings/{$booking->reference}/messages", [
        'subject' => 'Votre caution', 'text' => "Bonjour,\nla vitre est cassée.", ...$data,
    ], ['Accept' => 'application/json']);
}

/** Photo JPEG de téléphone (3000 × 2000), avec ou sans bloc EXIF. */
function phonePhoto(string $exif = ''): UploadedFile
{
    $file = UploadedFile::fake()->image('IMG_1234.jpg', 3000, 2000);
    if ($exif !== '') {
        $jpeg = (string) file_get_contents($file->getRealPath());
        file_put_contents($file->getRealPath(), substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));
    }

    return $file;
}

it('envoie le message au voyageur avec ses pièces jointes, copie à l’hôte, sans file d’attente', function () {
    Mail::fake();
    $pdf = UploadedFile::fake()->createWithContent('Facture vitrier (été).pdf', "%PDF-1.4\n%%EOF");
    messageGuest($this->booking, ['files' => [phonePhoto(), $pdf]])->assertNoContent();

    Mail::assertNothingQueued();
    Mail::assertSent(GuestMessage::class, fn (GuestMessage $mail) => $mail->hasTo('camille@example.com') && $mail->hasBcc('hote@example.com')
        && $mail->hasReplyTo('hote@example.com')
        && array_map(fn ($file) => $file->as, $mail->attachments()) === ['photo-1.jpg', 'facture-vitrier-ete.pdf']);

    $this->getJson("/api/admin/bookings/{$this->booking->reference}")
        ->assertJsonPath('data.last_message_at', $this->booking->messages()->sole()->created_at->toIso8601String())
        ->assertJsonFragment(['event' => 'message_sent', 'by' => 'Thomas', 'detail' => 'Votre caution']);
});

it('réduit les photos et retire les données du téléphone', function () {
    [$photo] = app(AttachmentPreparer::class)->prepare([phonePhoto("Exif\0\0GPS-48.006110-0.199556")]);

    expect(getimagesizefromstring($photo->contents))->toMatchArray([0 => 1600, 'mime' => 'image/jpeg'])
        ->and($photo->contents)->not->toContain('GPS-48.006110');
});

it('pose une image transparente sur fond blanc', function () {
    $png = UploadedFile::fake()->image('devis.png', 20, 20);
    $image = imagecreatetruecolor(20, 20);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagepng($image, $png->getRealPath());

    [$photo] = app(AttachmentPreparer::class)->prepare([$png]);
    expect(imagecolorat(imagecreatefromstring($photo->contents), 10, 10))->toBe(0xFFFFFF);
});

it('compte un retour à la ligne pour un caractère, comme à l’écran', function () {
    Mail::fake();
    messageGuest($this->booking, ['text' => str_repeat('a', 4949)."\r\n".str_repeat("b\r\n", 24).'c'])->assertNoContent();
});

it('refuse un autre type de fichier, plus de cinq fichiers, une photo illisible ou un envoi trop lourd', function () {
    Mail::fake();
    messageGuest($this->booking, ['files' => [UploadedFile::fake()->create('virus.exe', 10)]])->assertStatus(422)
        ->assertJsonValidationErrors(['files.0' => 'Le format du fichier « virus.exe » n’est pas accepté.']);
    messageGuest($this->booking, ['files' => array_fill(0, 6, UploadedFile::fake()->image('a.jpg', 10, 10))])->assertStatus(422)->assertJsonValidationErrors('files');
    messageGuest($this->booking, ['files' => [UploadedFile::fake()->createWithContent('abimee.jpg', "\xFF\xD8\xFF\xE0".str_repeat('x', 50))]])
        ->assertStatus(422)->assertJsonPath('code', 'message_unreadable');
    messageGuest($this->booking, ['files' => [UploadedFile::fake()->createWithContent('lourd.pdf', "%PDF-1.4\n".str_repeat('x', AttachmentPreparer::MAX_TOTAL_BYTES))]])
        ->assertStatus(422)->assertJsonPath('code', 'message_too_heavy');

    Mail::assertNothingSent();
    expect(BookingMessage::query()->exists())->toBeFalse();
});

it('demande un objet d’une ligne et un texte, à l’administrateur seulement, pour un voyageur joignable', function () {
    Mail::fake();
    messageGuest($this->booking, ['subject' => "Objet\r\nBcc: autre@example.com", 'text' => ' '])->assertStatus(422)->assertJsonValidationErrors(['subject', 'text']);

    $this->booking->update(['guest_email' => null]);
    messageGuest($this->booking)->assertJsonPath('code', 'guest_email_missing');

    $this->admin = User::factory()->housekeeping()->create();
    messageGuest($this->booking)->assertForbidden();
    Mail::assertNothingSent();
});

it('ne note rien quand la messagerie ne répond pas', function () {
    $mailer = Mockery::mock(Mailer::class);
    $mailer->shouldReceive('to->sendNow')->andThrow(new TransportException('panne (test)'));
    $this->app->instance(Mailer::class, $mailer);

    messageGuest($this->booking)->assertStatus(502)->assertJsonPath('code', 'message_not_sent');
    expect(BookingMessage::query()->exists())->toBeFalse();
});

it('garde les retours à la ligne, dans la langue du voyageur', function () {
    $this->booking->update(['locale' => 'en']);
    $mail = new GuestMessage($this->booking, 'Your deposit', "Hello,\nthe <b>window</b> is broken.\n\nRegards");

    $mail->assertHasSubject("Your deposit ({$this->booking->reference})")
        ->assertSeeInHtml('simply reply to this email')
        ->assertDontSeeInHtml('<b>window</b>', false);
    expect($mail->render())->toMatch('/Hello,<br( \/)?>/')->and($mail->renderText())->not->toContain('<br');
});

it('remet les objets au voyageur avec ses données, et les efface à l’anonymisation', function () {
    Mail::fake();
    messageGuest($this->booking)->assertNoContent();

    expect(app(GuestPrivacyService::class)->export($this->booking)['bookings'][0]['messages_sent'][0]['subject'])->toBe('Votre caution');
    app(GuestPrivacyService::class)->anonymize($this->booking->refresh());
    expect($this->booking->messages()->sole()->subject)->toBeNull();
});
