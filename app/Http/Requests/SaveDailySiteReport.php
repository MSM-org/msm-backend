<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

#[FailOnUnknownFields]
class SaveDailySiteReport extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'assignment_id' => $this->route('report') && $this->user()->can('manage-site-reports')
                ? ['sometimes', 'required', 'integer', 'min:1'] : ['missing'],
            'assignment_user_id' => $this->has('assignment_id') ? ['sometimes', 'required', 'integer', 'min:1'] : ['missing'],
            'project_id' => ! $this->route('report') ? ['required', 'integer', 'min:1']
                : ($this->user()->can('manage-site-reports') ? ['sometimes', 'required', 'integer', 'min:1'] : ['missing']),
            'representative_phone' => ['nullable', 'string', 'max:50'],
            'declaration_confirmed' => $this->user()->can('manage-site-reports') ? ['missing'] : ['boolean'],
            ...array_fill_keys(['representative_name', 'representative_position'], ['nullable', 'string', 'max:255']),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'project_id.required' => 'Start the report from one of your open project assignments.',
            'project_id.missing' => 'Only Admin and Management can change the report assignment.',
        ];
    }
}
