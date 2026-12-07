<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Enums\BookingSource;
use App\Models\Booking;
use App\Rules\PersonName;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Coordonnées du voyageur, notes de ménage et heure de départ convenue (départ tardif ; vide =
 * heure du logement). Dates et voyageurs ne changent pas ici.
 */
class UpdateBookingRequest extends FormRequest
{
    /** Mêmes normalisations qu'à la création : champs vides → null, e-mail en minuscules, pays en majuscules. */
    protected function prepareForValidation(): void
    {
        foreach (['guest_name', 'guest_email', 'guest_phone', 'guest_country', 'housekeeping_notes', 'check_out_time'] as $field) {
            if ($this->has($field) && $this->input($field) !== null) {
                $value = trim((string) $this->input($field));
                $this->merge([$field => $value === '' ? null : $value]);
            }
        }
        if (is_string($this->input('guest_email'))) {
            $this->merge(['guest_email' => mb_strtolower($this->input('guest_email'))]);
        }
        if (is_string($this->input('guest_country'))) {
            $this->merge(['guest_country' => mb_strtoupper($this->input('guest_country'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'guest_name' => ['sometimes', 'string', 'max:120', PersonName::RULE],
            // Une réservation du site garde toujours son e-mail (confirmation, remboursement).
            'guest_email' => ['sometimes', $this->isDirect() ? 'required' : 'nullable', 'string', 'email', 'max:190'],
            'guest_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'guest_country' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
            'housekeeping_notes' => ['sometimes', 'nullable', 'string', 'max:500'],
            // Avant l'heure d'arrivée du logement : le ménage doit avoir le temps de passer.
            'check_out_time' => ['sometimes', 'nullable', 'date_format:H:i', 'before:'.$this->checkInTime()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['check_out_time.before' => __('booking.check_out_before_check_in', ['time' => $this->checkInTime()], 'fr')];
    }

    private function checkInTime(): string
    {
        $booking = $this->route('booking');

        return $booking instanceof Booking ? substr((string) $booking->apartment->check_in_time, 0, 5) : '23:59';
    }

    /**
     * @return array<string, string|null>
     */
    public function bookingData(): array
    {
        /** @var array<string, string|null> $data */
        $data = $this->safe()->only(['guest_name', 'guest_email', 'guest_phone', 'guest_country', 'housekeeping_notes', 'check_out_time']);
        // « 14:00 » saisi, « 14:00:00 » en base : même forme pour repérer ce qui change.
        if (is_string($data['check_out_time'] ?? null)) {
            $data['check_out_time'] .= ':00';
        }

        return $data;
    }

    private function isDirect(): bool
    {
        $booking = $this->route('booking');

        return $booking instanceof Booking && $booking->source === BookingSource::Direct;
    }
}
