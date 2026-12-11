<?php

namespace App\Http\Requests\Admin\Bookings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Remboursement par l'hôte, total ou partiel : montant en centimes (au plus l'encaissé,
 * revérifié par le service), sur la carte ou versé hors application, voyageur prévenu par e-mail
 * ou non, avec un message facultatif. La clé, créée à l'ouverture de la fenêtre, rend un double
 * envoi ou un nouvel essai sans effet de plus.
 */
class RefundBookingRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'message' => ['nullable', 'string', 'max:2000'],
            'notify_guest' => ['required', 'boolean'],
            'offline' => ['sometimes', 'boolean'],
            'key' => ['required', 'uuid'],
        ];
    }

    public function amount(): int
    {
        return $this->integer('amount');
    }

    public function key(): string
    {
        return (string) $this->input('key');
    }

    public function message(): ?string
    {
        $message = trim((string) $this->input('message'));

        return $message === '' ? null : $message;
    }

    public function notifyGuest(): bool
    {
        return $this->boolean('notify_guest');
    }

    /** Versé hors application (virement, espèces), même payée par carte. */
    public function offline(): bool
    {
        return $this->boolean('offline');
    }
}
