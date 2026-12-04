<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['category', 'original_name', 'mime_type', 'size', 'path'])]
#[Hidden(['path'])]
#[Appends(['view_url'])]
class DailySiteReportFile extends Model
{
    protected function viewUrl(): Attribute
    {
        return Attribute::get(fn (): string => route('site-reports.files.view', [$this->report_id, $this->id], false));
    }
}
