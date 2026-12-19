<?php

namespace App\Http\Requests\Admin\Bookings;

use Illuminate\Foundation\Http\FormRequest;

/** Remboursement d'un débit de la caution : débit concerné, montant en centimes et clé de la fenêtre. */
class RefundDepositRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1'],
            'key' => ['required', 'uuid'],
        ];
    }

    public function paymentId(): int
    {
        return $this->integer('payment_id');
    }

    public function amount(): int
    {
        return $this->integer('amount');
    }

    public function key(): string
    {
        return (string) $this->input('key');
    }
}
