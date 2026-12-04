<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['representative_name', 'representative_position', 'representative_phone', 'declaration_confirmed'])]
#[Hidden(['submitted_pdf_path', 'approved_pdf_path', 'amended_pdf_path', 'consultant', 'site_zone'])]
#[Appends(['pdf_url'])]
class DailySiteReport extends Model
{
    public const DECLARATION = 'I confirm that the information provided in this daily site report is accurate and complete.';

    protected $table = 'daily_technical_reports';

    protected $with = ['technician', 'project', 'approver'];

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id')->select(['id', 'name', 'user_name']);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->select(['id', 'name']);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed()->select(['id', 'name', 'location', 'main_contractor_name']);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [...parent::toArray(),
            'employee_id' => $this->technician_id,
            'employee_userName' => $this->technician?->user_name,
            'technician_name' => $this->technician?->name,
            'project_name' => $this->project?->name,
            'project_location' => $this->project?->location,
            'main_contractor_name' => $this->project?->main_contractor_name,
            'approver_name' => $this->approver?->name,
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['declaration_confirmed' => 'boolean', 'submitted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function files(): HasMany
    {
        return $this->hasMany(DailySiteReportFile::class, 'report_id')->orderBy('id');
    }

    protected function pdfUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->submitted_pdf_path
            ? route('site-reports.pdf', $this, false) : null);
    }
}
