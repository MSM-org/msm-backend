<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'discipline', 'system_type', 'manufacturer', 'capacity_tr', 'notes'])]
class ProjectSystem extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'capacity_tr' => 'decimal:2',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
