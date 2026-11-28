<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_projects_are_private_by_default_with_optional_price(): void
    {
        $project = Project::create(['name' => 'Al Barsha Building', 'slug' => 'al-barsha-building'])->refresh();

        $this->assertFalse($project->is_published);
        $this->assertNull($project->price);
        $this->assertSame(0, Project::published()->count());

        $project->update(['is_published' => true, 'price' => '125000.50']);

        $this->assertSame('125000.50', $project->refresh()->price);
        $this->assertArrayNotHasKey('price', $project->toArray());
        $this->assertSame($project->id, Project::published()->sole()->id);

        $project->delete();
        $this->assertSame(0, Project::published()->count());
    }

    public function test_project_relationships_keep_galleries_ordered_and_progress_private(): void
    {
        $project = Project::create(['name' => 'Villa', 'slug' => 'villa']);
        $cover = $project->profileImage()->create(['path' => 'projects/cover.jpg']);
        $project->detailImages()->create(['path' => 'projects/second.jpg', 'sort_order' => 2]);
        $first = $project->detailImages()->create(['path' => 'projects/first.jpg', 'sort_order' => 1]);
        $privatePhoto = $project->progressImages()->create(['path' => 'projects/private.jpg']);
        $publicPhoto = $project->progressImages()->create(['path' => 'projects/public.jpg', 'is_public' => true, 'taken_at' => '2026-10-10 10:00:00']);
        $system = $project->systems()->create(['discipline' => 'HVAC', 'system_type' => 'Air-cooled chiller', 'manufacturer' => 'Carrier', 'capacity_tr' => '600.00']);

        $this->assertSame($cover->id, $project->profileImage->id);
        $this->assertSame($project->id, $cover->project->id);
        $this->assertSame($first->id, $project->detailImages->first()->id);
        $this->assertFalse($privatePhoto->refresh()->is_public);
        $this->assertSame($publicPhoto->id, $project->publicProgressImages()->sole()->id);
        $this->assertSame('2026-10-10', $publicPhoto->taken_at->toDateString());
        $this->assertSame('600.00', $system->capacity_tr);

        $project->delete();
        $this->assertDatabaseHas('project_profile_images', ['id' => $cover->id]);
        $project->forceDelete();
        foreach (['project_profile_images', 'project_detail_images', 'project_progress_images', 'project_systems'] as $table) {
            $this->assertDatabaseMissing($table, ['project_id' => $project->id]);
        }
    }

    public function test_a_project_cannot_have_multiple_profile_images(): void
    {
        $project = Project::create(['name' => 'Warehouse', 'slug' => 'warehouse']);
        $project->profileImage()->create(['path' => 'projects/cover.jpg']);

        $this->expectException(QueryException::class);
        $project->profileImage()->create(['path' => 'projects/another-cover.jpg']);
    }
}
