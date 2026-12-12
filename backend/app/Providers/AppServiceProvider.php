<?php

namespace App\Providers;

use App\Http\Support\RequestAuditActor;
use App\Policies\ApplicationErrorPolicy;
use App\Policies\SecurityLogEntryPolicy;
use App\Services\Audit\AuditActor;
use App\Services\Geocoding\FallbackGeocoder;
use App\Services\Geocoding\Geocoder;
use App\Services\Geocoding\GeoplateformeGeocoder;
use App\Services\Geocoding\NominatimGeocoder;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentWebhooks;
use App\Services\Payment\StripePaymentGateway;
use App\Services\Security\HumanVerifier;
use App\Services\Security\TurnstileVerifier;
use App\Support\ApplicationError;
use App\Support\SecurityLogEntry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\CurlClient;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // IGN en priorité (adresses françaises), OpenStreetMap si l'IGN est injoignable.
        $this->app->bind(Geocoder::class, fn ($app) => new FallbackGeocoder(
            new GeoplateformeGeocoder($app->make(Http::class), (string) config('services.geocoding.url')),
            new NominatimGeocoder(
                $app->make(Http::class),
                (string) config('services.geocoding.fallback_url'),
                (string) config('services.geocoding.user_agent'),
            ),
        ));
        // Auteur des actions journalisées : lu dans la requête HTTP, jamais par les services eux-mêmes.
        $this->app->bind(AuditActor::class, RequestAuditActor::class);
        $this->app->bind(HumanVerifier::class, fn ($app) => new TurnstileVerifier(
            $app->make(Http::class),
            config('services.turnstile.secret'),
            required: ! $app->environment('local', 'testing'),
        ));
        // Sans clé, chaque appel échoue proprement (paiement indisponible) au lieu de planter au démarrage.
        $this->app->singleton(StripePaymentGateway::class, function (): StripePaymentGateway {
            // Délais courts (le SDK attend jusqu'à 80 s) : Stripe muet, le voyageur est prévenu
            // bien avant que le proxy ne coupe la requête.
            $http = new CurlClient;
            $http->setConnectTimeout(5);
            $http->setTimeout(10);
            ApiRequestor::setHttpClient($http);

            return new StripePaymentGateway(new StripeClient([
                'api_key' => config('services.stripe.secret') ?: null,
                // Requête rejouée une fois en cas de coupure réseau ; la clé d'idempotence évite les doublons.
                'max_network_retries' => 1,
            ]), config('services.stripe.webhook_secret') ?: null);
        });
        $this->app->bind(PaymentGateway::class, StripePaymentGateway::class);
        $this->app->bind(PaymentWebhooks::class, StripePaymentGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Erreurs du serveur : pas un modèle, la Policy ne se découvre pas seule.
        Gate::policy(ApplicationError::class, ApplicationErrorPolicy::class);
        Gate::policy(SecurityLogEntry::class, SecurityLogEntryPolicy::class);

        // Lecture publique : 120 requêtes par minute et par adresse IP.
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(120)->by((string) $request->ip()));
        // Devis : 30 par minute et par IP (spec).
        RateLimiter::for('quotes', fn (Request $request) => Limit::perMinute(30)->by((string) $request->ip()));
        // Annulation par le voyageur : 6 essais par minute et par IP, compteur à part.
        RateLimiter::for('booking-cancel', fn (Request $request) => Limit::perMinute(6)->by((string) $request->ip()));
        // Contact : 3 messages par minute et par IP (spec).
        RateLimiter::for('contact', fn (Request $request) => Limit::perMinute(3)->by((string) $request->ip()));
        // Réservations : 5 par minute et par IP (spec).
        RateLimiter::for('bookings', fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()));
    }
}
