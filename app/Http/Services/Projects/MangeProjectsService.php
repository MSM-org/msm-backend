<?php

namespace App\Http\Services\Projects;

use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MangeProjectsService
{
    public function listProjects(): LengthAwarePaginator
    {
        return Project::orderByDesc('id')->paginate(25);
    }

    public function detail(Project $project): Project
    {
        return $project->load(['systems', 'progressImages'])->loadAggregate('createdBy as created_by_name', 'name');
    }

    /** @param array<string, mixed> $fields Validated project content. */
    public function create(User $actor, array $fields): Project
    {
        $project = new Project(['status' => 'ongoing', ...$fields, 'created_by' => $actor->id]);
        $this->validateWorkDates($project);
        $project->save();

        return $project->refresh();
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
