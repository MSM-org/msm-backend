<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveStaffDocument extends FormRequest
{
    public function rules(): array
    {
        $required = $this->route('document') ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$required, 'string', 'max:255'],
            'type' => [...$required, 'string', 'max:255'],
            'issue_date' => [...$required, 'date_format:Y-m-d'],
            'expiry_date' => [...$required, 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', 'string', 'max:255'],
            'file' => [...$required, 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }
}
