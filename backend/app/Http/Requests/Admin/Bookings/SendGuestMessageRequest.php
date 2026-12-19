<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Models\Apartment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

/** Message au voyageur : objet, texte et au plus 5 photos ou PDF (type réel du fichier, 20 Mo chacun). */
class SendGuestMessageRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Une seule ligne : c'est un en-tête de l'e-mail.
            'subject' => ['required', 'string', 'max:150', 'not_regex:/[\r\n]/'],
            'text' => ['required', 'string', 'max:5000'],
            'files' => ['sometimes', 'array', 'max:5'],
            'files.*' => [File::types([...Apartment::PHOTO_MIME_TYPES, 'application/pdf'])->max(20 * 1024)],
        ];
    }

    /** Le navigateur envoie deux caractères par retour à la ligne : le texte compterait plus long qu'à l'écran. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('text'))) {
            $this->merge(['text' => str_replace("\r\n", "\n", $this->input('text'))]);
        }
    }

    /**
     * Noms affichés à l'hôte dans les erreurs ; un fichier refusé est cité par son nom.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $names = ['subject' => 'objet', 'text' => 'message', 'files' => 'pièces jointes'];
        foreach ((array) $this->file('files', []) as $index => $file) {
            if ($file instanceof UploadedFile) {
                $names["files.$index"] = "« {$file->getClientOriginalName()} »";
            }
        }

        return $names;
    }

    public function subject(): string
    {
        return (string) $this->input('subject');
    }

    public function text(): string
    {
        return (string) $this->input('text');
    }

    /**
     * @return list<UploadedFile>
     */
    public function attachments(): array
    {
        /** @var list<UploadedFile> */
        return array_values($this->file('files', []));
    }
}
