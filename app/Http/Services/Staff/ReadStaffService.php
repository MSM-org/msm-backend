<?php

namespace App\Http\Services\Staff;

use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReadStaffService
{
    private const PROFILE_FIELDS = ['id', 'name', 'user_name', 'email', 'phone', 'role', 'status', 'added_by', 'created_at', 'updated_at'];

    public function listStaff(User $actor): LengthAwarePaginator
    {
        $roles = array_filter(User::OPERATIONS_ROLES, $actor->canManageStaffRole(...));

        return User::whereIn('role', $roles)->orderBy('name')->orderBy('id')->paginate(25, self::PROFILE_FIELDS);
    }

    public function profile(User $staff): array
    {
        $staff->load(['documents' => fn ($documents) => $documents->orderBy('id')]);

        return $staff->only([...self::PROFILE_FIELDS, 'documents']);
    }

    public function viewDocument(UserDocument $document): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->path), 404);

        return $disk->response($document->path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }
}
