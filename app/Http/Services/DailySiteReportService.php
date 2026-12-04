<?php

namespace App\Http\Services;

use App\Models\DailySiteReport;
use App\Models\DailySiteReportFile;
use App\Models\ProjectAssignment;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DailySiteReportService
{
    public function __construct(private DailySiteReportPdf $pdf) {}

    /** @param array<string, mixed> $fields */
    public function saveDraft(User $actor, array $fields): DailySiteReport
    {
        return DB::transaction(function () use ($actor, $fields): DailySiteReport {
            $assignment = ProjectAssignment::open()->where('user_id', $actor->id)
                ->where('project_id', $fields['project_id'])->whereHas('project')->lockForUpdate()->first();
            if (! $assignment) {
                throw ValidationException::withMessages(['project_id' => 'Start the report from one of your open project assignments.']);
            }
            $report = new DailySiteReport;
            $report->project_id = $assignment->project_id;
            unset($fields['project_id']);
            $report->technician_id = $actor->id;
            $report->status = 'draft';
            $report->fill($fields)->save();

            return $report->fresh('files');
        });
    }

    /** @param array<string, mixed> $fields */
    public function update(User $actor, DailySiteReport $report, array $fields): DailySiteReport
    {
        return $this->edit($actor, $report, function (DailySiteReport $locked) use ($actor, $fields): DailySiteReport {
            if (isset($fields['assignment_id']) || isset($fields['project_id'])) {
                abort_unless($actor->can('manage-site-reports'), 403);
                $query = ProjectAssignment::forReportSelection();
                if (isset($fields['assignment_id'])) {
                    $query->whereKey($fields['assignment_id']);
                    if (isset($fields['assignment_user_id'])) {
                        $query->where('user_id', $fields['assignment_user_id']);
                    }
                } else {
                    $query->where('user_id', $locked->technician_id);
                }
                if (isset($fields['project_id'])) {
                    $query->where('project_id', $fields['project_id']);
                }
                $assignment = $query->lockForUpdate()->first();
                if (! $assignment) {
                    $field = isset($fields['assignment_id']) ? 'assignment_id' : 'project_id';
                    throw ValidationException::withMessages([$field => 'Select an active project and technician assignment.']);
                }
                $locked->project_id = $assignment->project_id;
                $locked->technician_id = $assignment->user_id;
                $locked->load(['project', 'technician']);
                if ($locked->status !== 'draft') {
                    Validator::make([
                        'project_name' => $locked->project?->name, 'project_location' => $locked->project?->location,
                        'main_contractor_name' => $locked->project?->main_contractor_name,
                    ], array_fill_keys(['project_name', 'project_location', 'main_contractor_name'], ['required']))->validate();
                }
                unset($fields['assignment_id'], $fields['assignment_user_id'], $fields['project_id']);
            }
            $locked->fill($fields);
            if ($locked->status !== 'draft') {
                Validator::make($locked->getAttributes(), [
                    'representative_name' => ['required'], 'representative_position' => ['required'],
                ])->validate();
            }
            $locked->save();

            return $locked->load('files');
        });
    }

    private function edit(User $actor, DailySiteReport $report, Closure $change): mixed
    {
        $newPath = null;
        try {
            return DB::transaction(function () use ($actor, $report, $change, &$newPath): mixed {
                $locked = DailySiteReport::lockForUpdate()->findOrFail($report->id);
                abort_unless($actor->can('edit-site-report', $locked), 403);
                abort_if($locked->status !== 'draft' && ! $actor->can('manage-site-reports'), 409, 'Only a draft report can be edited by its technician.');
                $result = $change($locked);
                if ($locked->status !== 'draft') {
                    $prior = $locked->amended_pdf_path;
                    $bytes = $this->pdf->render($locked->load('files'), $actor);
                    $newPath = "site-reports/{$locked->id}/amended-".Str::uuid().'.pdf';
                    if (! Storage::disk('local')->put($newPath, $bytes)) {
                        throw new RuntimeException('Unable to save the revised report PDF.');
                    }
                    $locked->amended_pdf_path = $newPath;
                    $locked->save();
                    if ($prior) {
                        $this->deleteAfterCommit($prior);
                    }
                }

                return $result;
            });
        } catch (Throwable $error) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $error;
        }
    }

    public function upload(User $actor, DailySiteReport $report, string $category, UploadedFile $upload): DailySiteReportFile
    {
        $newPath = null;
        $oldPath = null;
        try {
            $file = $this->edit($actor, $report, function (DailySiteReport $locked) use ($actor, $category, $upload, &$newPath, &$oldPath): DailySiteReportFile {
                abort_if($category === 'signature' && ! $actor->can('write-site-report', $locked), 403);

                return $this->storeFile($locked, $category, $upload, $newPath, $oldPath);
            });
        } catch (Throwable $error) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $error;
        }
        if ($oldPath) {
            $this->deleteAfterCommit($oldPath);
        }

        return $file;
    }

    public function remove(User $actor, DailySiteReport $report, DailySiteReportFile $file): void
    {
        $path = $this->edit($actor, $report, function (DailySiteReport $locked) use ($actor, $file): string {
            $current = $locked->files()->findOrFail($file->id);
            abort_if($current->category === 'signature' && ! $actor->can('write-site-report', $locked), 403);
            $current->delete();

            return $current->path;
        });
        $this->deleteAfterCommit($path);
    }

    public function deleteDraft(User $actor, DailySiteReport $report): void
    {
        DB::transaction(function () use ($actor, $report): void {
            $draft = $this->lockDraft($report);
            abort_unless($actor->can('write-site-report', $draft), 403);
            $paths = $draft->files()->pluck('path');
            $draft->delete();
            foreach ($paths as $path) {
                $this->deleteAfterCommit($path);
            }
        });
    }

    private function storeFile(DailySiteReport $report, string $category, UploadedFile $upload, ?string &$newPath, ?string &$oldPath): DailySiteReportFile
    {
        $file = $category === 'signature' ? $report->files()->where('category', 'signature')->first() : null;
        $oldPath = $file?->path;
        $newPath = $upload->store("site-reports/{$report->id}/files", 'local');
        if (! $newPath) {
            throw new RuntimeException('Unable to save the report file.');
        }
        $file ??= $report->files()->make();
        $file->fill(['category' => $category, 'original_name' => Str::limit($upload->getClientOriginalName(), 250, ''),
            'mime_type' => $upload->getMimeType(), 'size' => $upload->getSize(), 'path' => $newPath])->save();

        return $file;
    }

    public function submit(User $actor, DailySiteReport $report, ?UploadedFile $signature = null): DailySiteReport
    {
        return $this->publish($report, $actor, false, $signature);
    }

    public function approve(DailySiteReport $report, User $approver): DailySiteReport
    {
        return $this->publish($report, $approver, true);
    }

    private function publish(DailySiteReport $report, User $actor, bool $approving, ?UploadedFile $drawing = null): DailySiteReport
    {
        $path = null;
        $newSignature = null;
        $oldSignature = null;
        try {
            $published = DB::transaction(function () use ($report, $actor, $approving, $drawing, &$path, &$newSignature, &$oldSignature): DailySiteReport {
                $report = DailySiteReport::lockForUpdate()->findOrFail($report->id)->load('files');
                if ($approving) {
                    abort_if($report->technician_id === $actor->id, 403);
                    abort_if($report->status === 'draft', 409, 'Submit the report before approval.');
                    if ($report->status === 'approved') {
                        return $report;
                    }
                    $report->status = 'approved';
                    $report->approved_by = $actor->id;
                    $report->load('approver');
                    $report->approved_at = now();
                } else {
                    abort_unless($actor->can('write-site-report', $report), 403);
                    if ($report->status !== 'draft') {
                        return $report;
                    }
                    if ($drawing) {
                        $this->storeFile($report, 'signature', $drawing, $newSignature, $oldSignature);
                        $report->declaration_confirmed = true;
                        $report->load('files');
                    }
                    $signature = $report->files->firstWhere('category', 'signature');
                    Validator::make([
                        'project_id' => $report->project?->id,
                        'project_name' => $report->project?->name,
                        'project_location' => $report->project?->location,
                        'main_contractor_name' => $report->project?->main_contractor_name,
                        ...$report->only(['representative_name',
                            'representative_position', 'declaration_confirmed']),
                        'signature' => $signature && Storage::disk('local')->exists($signature->path) ? true : null,
                    ], [
                        ...array_fill_keys(['project_id', 'project_name', 'project_location', 'main_contractor_name',
                            'representative_name', 'representative_position', 'signature'], ['required']),
                        'declaration_confirmed' => ['accepted'],
                    ])->validate();
                    $this->validateSignatureInk($signature);
                    $report->status = 'submitted';
                    $report->submitted_at = now();
                }
                $bytes = $this->pdf->render($report);
                $path = "site-reports/{$report->id}/{$report->status}-".Str::uuid().'.pdf';
                if (! Storage::disk('local')->put($path, $bytes)) {
                    throw new RuntimeException('Unable to save the report PDF.');
                }
                if ($approving) {
                    $report->approved_pdf_path = $path;
                    if ($report->amended_pdf_path) {
                        $this->deleteAfterCommit($report->amended_pdf_path);
                        $report->amended_pdf_path = null;
                    }
                } else {
                    $report->submitted_pdf_path = $path;
                }
                $report->save();

                return $report;
            });
        } catch (Throwable $error) {
            if ($newSignature) {
                Storage::disk('local')->delete($newSignature);
            }
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
        if ($oldSignature) {
            $this->deleteAfterCommit($oldSignature);
        }

        return $published;
    }

    private function validateSignatureInk(DailySiteReportFile $signature): void
    {
        $bytes = Storage::disk('local')->get($signature->path);
        $size = getimagesizefromstring($bytes);
        if (! $size || $size[0] * $size[1] > 16000000) {
            throw ValidationException::withMessages(['signature' => 'Use a signature image of up to 16 megapixels.']);
        }
        $image = imagecreatefromstring($bytes);
        if (! $image) {
            throw ValidationException::withMessages(['signature' => 'The signature image could not be read.']);
        }
        // Composite transparent ink onto the same white background used on the signing board.
        $scale = min(1, 640 / max($size[0], $size[1]));
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));
        $preview = imagecreatetruecolor($width, $height);
        imagefill($preview, 0, 0, 0xffffff);
        imagecopyresampled($preview, $image, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
        $background = imagecolorat($preview, 0, 0);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (imagecolorat($preview, $x, $y) !== $background) {
                    return;
                }
            }
        }
        throw ValidationException::withMessages(['signature' => 'Draw a signature before submitting the report.']);
    }

    private function lockDraft(DailySiteReport $report): DailySiteReport
    {
        $report = DailySiteReport::lockForUpdate()->findOrFail($report->id);
        abort_unless($report->status === 'draft', 409, 'Only a draft report can be edited.');

        return $report;
    }

    private function deleteAfterCommit(string $path): void
    {
        DB::afterCommit(function () use ($path): void {
            if (! Storage::disk('local')->delete($path)) {
                report(new RuntimeException('Unable to remove a replaced or deleted report file.'));
            }
        });
    }
}
