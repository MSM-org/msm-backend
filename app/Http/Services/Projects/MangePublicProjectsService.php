<?php

namespace App\Http\Services\Projects;

use App\Models\Project;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MangePublicProjectsService
{
    private const COVER = 'profileImage:id,project_id,path,alt_text';

    public function listProjects(): LengthAwarePaginator
    {
        return Project::published()->with(self::COVER)->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('id')
            ->paginate(25)->through(fn (Project $project): array => $this->summary($project));
    }

    public function detail(string $id): array
    {
        $project = Project::published()->findOrFail($id);
        $form = $this->form($project);
        $form['name'] = $form['title'];
        unset($form['title']);

        return $form;
    }

    public function form(Project $project): array
    {
        $project->load([
            self::COVER,
            'detailImages:id,project_id,path,alt_text,caption,sort_order',
            'publicProgressImages:id,project_id,path,alt_text,caption,taken_at',
        ]);
        $fields = $this->summary($project);
        $fields['title'] = $fields['name'];
        unset($fields['name']);

        return [
            ...$fields,
            'description' => $project->website_content['description'] ?? null,
            'scope_of_work' => $project->website_content['scope_of_work'] ?? null,
            'systems' => $project->website_content['systems'] ?? [],
            'detail_images' => $project->detailImages->map($this->image(...))->all(),
            'public_progress_images' => $project->publicProgressImages->map($this->image(...))->all(),
        ];
    }

    private function summary(Project $project): array
    {
        $content = $project->website_content;

        return [
            'id' => $project->id,
            'name' => $content['title'],
            'slug' => $project->slug,
            'summary' => $content['summary'] ?? null,
            'location' => $content['location'] ?? null,
            'client_name' => $content['client_name'] ?? null,
            'main_contractor_name' => $content['main_contractor_name'] ?? null,
            'status' => $content['status'] ?? null,
            ...Arr::only($content, ['project_type', 'building_configuration', 'city', 'area']),
            'published_at' => $project->published_at,
            'is_featured' => $project->is_featured,
            'sort_order' => $project->sort_order,
            'profile_image' => $project->profileImage ? $this->image($project->profileImage) : null,
        ];
    }

    private function image(Model $image): array
    {
        $path = $image->path;
        $url = Str::startsWith($path, ['https://', 'http://', '/']) ? $path : Storage::disk('public')->url($path);

        return [...$image->toArray(), 'url' => $url];
    }
}
