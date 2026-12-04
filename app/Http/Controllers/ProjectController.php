<?php

namespace App\Http\Controllers;

use App\Http\Requests\FinishProject;
use App\Http\Requests\SaveProject;
use App\Http\Requests\SaveProjectPublication;
use App\Http\Services\Projects\MangeProjectsService;
use App\Http\Services\Projects\MangePublicProjectsService;
use App\Http\Services\Projects\WriteProjectPublicationService;
use App\Http\Traits\ApiResponse;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected MangeProjectsService $projects,
        protected MangePublicProjectsService $publicProjects,
    ) {}

    public function publishedIndex(): JsonResponse
    {
        return $this->successResponse($this->publicProjects->listProjects());
    }

    public function publishedShow(string $id): JsonResponse
    {
        return $this->successResponse($this->publicProjects->detail($id));
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:ongoing,finished'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->successResponse($this->projects->listProjects($filters['status'] ?? null, $filters['search'] ?? null));
    }

    public function show(Project $project): JsonResponse
    {
        return $this->successResponse($this->projects->detail($project));
    }

    public function store(SaveProject $request): JsonResponse
    {
        $project = $this->projects->create($request->user(), $request->validated());

        return $this->successResponse($this->projects->detail($project), 'Project created.', 201);
    }

    public function update(SaveProject $request, Project $project): JsonResponse
    {
        return $this->show($this->projects->update($request->user(), $project, $request->validated()));
    }

    public function publication(Project $project): JsonResponse
    {
        return $this->successResponse($project->is_published ? $this->publicProjects->form($project) : null);
    }

    public function finish(FinishProject $request, Project $project): JsonResponse
    {
        return $this->show($this->projects->update($request->user(), $project, [
            'status' => 'finished', 'finish_date' => $request->validated('finish_date'),
        ]));
    }

    public function publish(SaveProjectPublication $request, Project $project, WriteProjectPublicationService $writer): JsonResponse
    {
        $saved = $writer->save($project, $request->user(), $request->validated());

        return $this->successResponse($this->publicProjects->form($saved), 'Publication saved.');
    }
}
