<?php

namespace Tests\Fakes;

use Stripe\HttpClient\ClientInterface;

/**
 * Client HTTP du SDK Stripe dans les tests : aucune requête réseau, réponses préparées par
 * le test (« GET /v1/payment_intents/pi_1 » → objet JSON), requêtes gardées.
 */
class FakeStripeHttpClient implements ClientInterface
{
    /** @var array<string, array<string, mixed>> */
    public array $responses = [];

    /** @var array<string, array{0: int, 1: array<string, mixed>}> erreurs préparées : code HTTP et objet error */
    public array $errors = [];

    /** @var list<string> */
    public array $requests = [];

    /** @var array<string, list<string>> en-têtes de la dernière requête, par requête (« Nom: valeur ») */
    public array $headers = [];

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $key = strtoupper($method).' '.parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = $key;
        $this->headers[$key] = array_values($headers);

        if (isset($this->errors[$key])) {
            return [json_encode(['error' => $this->errors[$key][1]]), $this->errors[$key][0], []];
        }
        if (! isset($this->responses[$key])) {
            return [json_encode(['error' => ['type' => 'invalid_request_error', 'message' => "Pas de réponse préparée : $key"]]), 404, []];
        }

        return [json_encode($this->responses[$key]), 200, []];
    }
}
