<?php

namespace App\Http\Controllers;

use App\Http\Services\Projects\MangeProjectsService;
use App\Http\Traits\ApiResponse;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectAssignmentController extends Controller
{
    use ApiResponse;

    public function __construct(protected MangeProjectsService $projects) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'in:open,closed'],
        ]);
        $actor = $request->user();
        $staffId = $actor->role === 'technician' ? $actor->id : ($filters['user_id'] ?? null);
        $query = ProjectAssignment::whereHas('project')->whereHas('user')
            ->with(['project:id,name,location,main_contractor_name', 'user:id,name,role']);
        if ($staffId !== null) {
            $query->where('user_id', $staffId);
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $this->successResponse($query->orderByDesc('id')->paginate($request->integer('per_page', 25))->withQueryString());
    }

    public function projectOptions(Request $request): JsonResponse
    {
        $filters = $request->validate(['available_to' => ['sometimes', 'integer', 'min:1']]);
        $projects = Project::query();
        if (isset($filters['available_to'])) {
            $projects->whereNotIn('id', ProjectAssignment::open()->where('user_id', $filters['available_to'])->select('project_id'));
        }

        return $this->successResponse($projects->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'location', 'main_contractor_name']));
    }

    public function available(Request $request, ?Project $project = null): JsonResponse
    {
        return $this->successResponse($this->projects->availableStaff($request->user(), $project));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $fields = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'started_at' => ['required_with:finished_at', 'nullable', 'date_format:Y-m-d'],
            'finished_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:started_at'],
        ]);
        $this->projects->assignStaff($request->user(), $project, $request->integer('user_id'),
            $fields['started_at'] ?? null, $fields['finished_at'] ?? null);

        return $this->successResponse($this->projects->detail($project), 'Staff assigned.');
    }

    public function destroy(Request $request, Project $project, User $staff): JsonResponse
    {
        abort_unless(in_array($staff->role, $request->user()->assignableProjectStaffRoles(), true), 403);
        DB::transaction(function () use ($project, $staff): void {
            $matches = ProjectAssignment::where('project_id', $project->id)->where('user_id', $staff->id)->lockForUpdate()->get();
            abort_if($matches->count() > 1, 409, 'Select the individual assignment to remove.');
            $matches->first()?->delete();
        });

        return $this->successResponse($this->projects->detail($project), 'Staff assignment removed.');
    }

    public function removeAssignment(Request $request, int $assignment): JsonResponse
    {
        DB::transaction(function () use ($request, $assignment): void {
            $row = ProjectAssignment::lockForUpdate()->findOrFail($assignment);
            abort_unless(in_array($row->user->role, $request->user()->assignableProjectStaffRoles(), true), 403);
            $row->delete();
        });

        return $this->successResponse(null, 'Staff assignment removed.');
    }

    public function update(Request $request, int $assignment): JsonResponse
    {
        $fields = $request->validate([
            'project_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'user_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'started_at' => ['required_without_all:status,project_id,user_id', 'date_format:Y-m-d'],
            'finished_at' => ['present_with:started_at', 'required_with:status', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', 'in:closed'],
        ]);

        return $this->successResponse($this->projects->updateAssignment($request->user(), $assignment, $fields));
    }
}
