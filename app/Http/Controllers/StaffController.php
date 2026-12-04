<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveStaffDocument;
use App\Http\Requests\SaveStaffMember;
use App\Http\Services\Staff\ReadStaffService;
use App\Http\Services\Staff\WriteStaffService;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected ReadStaffService $readStaffService,
        protected WriteStaffService $writeStaffService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->successResponse($this->readStaffService->listStaff($request->user()));
    }

    public function profile(Request $request): JsonResponse
    {
        return $this->show($request->user());
    }

    public function show(User $staff): JsonResponse
    {
        return $this->successResponse($this->readStaffService->profile($staff));
    }

    public function addStaffMember(SaveStaffMember $request): JsonResponse
    {
        $staff = $this->writeStaffService->createStaff($request->user(), $request->validated());

        return $this->successResponse($this->readStaffService->profile($staff), 'Staff member created.', 201);
    }

    public function update(SaveStaffMember $request, User $staff): JsonResponse
    {
        $staff = $this->writeStaffService->updateStaff($request->user(), $staff, $request->validated());

        return $this->show($staff);
    }

    public function destroy(Request $request, User $staff): Response
    {
        $this->writeStaffService->deleteStaff($request->user(), $staff);

        return response()->noContent();
    }

    public function saveDocument(SaveStaffDocument $request, User $staff, ?UserDocument $document = null): JsonResponse
    {
        $saved = $this->writeStaffService->saveStaffDocument(
            $request->user(), $staff, $request->safe()->except('file'), $request->file('file'), $document
        );

        return $this->successResponse($saved, 'Document saved.', $document ? 200 : 201);
    }

    public function viewDocument(User $staff, UserDocument $document): StreamedResponse
    {
        return $this->readStaffService->viewDocument($document);
    }

    public function deleteDocument(Request $request, User $staff, UserDocument $document): Response
    {
        $this->writeStaffService->deleteStaffDocument($request->user(), $staff, $document);

        return response()->noContent();
    }
}
