<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        abort_unless($this->isJson(), 415, 'Expected a JSON request.');
        abort_if(strlen($this->getContent()) > 8192, 413, 'Login request too large.');

        return ['body' => $this->json()->all()];
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'array:jwe'],
            'body.jwe' => [
                'bail',
                'required',
                'string',
                'regex:/\A[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+){4}\z/',
            ],
        ];
    }
}
