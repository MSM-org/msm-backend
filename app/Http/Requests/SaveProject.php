<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

#[FailOnUnknownFields]
class SaveProject extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $shortText = ['nullable', 'string', 'max:255'];

        return [
            'name' => $this->route('project') ? ['sometimes', 'required', 'string', 'max:255'] : ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:16000'],
            'client_name' => $shortText,
            'user_id' => $this->route('project') ? ['missing'] : ['sometimes', 'required', 'integer', 'min:1'],
            'main_contractor_name' => $shortText,
            'description' => ['nullable', 'string'],
            'scope_of_work' => ['nullable', 'string'],
            'status' => ['sometimes', 'required', 'in:ongoing,finished'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'finish_date' => ['nullable', 'date_format:Y-m-d'],
            ...array_fill_keys(array_keys($this->allFiles()), ['missing']),
        ];
    }
}
