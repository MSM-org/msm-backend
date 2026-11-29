<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'type', 'issue_date', 'expiry_date', 'status', 'path', 'added_by', 'updated_by'])]
#[Hidden(['path'])]
#[Appends(['view_url'])]
class UserDocument extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function viewUrl(): Attribute
    {
        return Attribute::get(fn (): string => route('staff.documents.view', [$this->user_id, $this->id], false));
    }
}
