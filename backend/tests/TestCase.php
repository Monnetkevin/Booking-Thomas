<?php

namespace Tests;

use App\Services\Geocoding\Geocoder;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentWebhooks;
use App\Services\Payment\StripePaymentGateway;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Stripe\ApiRequestor;
use Stripe\StripeClient;
use Tests\Fakes\FakeGeocoder;
use Tests\Fakes\FakePaymentGateway;
use Tests\Fakes\FakeStripeHttpClient;

abstract class TestCase extends BaseTestCase
{
    protected FakeGeocoder $geocoder;

    protected FakePaymentGateway $payments;

    public FakeStripeHttpClient $stripeHttp;

    /** Secret de signature des webhooks Stripe des tests. */
    public const STRIPE_WEBHOOK_SECRET = 'whsec_tests';

    protected function setUp(): void
    {
        parent::setUp();

        // Comme la SPA française : sans cela, le client de test envoie « en-us ».
        $this->withHeader('Accept-Language', 'fr');

        // Aucun appel réseau pendant les tests ; le géocodage est simulé.
        Http::preventStrayRequests();
        $this->geocoder = new FakeGeocoder;
        $this->app->instance(Geocoder::class, $this->geocoder);
        // Ni Stripe ni aucun prestataire de paiement : pages de paiement simulées.
        $this->payments = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->payments);
        // Webhooks : vraie vérification et vraie lecture des événements Stripe, sans réseau.
        $this->stripeHttp = new FakeStripeHttpClient;
        ApiRequestor::setHttpClient($this->stripeHttp);
        $this->app->instance(PaymentWebhooks::class, new StripePaymentGateway(
            new StripeClient(['api_key' => 'sk_test_tests', 'max_network_retries' => 0]),
            self::STRIPE_WEBHOOK_SECRET,
        ));
    }
}
