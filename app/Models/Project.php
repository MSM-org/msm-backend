<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'location', 'client_name', 'main_contractor_name', 'description', 'scope_of_work', 'status', 'start_date', 'finish_date', 'created_by', 'updated_by'])]
#[Hidden(['website_content', 'slug', 'is_featured', 'sort_order', 'address', 'deleted_at'])]
class Project extends Model
{
    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'website_content' => 'array',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    /** @param Builder<Project> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function profileImage(): HasOne
    {
        return $this->hasOne(ProjectProfileImage::class);
    }

    public function detailImages(): HasMany
    {
        return $this->hasMany(ProjectDetailImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function progressImages(): HasMany
    {
        return $this->hasMany(ProjectProgressImage::class);
    }

    public function publicProgressImages(): HasMany
    {
        return $this->progressImages()->where('is_public', true);
    }

    public function systems(): HasMany
    {
        return $this->hasMany(ProjectSystem::class);
    }

    public function assignedStaff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_assignments')->using(ProjectAssignment::class)
            ->withPivot('id', 'status')->select(['users.id', 'users.name', 'users.role'])->orderBy('users.name')->orderBy('users.id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
