<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

#[FailOnUnknownFields]
class SubmitDailySiteReport extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        // Older clients submit a previously saved signature and declaration with an empty request.
        $signedSubmission = $this->all() !== [] || str_starts_with((string) $this->header('Content-Type'), 'multipart/form-data');
        $presence = $signedSubmission ? 'required' : 'sometimes';

        return [
            'signature' => ['bail', $presence, 'file', 'max:5120', 'image', 'mimes:png', 'extensions:png'],
            'declaration_confirmed' => [$presence, 'accepted'],
        ];
    }
}
