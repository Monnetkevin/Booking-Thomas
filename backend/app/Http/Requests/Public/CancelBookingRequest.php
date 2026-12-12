<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Annulation par le voyageur (lien signé vérifié par la route) : le remboursement qu'il a vu,
 * en centimes, revérifié par le serveur avant d'annuler.
 */
class CancelBookingRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['refund' => ['required', 'integer', 'min:0']];
    }

    public function expectedRefund(): int
    {
        return $this->integer('refund');
    }
}
