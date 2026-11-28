<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'slug', 'project_type', 'building_configuration', 'city', 'area', 'address', 'client_name', 'main_contractor_name', 'summary', 'description', 'scope_of_work', 'status', 'is_published', 'published_at', 'is_featured', 'sort_order', 'price', 'created_by', 'updated_by'])]
#[Hidden(['price'])]
class Project extends Model
{
    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
            'price' => 'decimal:2',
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

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
