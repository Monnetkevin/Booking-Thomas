<?php

namespace App\Http\Requests\Admin\Bookings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Débit de la caution, ou lien de paiement : montant en centimes (au plus ce qui en reste, revérifié par le service)
 * et motif, envoyé au voyageur. La clé, créée à l'ouverture de la fenêtre, empêche un double débit.
 */
class ChargeDepositRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Stripe refuse moins de 50 centimes.
            'amount' => ['required', 'integer', 'min:50'],
            'reason' => ['required', 'string', 'max:1000'],
            'key' => ['required', 'uuid'],
        ];
    }

    public function amount(): int
    {
        return $this->integer('amount');
    }

    public function reason(): string
    {
        return trim((string) $this->input('reason'));
    }

    public function key(): string
    {
        return (string) $this->input('key');
    }
}
