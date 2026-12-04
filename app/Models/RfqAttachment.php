<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Visible;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'path', 'size'])]
#[Visible(['id', 'name', 'size', 'download_url'])]
#[Appends(['download_url'])]
class RfqAttachment extends Model
{
    protected function downloadUrl(): Attribute
    {
        return Attribute::get(fn (): string => route('rfqs.attachments.download', [$this->rfq_id, $this->id], false));
    }
}
