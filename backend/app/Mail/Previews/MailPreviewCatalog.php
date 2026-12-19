<?php

namespace App\Mail\Previews;

use App\Enums\BlockType;
use App\Enums\BookingStatus;
use App\Enums\IcalProvider;
use App\Mail\AccountPasswordLink;
use App\Mail\BookingConfirmedGuest;
use App\Mail\DepositChargedGuest;
use App\Mail\DepositLinkGuest;
use App\Mail\GuestMessage;
use App\Mail\IcalConflictAlert;
use App\Mail\IcalFeedFailingAlert;
use App\Mail\NewContactMessage;
use App\Mail\NotificationMail;
use App\Mail\ReviewInvitationGuest;
use App\Mail\TransactionalMail;
use App\Models\Apartment;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\IcalFeed;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Modèles d'e-mails affichés par l'aperçu local (/dev/mails), avec des données d'exemple
 * jamais enregistrées. Un nouvel e-mail s'ajoute ici pour être relu avant envoi.
 */
class MailPreviewCatalog
{
    /**
     * @return array<string, array{label: string, build: Closure(string): TransactionalMail}>
     */
    public function all(): array
    {
        return [
            'contact' => [
                'label' => 'Nouveau message (hôte)',
                'build' => fn (string $locale): TransactionalMail => new NewContactMessage($this->sampleContact()),
            ],
            'booking-guest' => [
                'label' => 'Réservation confirmée (voyageur)',
                'build' => fn (string $locale): TransactionalMail => new BookingConfirmedGuest($this->sampleBooking($locale), 'hote@example.com'),
            ],
            'guest-message' => [
                'label' => 'Message de l’hôte (voyageur)',
                'build' => fn (string $locale): TransactionalMail => new GuestMessage(
                    $this->sampleBooking($locale), 'Votre caution', "Bonjour Camille,\n\nLa vitre du salon est cassée, photos jointes.\nMontant du devis : 120 €.\n\nBien cordialement", [], 'hote@example.com',
                ),
            ],
            'deposit-charged' => [
                'label' => 'Caution débitée (voyageur)',
                'build' => fn (string $locale): TransactionalMail => new DepositChargedGuest(
                    $this->sampleBooking($locale), 12000, 'Vitre de la porte du salon cassée, facture du vitrier jointe.', 'hote@example.com',
                ),
            ],
            'deposit-link' => [
                'label' => 'Lien de paiement de la caution (voyageur)',
                'build' => fn (string $locale): TransactionalMail => new DepositLinkGuest(
                    $this->sampleBooking($locale), 12000, 'Vitre de la porte du salon cassée, facture du vitrier jointe.',
                    'https://checkout.stripe.com/c/pay/exemple', CarbonImmutable::now()->addHours(23), 'hote@example.com',
                ),
            ],
            'review-invitation' => [
                'label' => 'Invitation à laisser un avis (voyageur)',
                'build' => fn (string $locale): TransactionalMail => new ReviewInvitationGuest(
                    $this->sampleBooking($locale), 'jeton-exemple', CarbonImmutable::now()->addDays(30),
                ),
            ],
            'ical-failing' => [
                'label' => 'Calendrier Airbnb en erreur (hôte)',
                'build' => fn (string $locale): TransactionalMail => new IcalFeedFailingAlert($this->sampleFailingFeed()),
            ],
            'ical-conflict' => [
                'label' => 'Conflit de dates avec Airbnb (hôte)',
                'build' => fn (string $locale): TransactionalMail => new IcalConflictAlert(
                    $this->sampleAirbnbBlock(),
                    new EloquentCollection([$this->sampleBooking('fr')]),
                ),
            ],
            'notification' => [
                'label' => 'Notification urgente (ménage)',
                'build' => fn (string $locale): TransactionalMail => new NotificationMail(
                    'Nouveau séjour : Le Cocon',
                    'Arrivée ven. 20 nov. 2026, départ lun. 23 nov. 2026. 3 voyageur(s). Départ et arrivée le même jour : ménage entre les deux séjours.',
                    [],
                    '/admin/notifications',
                ),
            ],
            'daily-summary' => [
                'label' => 'Récapitulatif du lendemain (ménage)',
                'build' => fn (string $locale): TransactionalMail => new NotificationMail(
                    'Demain, ven. 20 nov. 2026 : 2 mouvement(s)',
                    'Départs et arrivées de demain, par logement.',
                    ['Le Cocon : départ avant 10 h', 'Le Cocon : arrivée à partir de 16 h, 3 voyageur(s)'],
                    '/admin/notifications',
                ),
            ],
            'account-invite' => [
                'label' => 'Invitation d’un compte ménage',
                'build' => fn (string $locale): TransactionalMail => new AccountPasswordLink(
                    new User(['name' => 'Alice', 'email' => 'alice@example.com']),
                    'jeton-exemple',
                    invitation: true,
                ),
            ],
        ];
    }

