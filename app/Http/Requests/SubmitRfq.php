<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitRfq extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $requiredText = ['required', 'string', 'max:255'];
        $optionalText = ['nullable', 'string', 'max:16000'];

        return [
            'fullName' => $requiredText,
            'companyName' => $requiredText,
            'email' => ['required', 'string', 'email', 'max:255'],
            'mobileNumber' => ['required', 'string', 'max:50'],
            'projectName' => $requiredText,
            'projectLocation' => $requiredText,
            'requiredService' => ['required', 'string', 'max:80'],
            'expectedStartDate' => ['nullable', 'date_format:Y-m-d'],
            'scopeDescription' => $optionalText,
            'message' => $optionalText,
            'attachments' => ['sometimes', 'array', 'list', 'max:3'],
            'attachments.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }
}
