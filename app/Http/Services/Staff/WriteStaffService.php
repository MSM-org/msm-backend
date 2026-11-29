<?php

namespace App\Http\Services\Staff;

use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class WriteStaffService
{
    /** @param array{name: string, user_name: string, email: string, role: string, password: string, phone?: ?string, status?: string} $data */
    public function createStaff(User $actor, array $data): User
    {
        abort_unless($actor->canManageStaffRole($data['role']), 403);

        return User::create([...$data, 'added_by' => $actor->id])->refresh();
    }

    /** @param array{name?: string, user_name?: string, email?: string, role?: string, password?: string, phone?: ?string, status?: string} $data */
    public function updateStaff(User $actor, User $staff, array $data): User
    {
        return DB::transaction(function () use ($actor, $staff, $data): User {
            $staff = $this->lockStaff($actor, $staff);
            abort_unless($actor->canManageStaffRole($data['role'] ?? $staff->role), 403);
            $staff->fill($data);
            if ($staff->isDirty()) {
                $staff->save();
                $staff->updatedByUsers()->attach($actor->id);
            }

            return $staff;
        });
    }

    public function deleteStaff(User $actor, User $staff): void
    {
        $paths = DB::transaction(function () use ($actor, $staff): array {
            $staff = $this->lockStaff($actor, $staff);
            $paths = $staff->documents()->pluck('path')->all();
            $staff->delete();

            return $paths;
        });
        $this->deleteAfterCommit($paths);
    }

    /** @param array{name?: string, type?: string, issue_date?: string, expiry_date?: string, status?: string} $data */
    public function saveStaffDocument(User $actor, User $staff, array $data, ?UploadedFile $file, ?UserDocument $existing = null): UserDocument
    {
        $newPath = null;
        $oldPath = null;

        try {
            $document = DB::transaction(function () use ($actor, $staff, $data, $file, $existing, &$newPath, &$oldPath): UserDocument {
                $staff = $this->lockStaff($actor, $staff);
                $document = $existing
                    ? $staff->documents()->findOrFail($existing->id)
                    : $staff->documents()->make(['added_by' => $actor->id]);
                $document->fill($data);
                if ($document->expiry_date < $document->issue_date) {
                    throw ValidationException::withMessages(['expiry_date' => 'The expiry date must be on or after the issue date.']);
                }
                if ($file) {
                    $oldPath = $document->path;
                    $newPath = $file->store("staff/{$staff->id}/documents", 'local');
                    if ($newPath === false) {
                        throw new RuntimeException('Unable to store the staff document.');
                    }
                    $document->path = $newPath;
                }
                if ($document->exists) {
                    $document->updated_by = $actor->id;
                }
                $document->save();

                return $document->refresh();
            });
        } catch (Throwable $exception) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }

        if ($oldPath) {
            $this->deleteAfterCommit([$oldPath]);
        }

        return $document;
    }

    public function deleteStaffDocument(User $actor, User $staff, UserDocument $document): void
    {
        $path = DB::transaction(function () use ($actor, $staff, $document): string {
            $staff = $this->lockStaff($actor, $staff);
            $document = $staff->documents()->findOrFail($document->id);
            $document->delete();

            return $document->path;
        });
        $this->deleteAfterCommit([$path]);
    }

    private function lockStaff(User $actor, User $staff): User
    {
        $staff = User::lockForUpdate()->findOrFail($staff->id);
        abort_unless($actor->canManageStaffRole($staff->role), 403);

        return $staff;
    }

    /** @param list<string> $paths */
    private function deleteAfterCommit(array $paths): void
    {
        DB::afterCommit(function () use ($paths): void {
            if ($paths && ! Storage::disk('local')->delete($paths)) {
                report(new RuntimeException('Unable to remove staff document files: '.implode(', ', $paths)));
            }
        });
    }
}
