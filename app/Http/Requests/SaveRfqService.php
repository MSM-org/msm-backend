<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

#[FailOnUnknownFields]
class SaveRfqService extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $editing = $this->route('service') !== null;
        $required = $editing ? ['sometimes', 'required'] : ['required'];

        return [
            'key' => $editing ? ['missing'] : ['required', 'string', 'max:80', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'label' => [...$required, 'string', 'max:255'],
            'sort_order' => [...$required, 'integer', 'between:0,4294967295'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
