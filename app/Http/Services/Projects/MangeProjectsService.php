<?php

namespace App\Http\Services\Projects;

use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MangeProjectsService
{
    public function listProjects(?string $status = null, ?string $search = null): LengthAwarePaginator
    {
        $query = Project::with('assignedStaff');
        if ($status !== null) {
            $query->where('status', $status);
        }
        if ($search !== null && $search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $matches) use ($pattern): void {
                $matches->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("location LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        return $query->orderByDesc('id')->paginate(25)->withQueryString();
    }

    public function detail(Project $project): Project
    {
        return $project->load(['systems', 'progressImages', 'assignedStaff'])->loadAggregate('createdBy as created_by_name', 'name');
    }

    /** @param array<string, mixed> $fields Validated project content. */
    public function create(User $actor, array $fields): Project
    {
        return DB::transaction(function () use ($actor, $fields): Project {
            $staffId = Arr::pull($fields, 'user_id');
            $project = new Project(['status' => 'ongoing', ...$fields, 'created_by' => $actor->id]);
            $this->validateWorkDates($project);
            $project->save();

            if ($staffId !== null) {
                $this->assignStaff($actor, $project, (int) $staffId);
            }

            return $project->refresh();
        });
    }

    /** @return Collection<int, User> */
    public function availableStaff(User $actor, ?Project $project): Collection
    {
        $query = User::whereIn('role', $actor->assignableProjectStaffRoles())->where('status', 'active');
        if ($project !== null) {
            $query->whereNotIn('id', ProjectAssignment::open()->where('project_id', $project->id)->select('user_id'));
        }

        return $query->orderBy('name')->orderBy('id')->get(['id', 'name', 'role']);
    }

    public function assignStaff(User $actor, Project $project, int $staffId, ?string $startDate = null, ?string $endDate = null): void
    {
        DB::transaction(function () use ($actor, $project, $staffId, $startDate, $endDate): void {
            $staff = User::whereKey($staffId)->whereIn('role', $actor->assignableProjectStaffRoles())
                ->where('status', 'active')->lockForUpdate()->first();
            if ($staff === null) {
                throw ValidationException::withMessages(['user_id' => 'Select an available staff member.']);
            }

            ProjectAssignment::firstOrCreate(['project_id' => $project->id, 'user_id' => $staff->id, 'status' => 'open'], [
                'assigned_at' => today(),
                'started_at' => $startDate,
                'finished_at' => $endDate,
            ]);
        });
    }

    /** @param array{project_id?: int, user_id?: int, started_at?: string, finished_at?: ?string, status?: 'closed'} $fields */
    public function updateAssignment(User $actor, int $assignmentId, array $fields): ProjectAssignment
    {
        return DB::transaction(function () use ($actor, $assignmentId, $fields): ProjectAssignment {
            $assignment = ProjectAssignment::whereHas('project')->lockForUpdate()->findOrFail($assignmentId);
            abort_unless(in_array($assignment->user->role, $actor->assignableProjectStaffRoles(), true), 403);
            $changesTechnician = isset($fields['user_id']) && (int) $fields['user_id'] !== (int) $assignment->user_id;
            $changesProject = isset($fields['project_id']) && (int) $fields['project_id'] !== (int) $assignment->project_id;
            if ($changesTechnician || $changesProject) {
                abort_unless($actor->can('manage-project'), 403);
                if ($assignment->status !== 'open' || isset($fields['status'])) {
                    throw ValidationException::withMessages([($changesTechnician ? 'user_id' : 'project_id') => 'Only an active assignment can change technician or project.']);
                }
                if ($changesTechnician && ! User::whereKey($fields['user_id'])->where('role', 'technician')
                    ->where('status', 'active')->lockForUpdate()->first(['id'])) {
                    throw ValidationException::withMessages(['user_id' => 'Select an active technician.']);
                }
            }
            if (isset($fields['status']) && $assignment->status === 'closed') {
                return $assignment->withoutRelations();
            }

            $assignment->fill($fields);
            if ($assignment->isDirty('project_id') && ! Project::whereKey($assignment->project_id)->sharedLock()->first(['id'])) {
                throw ValidationException::withMessages(['project_id' => 'Select an available project.']);
            }
            if ($assignment->status === 'closed' && $assignment->finished_at === null) {
                throw ValidationException::withMessages(['finished_at' => 'A finished assignment needs an end date.']);
            }
            if ($assignment->finished_at?->lt($assignment->started_at ?? $assignment->assigned_at)) {
                throw ValidationException::withMessages(['finished_at' => 'The end date must be on or after the start date.']);
            }

            try {
                $assignment->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['project_id' => 'This staff member is already assigned to that project.']);
            }

            return $assignment->withoutRelations();
        });
    }

    /** @param array<string, mixed> $fields Validated changes to project content. */
    public function update(User $actor, Project $project, array $fields): Project
    {
        return DB::transaction(function () use ($actor, $project, $fields): Project {
            $project = Project::lockForUpdate()->findOrFail($project->id);
            $project->fill($fields);
            if (Arr::hasAny($fields, ['status', 'start_date', 'finish_date'])) {
                if (($fields['status'] ?? null) === 'ongoing' && ! isset($fields['finish_date'])) {
                    $project->finish_date = null;
                }
                $this->validateWorkDates($project);
            }
            if ($project->isDirty()) {
                $project->updated_by = $actor->id;
                $project->save();
            }

            return $project;
        });
    }

    private function validateWorkDates(Project $project): void
    {
        if ($project->status === 'finished' && $project->finish_date === null) {
            throw ValidationException::withMessages(['finish_date' => 'Enter the date the project finished.']);
        }
        if ($project->status === 'ongoing' && $project->finish_date !== null) {
            throw ValidationException::withMessages(['finish_date' => 'Only a finished project can have a finish date.']);
        }
        if ($project->start_date !== null && $project->finish_date !== null && $project->finish_date < $project->start_date) {
            throw ValidationException::withMessages(['finish_date' => 'The finish date must be on or after the start date.']);
        }
    }
}
