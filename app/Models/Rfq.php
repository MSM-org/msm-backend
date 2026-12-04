<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['full_name', 'company_name', 'email', 'mobile_number', 'project_name', 'project_location',
    'service_key', 'service_label', 'expected_start_date', 'scope_description', 'message'])]
class Rfq extends Model
{
    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RfqAttachment::class)->orderBy('id');
    }
}
