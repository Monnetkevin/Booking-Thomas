<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/stripe/webhook : événements Stripe. Ni Policy ni FormRequest : l'authenticité
 * est prouvée par la signature Stripe-Signature, vérifiée sur le corps brut de la requête.
 * Répond vite (l'événement est traité par un job) ; 400 si la signature est fausse.
 */
class StripeWebhookController extends Controller
{
    public function __construct(private readonly PaymentWebhookService $webhooks) {}

    public function __invoke(Request $request): JsonResponse
    {
        $this->webhooks->receive($request->getContent(), $request->header('Stripe-Signature'));

        return response()->json(['received' => true]);
    }
}
