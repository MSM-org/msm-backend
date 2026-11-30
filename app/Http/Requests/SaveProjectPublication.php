<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

#[FailOnUnknownFields]
class SaveProjectPublication extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $project = $this->route('project');
        $shortText = ['nullable', 'string', 'max:255'];
        $image = ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=1,min_height=1'];
        $needsCover = ! $project->is_published && ! $project->profileImage()->exists();

        return [
            'title' => $project->is_published ? ['sometimes', 'required', 'string', 'max:255'] : ['required', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:16000'],
            'description' => ['nullable', 'string'],
            'scope_of_work' => ['nullable', 'string'],
            'location' => ['nullable', 'string', 'max:16000'],
            'client_name' => $shortText,
            'main_contractor_name' => $shortText,
            'status' => $shortText,
            'systems' => ['sometimes', 'array', 'list'],
            'systems.*' => ['array:discipline,system_type,manufacturer,capacity_tr'],
            'systems.*.discipline' => ['required', 'string', 'max:255'],
            'systems.*.system_type' => $shortText,
            'systems.*.manufacturer' => $shortText,
            'systems.*.capacity_tr' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'slug' => [...$shortText, 'alpha_dash:ascii', Rule::unique('projects')->ignore($project)],
            'is_featured' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'between:0,4294967295'],
            'cover' => [$needsCover ? 'required' : 'sometimes', ...$image],
            'cover_alt_text' => ['required_with:cover', 'filled', 'string', 'max:255'],
            'gallery' => ['sometimes', 'array', 'list'],
            'gallery.*' => ['array:id,file,alt_text,caption'],
            'gallery.*.id' => ['required_without:gallery.*.file', 'integer', 'distinct', 'prohibits:gallery.*.file',
                Rule::exists('project_detail_images', 'id')->where('project_id', $project->id)],
            'gallery.*.file' => ['required_without:gallery.*.id', ...$image],
            'gallery.*.alt_text' => $shortText,
            'gallery.*.caption' => ['nullable', 'string', 'max:16000'],
        ];
    }
}
