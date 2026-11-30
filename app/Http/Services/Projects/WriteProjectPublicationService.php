<?php

namespace App\Http\Services\Projects;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class WriteProjectPublicationService
{
    /** @param array{title?: string, cover?: UploadedFile, cover_alt_text?: string, gallery?: list<array{id?: int, file?: UploadedFile, alt_text?: ?string, caption?: ?string}>, ...} $fields */
    public function save(Project $project, User $actor, array $fields): Project
    {
        $uploaded = [];
        $retired = [];
        $directory = "projects/{$project->id}/publication";

        try {
            $saved = DB::transaction(function () use ($project, $actor, $fields, $directory, &$uploaded, &$retired): Project {
                $locked = Project::lockForUpdate()->findOrFail($project->id);
                $previousContent = $locked->is_published ? $locked->website_content : [];
                $locked->website_content = array_replace($previousContent, Arr::only($fields, [
                    'title', 'summary', 'description', 'scope_of_work', 'location',
                    'client_name', 'main_contractor_name', 'status', 'systems',
                ]));
                if (! $locked->is_published) {
                    $locked->forceFill(['slug' => null, 'is_featured' => false, 'sort_order' => 0]);
                    $locked->published_at = now();
                    $locked->published_by = $actor->id;
                    $locked->is_published = true;
                }
                $locked->forceFill(Arr::only($fields, ['slug', 'is_featured', 'sort_order']));
                $locked->save();

                if (isset($fields['cover']) || isset($fields['cover_alt_text'])) {
                    $cover = $locked->profileImage()->firstOrNew();
                    if (isset($fields['cover'])) {
                        if ($cover->exists) {
                            $retired[] = $cover->path;
                        }
                        $cover->path = $this->upload($fields['cover'], $directory, $uploaded);
                    }
                    if (! $cover->path) {
                        throw ValidationException::withMessages(['cover' => 'Upload a cover before setting its alt text.']);
                    }
                    $cover->alt_text = $fields['cover_alt_text'];
                    $locked->profileImage()->save($cover);
                }

                if (isset($fields['gallery'])) {
                    $existing = $locked->detailImages()->get()->keyBy('id');
                    foreach ($fields['gallery'] as $order => $item) {
                        if (isset($item['id'])) {
                            $image = $existing->pull($item['id']);
                            if (! $image) {
                                throw ValidationException::withMessages(['gallery' => 'An image has changed. Reload the publication.']);
                            }
                        } else {
                            $image = $locked->detailImages()->make(['path' => $this->upload($item['file'], $directory, $uploaded)]);
                        }
                        $image->fill(Arr::only($item, ['alt_text', 'caption']));
                        $image->sort_order = $order;
                        $image->save();
                    }
                    foreach ($existing as $image) {
                        $retired[] = $image->path;
                        $image->delete();
                    }
                }

                return $locked;
            });
        } catch (Throwable $exception) {
            $this->deleteFiles($uploaded);
            if ($exception instanceof UniqueConstraintViolationException && isset($fields['slug'])) {
                throw ValidationException::withMessages(['slug' => 'This slug is already in use.']);
            }
            throw $exception;
        }

        $ownedFiles = array_filter($retired, fn (string $path): bool => str_starts_with($path, $directory.'/'));
        DB::afterCommit(fn () => $this->deleteFiles($ownedFiles));

        return $saved;
    }

    /** @param list<string> $uploaded */
    private function upload(UploadedFile $file, string $directory, array &$uploaded): string
    {
        $name = $file->hashName();
        $path = $directory.'/'.$name;
        $uploaded[] = $path;
        if (! Storage::disk('public')->putFileAs($directory, $file, $name)) {
            throw new RuntimeException('Unable to store the publication image.');
        }

        return $path;
    }

    /** @param array<int, string> $paths */
    private function deleteFiles(array $paths): void
    {
        if ($paths && ! Storage::disk('public')->delete(array_values($paths))) {
            report(new RuntimeException('Unable to remove unused publication images.'));
        }
    }
}
