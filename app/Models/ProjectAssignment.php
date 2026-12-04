<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class ProjectAssignment extends Pivot
{
    /**
     * Explicit table name: Pivot models do not auto-pluralize table names.
     */
    protected $table = 'project_assignments';

    /**
     * Required because the table uses an auto-incrementing id column.
     */
    public $incrementing = true;

    protected $hidden = ['active_slot'];

    protected $fillable = [
        'project_id',
        'user_id',
        'assigned_at',
        'started_at',
        'finished_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'date:Y-m-d',
            'started_at' => 'date:Y-m-d',
            'finished_at' => 'date:Y-m-d',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->where('status', 'closed');
    }

    public function scopeForReportSelection(Builder $query): Builder
    {
        return $query->open()->whereHas('project')->whereHas('user', fn (Builder $users): Builder =>
            $users->where('role', 'technician')->where('status', 'active'));
    }
}
