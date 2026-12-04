<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

#[FailOnUnknownFields]
class UploadDailySiteReportFile extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $signature = $this->input('category') === 'signature';
        $types = $signature ? 'jpg,jpeg,png' : 'jpg,jpeg,png,pdf';

        return [
            'category' => ['required', 'in:site_photo,worksheet,finished_work_photo,signature'],
            'file' => ['bail', 'required', 'file', 'mimes:'.$types, 'extensions:'.$types, $signature ? 'max:5120' : 'max:10240',
                ...($signature ? ['image'] : [])],
        ];
    }
}
