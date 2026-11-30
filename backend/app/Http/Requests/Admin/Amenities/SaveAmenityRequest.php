<?php

namespace App\Http\Requests\Admin\Amenities;

use Illuminate\Foundation\Http\FormRequest;

/** Équipement du catalogue : libellé français requis, anglais facultatif. */
class SaveAmenityRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['label_fr', 'label_en'] as $field) {
            if ($this->has($field)) {
                $value = trim((string) $this->input($field));
                $this->merge([$field => $value === '' ? null : $value]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'label_fr' => ['required', 'string', 'max:80'],
            'label_en' => ['nullable', 'string', 'max:80'],
        ];
    }

    /**
     * Libellé traduit ; sans anglais, le site retombe sur le français.
     *
     * @return array<string, string>
     */
    public function label(): array
    {
        return array_filter(['fr' => $this->validated('label_fr'), 'en' => $this->validated('label_en')]);
    }
}