    /**
     * @return (Closure(string): TransactionalMail)|null
     */
    public function find(string $name): ?Closure
    {
        return $this->all()[$name]['build'] ?? null;
    }

    /** Réservation confirmée d'exemple (jamais enregistrée), aussi utilisée pour l'aperçu du PDF. */
    public function sampleBooking(string $locale): Booking
    {
        $apartment = new Apartment([
            'name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon'],
            'address' => '12 rue de la Paix', 'postal_code' => '72000', 'city' => 'Le Mans',
            'check_in_time' => '16:00:00', 'check_out_time' => '10:00:00', 'registration_number' => '72181000123AB',
        ]);
        $booking = new Booking([
            'reference' => 'BT-EXEMPLE1', 'status' => BookingStatus::Confirmed, 'locale' => $locale,
            'guest_name' => 'Camille Martin', 'guest_email' => 'camille@example.com', 'guest_phone' => '+33 6 12 34 56 78',
            'guest_country' => 'FR', 'guest_message' => 'Nous arriverons vers 18 h. Un lit bébé serait possible ?',
            'adults' => 2, 'children' => 1, 'arrival' => '2026-12-18', 'departure' => '2026-12-21',
            'total_amount' => 31600, 'deposit_amount' => 40000,
            'price_breakdown' => ['lines' => [
                ['type' => 'accommodation', 'label' => $locale === 'en' ? '3 nights × €90' : '3 nuits × 90 €', 'amount' => 27000],
                ['type' => 'cleaning', 'label' => $locale === 'en' ? 'Cleaning fee' : 'Frais de ménage', 'amount' => 4000],
                ['type' => 'tourist_tax', 'label' => $locale === 'en' ? 'Tourist tax' : 'Taxe de séjour', 'amount' => 600],
            ]],
            'cancellation_policy' => ['policy' => 'moderate', 'tiers' => [
                ['days_before' => 5, 'refund_percent' => 100], ['days_before' => 0, 'refund_percent' => 50],
            ]],
        ]);
        $booking->setRelation('apartment', $apartment);

        return $booking;
    }

    /** Séjour Airbnb d'exemple, sur les nuits de la réservation d'exemple. */
    public function sampleAirbnbBlock(): AvailabilityBlock
    {
        $booking = $this->sampleBooking('fr');
        $block = new AvailabilityBlock([
            'starts_on' => '2026-12-19', 'ends_on' => '2026-12-22', 'type' => BlockType::Ical,
            'external_url' => 'https://www.airbnb.com/hosting/reservations/details/HMEXEMPLE1',
        ]);
        $block->setRelation('apartment', $booking->apartment);
        $block->setRelation('icalFeed', new IcalFeed(['provider' => IcalProvider::Airbnb]));

        return $block;
    }

    /** Calendrier Airbnb d'exemple, en panne depuis trois lectures. */
    private function sampleFailingFeed(): IcalFeed
    {
        $feed = new IcalFeed([
            'provider' => IcalProvider::Airbnb, 'consecutive_failures' => 3,
            'last_error' => __('ical.errors.http', ['status' => 503], 'fr'),
            'last_succeeded_at' => now()->subHour(),
        ]);
        $feed->setRelation('apartment', $this->sampleBooking('fr')->apartment);

        return $feed;
    }

    private function sampleContact(): ContactMessage
    {
        $contact = new ContactMessage([
            'name' => 'Camille Martin',
            'email' => 'camille@example.com',
            'phone' => '06 12 34 56 78',
            'message' => "Bonjour, le logement est-il disponible pour les 24 Heures du Mans ?\nNous serions deux adultes.",
        ]);
        $contact->setRelation('apartment', new Apartment(['name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon']]));

        return $contact;
    }
}
