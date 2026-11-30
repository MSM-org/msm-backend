<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

#[FailOnUnknownFields]
class FinishProject extends FormRequest
{
    /** @return array{finish_date: list<string>} */
    public function rules(): array
    {
        return ['finish_date' => ['required', 'date_format:Y-m-d']];
    }
}
