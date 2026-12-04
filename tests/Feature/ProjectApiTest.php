<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProjectApiTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(User $user): void
    {
        config(['jwt.secret' => str_repeat('s', 64)]);
        Auth::forgetGuards();
        $this->withCredentials()->withCookie(config('operationPortal.cookie'), auth('api')->login($user));
        Auth::forgetGuards();
    }

    /** @return array<string, array{string, bool, bool}> */
    public static function staffPermissions(): array
    {
        return [
            'admin' => ['admin', true, true],
            'management' => ['management', true, true],
            'supervisor' => ['supervisor', false, true],
            'technician' => ['technician', false, false],
            'site safety' => ['hse_engineer', false, false],
            'stores' => ['store_keeper', false, false],
            'legacy staff' => ['staff', false, false],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_staff_assignments_persist_on_both_project_views_and_can_be_removed_individually(): void
    {
        $manager = User::factory()->create(['role' => 'management']);
        $first = User::factory()->create(['name' => 'Amina', 'role' => 'technician']);
        $second = User::factory()->create(['name' => 'Ziad', 'role' => 'store_keeper']);
        $this->signIn($manager);
        $base = '/api/operations/projects';
        $options = $this->getJson("$base/available-staff")->assertOk()->json('data');
        $this->assertSame([$first->id, $second->id], array_column($options, 'id'));
        $other = $this->postJson($base, ['name' => 'Other'])->assertCreated()
            ->assertJsonPath('data.assigned_staff', [])->json('data.id');
        $id = $this->postJson($base, ['name' => 'Warehouse', 'user_id' => $first->id])->assertCreated()
            ->assertJsonPath('data.assigned_staff.0.id', $first->id)->json('data.id');
        $item = "$base/$id";
        $this->postJson("$base/$other/assignments", ['user_id' => $first->id])->assertOk();
        $this->signIn(User::factory()->create(['role' => 'supervisor']));
        $this->postJson("$item/assignments", ['user_id' => $second->id])->assertOk();
        $this->postJson("$item/assignments", ['user_id' => $second->id])->assertOk();
        $this->assertDatabaseCount('project_assignments', 3);
        $this->getJson("$item/available-staff")->assertOk()->assertJsonMissing(['id' => $first->id])
            ->assertJsonMissing(['id' => $second->id]);
        $this->signIn($first);
        foreach ([[$item, 'data'], [$base, 'data.data.0']] as [$path, $key]) {
            $this->getJson($path)->assertOk()->assertJsonPath("$key.id", $id)
                ->assertJsonCount(2, "$key.assigned_staff")->assertJsonPath("$key.assigned_staff.0.name", 'Amina')
                ->assertJsonPath("$key.assigned_staff.1.name", 'Ziad')->assertJsonMissingPath("$key.assigned_staff.0.email");
        }
        $this->postJson("$item/assignments", ['user_id' => $first->id])->assertForbidden();
        $this->deleteJson("$item/assignments/$first->id")->assertForbidden();
        $this->getJson("$item/available-staff")->assertForbidden();
        $this->signIn($manager);
        $this->deleteJson("$item/assignments/$first->id")->assertOk();
        foreach ([[$item, 'data'], [$base, 'data.data.0']] as [$path, $key]) {
            $this->getJson($path)->assertOk()->assertJsonCount(1, "$key.assigned_staff")
                ->assertJsonPath("$key.assigned_staff.0.id", $second->id);
        }
        $this->getJson("$item/available-staff")->assertOk()->assertJsonFragment(['name' => 'Amina'])
            ->assertJsonMissing(['name' => 'Ziad']);
        $this->getJson("$base/$other")->assertOk()->assertJsonPath('data.assigned_staff.0.id', $first->id);
    }

    public function test_assignment_targets_are_validated_and_invalid_first_assignment_rolls_back_creation(): void
    {
        $base = '/api/operations/projects';
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'management']);
        $inactive = User::factory()->create(['role' => 'staff', 'status' => 'inactive']);
        $project = Project::create(['name' => 'Existing']);
        $item = "$base/$project->id";
        $this->signIn($manager);
        foreach ([$admin->id, $manager->id, $inactive->id, 99999, 'invalid'] as $invalid) {
            $this->postJson($base, ['name' => 'Rejected', 'user_id' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors('user_id');
            $this->postJson("$item/assignments", ['user_id' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        }
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('project_assignments', 0);
        $this->postJson("$base/99999/assignments", ['user_id' => $manager->id])->assertNotFound();
        $this->deleteJson("$item/assignments/99999")->assertNotFound();
        $this->signIn($admin);
        $this->postJson("$item/assignments", ['user_id' => $manager->id])->assertOk();
        $this->signIn($manager);
        $this->deleteJson("$item/assignments/$manager->id")->assertForbidden();
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        DB::table('project_assignments')->insert([
            'user_id' => $manager->id, 'project_id' => $project->id, 'assigned_at' => today(),
        ]);
    }

    public function test_workspace_search_filters_name_and_location_before_paginating(): void
    {
        $this->signIn(User::factory()->create(['role' => 'technician']));
        $first = Project::create(['name' => 'North wing', 'location' => 'Block_1']);
        for ($index = 1; $index <= 25; $index++) {
            Project::create(['name' => "Site $index", 'location' => 'North']);
        }
        Project::create(['name' => 'South']);
        Project::create(['name' => 'Finished', 'location' => 'North', 'status' => 'finished']);

        $base = '/api/operations/projects';
        $this->getJson("$base?status=ongoing&search=north")->assertOk()
            ->assertJsonPath('data.total', 26)->assertJsonCount(25, 'data.data');
        $this->getJson("$base?status=ongoing&search=north&page=2")->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $first->id);
        $this->getJson("$base?status=finished&search=north")->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.name', 'Finished');
        $this->getJson("$base?search=_")->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson("$base?status=other")->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_daily_report_assignments_show_saved_project_information_and_assignment_dates(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $staff = User::factory()->create(['role' => 'technician']);
        $project = Project::create(['name' => 'Workshop', 'location' => 'Cairo', 'main_contractor_name' => 'Nile Works']);
        $base = '/api/operations/projects';
        $this->signIn($supervisor);
        $this->getJson("$base/assignment-projects")->assertOk()->assertExactJson([
            'data' => [$project->only(['id', 'name', 'location', 'main_contractor_name'])],
            'message' => 'success',
        ]);
        $fields = ['user_id' => $staff->id, 'started_at' => '2026-12-01'];
        $this->postJson("$base/$project->id/assignments", $fields + ['finished_at' => '2026-11-30'])
            ->assertUnprocessable()->assertJsonValidationErrors('finished_at');
        $this->postJson("$base/$project->id/assignments", $fields + ['finished_at' => '2026-12-05'])->assertOk();
        $this->signIn($staff);
        $this->getJson("$base/assignment-projects")->assertForbidden();
        $this->getJson("$base/assignments")->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.project.location', 'Cairo')
            ->assertJsonPath('data.data.0.project.main_contractor_name', 'Nile Works')
            ->assertJsonPath('data.data.0.user.id', $staff->id)
            ->assertJsonPath('data.data.0.started_at', '2026-12-01')
            ->assertJsonPath('data.data.0.finished_at', '2026-12-05')
            ->assertJsonMissingPath('data.data.0.user.email');
    }

    public function test_managers_can_edit_periods_and_finish_individual_assignments_across_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'technician']);
        $manager = User::factory()->create(['role' => 'management']);
        $project = Project::create(['name' => 'Workshop']);
        $base = '/api/operations/projects';
        $this->signIn($admin);
        foreach ([$staff, $manager] as $person) {
            $this->postJson("$base/$project->id/assignments", ['user_id' => $person->id])->assertOk();
        }
        $page = $this->getJson("$base/assignments?per_page=1&page=2")->assertOk()
            ->assertJsonPath('data.last_page', 2)->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.user.id', $staff->id);
        $url = "$base/assignments/".$page->json('data.data.0.id');
        $otherId = $this->getJson("$base/assignments?per_page=1")->assertOk()->json('data.data.0.id');
        $period = ['started_at' => '2026-10-01', 'finished_at' => null];
        $this->signIn($staff);
        $this->patchJson($url, $period)->assertForbidden();
        $this->signIn(User::factory()->create(['role' => 'supervisor']));
        $this->patchJson("$base/assignments/$otherId", $period)->assertForbidden();
        $this->patchJson($url, $period)->assertOk()->assertJsonPath('data.started_at', '2026-10-01');
        $this->patchJson($url, ['status' => 'closed', 'finished_at' => '2026-09-30'])
            ->assertUnprocessable()->assertJsonValidationErrors('finished_at');
        $finish = ['status' => 'closed', 'finished_at' => '2026-10-10'];
        $this->patchJson($url, $finish)->assertOk()->assertJsonPath('data.status', 'closed');
        $this->patchJson($url, $period)->assertUnprocessable()->assertJsonValidationErrors('finished_at');
        $this->patchJson($url, ['started_at' => '2026-10-02', 'finished_at' => '2026-10-09'])->assertOk();
        $this->patchJson($url, $finish)->assertOk()->assertJsonPath('data.finished_at', '2026-10-09');
        $this->getJson("$base/assignments?per_page=1&page=2")->assertOk()->assertJsonPath('data.data.0.status', 'closed')
            ->assertJsonPath('data.data.0.finished_at', '2026-10-09');
        $this->assertDatabaseHas('project_assignments', ['id' => $otherId, 'status' => 'open']);
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'status' => 'ongoing']);
    }

    public function test_technician_assignment_pages_are_personal_and_management_can_view_each_technician(): void
    {
        $manager = User::factory()->create(['role' => 'management']);
        [$first, $second, $unassigned] = User::factory()->count(3)->create(['role' => 'technician']);
        $north = Project::create(['name' => 'North site']);
        $south = Project::create(['name' => 'South site']);
        $base = '/api/operations/projects';
        $list = "$base/assignments";
        $this->signIn($manager);
        foreach ([[$north, $first], [$south, $second], [$south, $first]] as [$project, $person]) {
            $this->postJson("$base/$project->id/assignments", ['user_id' => $person->id])->assertOk();
        }
        $this->getJson($list)->assertOk()->assertJsonPath('data.total', 3);
        $assignment = $this->getJson("$list?user_id=$first->id")->assertOk()
            ->assertJsonPath('data.total', 2)->json('data.data.0.id');
        $this->patchJson("$list/$assignment", ['status' => 'closed', 'finished_at' => today()->toDateString()])->assertOk();
        $this->signIn($first);
        $this->getJson("$list?per_page=1&user_id=$second->id")->assertOk()
            ->assertJsonPath('data.total', 2)->assertJsonPath('data.data.0.user.id', $first->id)
            ->assertJsonPath('data.data.0.status', 'closed');
        $this->getJson("$list?per_page=1&page=2")->assertOk()->assertJsonPath('data.last_page', 2)
            ->assertJsonPath('data.data.0.user.id', $first->id)->assertJsonPath('data.data.0.status', 'open');
        $this->signIn($second);
        $this->getJson($list)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.user.id', $second->id);
        $this->signIn($unassigned);
        $this->getJson("$list?user_id=$first->id")->assertOk()->assertJsonPath('data.total', 0)->assertJsonPath('data.data', []);
    }

    /** @return array{title: string, cover: UploadedFile, cover_alt_text: string} */
    private function publication(): array
    {
        return ['title' => 'Website title', 'cover' => UploadedFile::fake()->image('cover.jpg'), 'cover_alt_text' => 'Front elevation'];
    }

    #[DataProvider('staffPermissions')]
    public function test_staff_project_permissions(string $role, bool $canCreate, bool $canPublish): void
    {
        $project = Project::create(['name' => 'Site code']);
        $this->signIn(User::factory()->create(['role' => $role]));
        $base = '/api/operations/projects';
        $item = "$base/$project->id";
        $this->getJson($base)->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson($item)->assertOk();
        $this->postJson($base, ['name' => 'New'])->assertStatus($canCreate ? 201 : 403);
        $this->patchJson($item, ['status' => 'ongoing'])->assertStatus($canCreate ? 200 : 403);
        $this->postJson("$item/finish", ['finish_date' => '2026-11-29'])->assertStatus($canCreate ? 200 : 403);
        $this->getJson("$item/publish")->assertStatus($canPublish ? 200 : 403);
        $this->post("$item/publish", $this->publication())->assertStatus($canPublish ? 200 : 403);
        $this->assertSame($canPublish, $project->refresh()->is_published);
        $this->postJson("$item/publish", ['title' => 'Updated'])->assertStatus($canPublish ? 200 : 403);
        $this->patchJson($item, ['name' => 'Edited'])->assertStatus($canCreate ? 200 : 403);
    }

    public function test_working_project_and_publication_have_independent_content_and_stable_images(): void
    {
        $manager = User::factory()->create(['role' => 'management']);
        $this->signIn($manager);
        $base = '/api/operations/projects';
        $id = $this->postJson($base, ['name' => 'WH-42'])->assertCreated()
            ->assertJsonPath('data.is_published', false)->assertJsonMissingPath('data.slug')->json('data.id');
        $this->getJson("$base/$id")->assertOk()->assertJsonPath('data.name', 'WH-42');
        $this->patchJson("$base/$id", ['status' => 'ongoing', 'description' => 'Internal brief'])->assertOk();
        $this->getJson("/api/projects/$id")->assertNotFound();
        $this->getJson('/api/projects')->assertOk()->assertJsonPath('data.total', 0);
        $form = "$base/$id/publish";
        $this->getJson($form)->assertOk()->assertJsonPath('data', null);
        $this->postJson($form, ['title' => 'Incomplete'])->assertUnprocessable()->assertJsonValidationErrors('cover');
        $this->post($form, ['cover' => UploadedFile::fake()->image('a.png')])->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'cover_alt_text']);

        $data = $this->post($form, $this->publication() + [
            'slug' => 'warehouse', 'is_featured' => '1', 'sort_order' => '4', 'status' => 'Under construction',
            'gallery' => [['file' => UploadedFile::fake()->image('interior.png'), 'alt_text' => 'Interior']],
        ])->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.description', null)
            ->assertJsonPath('data.title', 'Website title')->assertJsonPath('data.detail_images.0.alt_text', 'Interior')->json('data');
        $cover = $data['profile_image'];
        Storage::disk('public')->assertExists([$cover['path'], $data['detail_images'][0]['path']]);
        $this->assertSame(Storage::disk('public')->url($cover['path']), $cover['url']);
        $this->getJson($form)->assertOk()->assertJsonPath('data.profile_image', $cover);
        $this->travel(1)->days();
        $this->signIn(User::factory()->create(['role' => 'supervisor']));
        $this->postJson($form, ['title' => 'Portfolio title', 'summary' => 'Public brief'])->assertOk()
            ->assertJsonPath('data.profile_image', $cover)->assertJsonPath('data.detail_images', $data['detail_images'])
            ->assertJsonPath('data.published_at', $data['published_at']);
        $this->assertDatabaseHas('projects', ['id' => $id, 'published_by' => $manager->id]);
        $this->getJson("$base/$id")->assertOk()->assertJsonPath('data.name', 'WH-42')->assertJsonPath('data.status', 'ongoing')->assertJsonPath('data.created_by_name', $manager->name);
        $this->signIn($manager);
        $this->patchJson("$base/$id", ['name' => 'Internal rename'])->assertOk();
        $this->postJson("$base/$id/finish", ['finish_date' => '2026-11-29'])->assertOk()->assertJsonPath('data.status', 'finished');
        $this->getJson("/api/projects/$id")->assertOk()->assertJsonPath('data.name', 'Portfolio title')
            ->assertJsonPath('data.status', 'Under construction')->assertJsonPath('data.summary', 'Public brief')
            ->assertJsonPath('data.profile_image', $cover)->assertJsonMissingPath('data.website_content')->assertJsonMissingPath('data.created_by_name');
        $this->getJson('/api/projects')->assertOk()->assertJsonPath('data.data.0.id', $id)
            ->assertJsonPath('data.data.0.name', 'Portfolio title')->assertJsonPath('data.data.0.is_featured', true)->assertJsonMissingPath('data.data.0.created_by_name');
        $this->post($form, ['cover' => UploadedFile::fake()->image('new.jpg'), 'cover_alt_text' => 'New cover',
            'gallery' => [['id' => $data['detail_images'][0]['id'], 'caption' => 'New caption']],
        ])->assertOk()->assertJsonPath('data.profile_image.alt_text', 'New cover')->assertJsonMissing(['url' => $cover['url']])
            ->assertJsonPath('data.detail_images.0.path', $data['detail_images'][0]['path']);
        Storage::disk('public')->assertMissing($cover['path']);
    }

    public function test_failed_validation_and_upload_leave_the_live_publication_intact(): void
    {
        $project = Project::create(['name' => 'Site']);
        $form = "/api/operations/projects/$project->id/publish";
        $this->signIn(User::factory()->create(['role' => 'admin']));
        $data = $this->post($form, $this->publication())->assertOk()->json('data');
        $this->post($form, ['title' => 'Invalid', 'cover' => UploadedFile::fake()->createWithContent('bad.jpg', 'plain text'),
            'cover_alt_text' => 'Broken'])->assertUnprocessable()->assertJsonValidationErrors('cover');
        $disk = Storage::disk('public');
        $failing = Mockery::mock($disk);
        $failing->shouldReceive('putFileAs')->once()->andReturnUsing($disk->putFileAs(...));
        $failing->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::set('public', $failing);
        $this->post($form, ['title' => 'Changed', 'gallery' => [['file' => UploadedFile::fake()->image('detail.png')]]]
            + $this->publication())->assertStatus(500);
        Storage::set('public', $disk);
        $this->assertSame([$data['profile_image']['path']], $disk->allFiles());
        $this->getJson($form)->assertOk()->assertJsonPath('data', $data);
    }

    public function test_operational_dates_follow_status_on_creation_edit_and_finish(): void
    {
        $this->signIn(User::factory()->create(['role' => 'management']));
        $base = '/api/operations/projects';
        $fields = ['name' => 'Warehouse', 'start_date' => '2026-10-01'];
        $this->postJson($base, $fields + ['status' => 'closed'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson($base, $fields + ['status' => 'finished'])->assertUnprocessable()->assertJsonValidationErrors('finish_date');
        $this->postJson($base, $fields + ['finish_date' => '2026-11-01'])->assertUnprocessable()->assertJsonValidationErrors('finish_date');
        $this->postJson($base, ['name' => 'Site', 'start_date' => '2026-02-30'])->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $id = $this->postJson($base, $fields)->assertCreated()->assertJsonPath('data.status', 'ongoing')
            ->assertJsonPath('data.start_date', '2026-10-01')->assertJsonPath('data.finish_date', null)->json('data.id');
        $item = "$base/$id";
        $this->postJson("$item/finish", [])->assertUnprocessable()->assertJsonValidationErrors('finish_date');
        $this->postJson("$item/finish", ['finish_date' => '2026-09-30'])->assertUnprocessable()->assertJsonValidationErrors('finish_date');
        $this->getJson($item)->assertOk()->assertJsonPath('data.status', 'ongoing');
        $this->postJson("$item/finish", ['finish_date' => '2026-10-01'])->assertOk()->assertJsonPath('data.status', 'finished');
        $this->postJson("$item/finish", ['finish_date' => '2026-10-01'])->assertOk();
        $this->getJson($base)->assertOk()->assertJsonPath('data.data.0.finish_date', '2026-10-01');
        $this->patchJson($item, ['start_date' => '2026-10-02'])->assertUnprocessable()->assertJsonValidationErrors('finish_date');
        $this->patchJson($item, ['status' => 'ongoing'])->assertOk()->assertJsonPath('data.finish_date', null);
        $this->postJson($base, $fields + ['status' => 'finished', 'finish_date' => '2026-11-01'])->assertCreated()
            ->assertJsonPath('data.finish_date', '2026-11-01');
    }

    public function test_upgrade_preserves_legacy_listing_images_and_audits_and_filters_private_data(): void
    {
        $migration = require database_path('migrations/2026_11_29_000003_separate_project_publication_content.php');
        $migration->down();
        $admin = User::factory()->create(['role' => 'admin']);
        $id = DB::table('projects')->insertGetId(['name' => 'Legacy', 'slug' => 'legacy', 'is_published' => true,
            'published_by' => $admin->id, 'published_at' => '2026-10-10 08:00:00', 'summary' => 'Existing listing',
            'address' => 'Internal only', 'city' => 'Dubai', 'description' => 'Original text', 'is_featured' => true, 'sort_order' => 4]);
        $project = Project::findOrFail($id);
        $cover = $project->profileImage()->create(['path' => 'projects/legacy.jpg', 'alt_text' => 'Existing cover']);
        $project->detailImages()->create(['path' => 'projects/gallery.jpg']);
        $project->systems()->create(['discipline' => 'HVAC', 'notes' => 'Staff only']);
        $project->progressImages()->create(['path' => 'private.jpg']);
        $project->progressImages()->create(['path' => 'approved.jpg', 'is_public' => true]);
        $deleted = Project::create(['name' => 'Deleted']);
        $deleted->delete();
        $migration->up();
        $this->getJson('/api/projects')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.name', 'Legacy');
        $this->getJson("/api/projects/$id")->assertOk()->assertJsonPath('data.description', 'Original text')
            ->assertJsonPath('data.summary', 'Existing listing')->assertJsonPath('data.city', 'Dubai')
            ->assertJsonPath('data.profile_image.id', $cover->id)->assertJsonPath('data.profile_image.path', 'projects/legacy.jpg')
            ->assertJsonPath('data.detail_images.0.path', 'projects/gallery.jpg')->assertJsonPath('data.systems.0.discipline', 'HVAC')
            ->assertJsonCount(1, 'data.public_progress_images')->assertJsonPath('data.public_progress_images.0.path', 'approved.jpg')
            ->assertJsonMissingPath('data.systems.0.notes')->assertJsonMissingPath('data.address')
            ->assertJsonMissingPath('data.created_by')->assertJsonMissingPath('data.published_by')->assertJsonMissingPath('data.updated_by')
            ->assertJsonPath('data.sort_order', 4)->assertJsonPath('data.is_featured', true);
        $this->assertDatabaseHas('projects', ['id' => $id, 'published_by' => $admin->id, 'published_at' => '2026-10-10 08:00:00']);
        $this->getJson("/api/projects/$deleted->id")->assertNotFound();
        $this->getJson("/api/operations/projects/$id/publish")->assertUnauthorized();
        $this->postJson("/api/operations/projects/$id/publish")->assertUnauthorized();
    }

    public function test_workspace_access_follows_the_configured_roles_and_account_status(): void
    {
        $project = Project::create(['name' => 'Internal']);
        $worker = User::factory()->create(['role' => 'technician']);
        $this->signIn($worker);
        config(['operationPortal.internal_project_roles' => ['admin']]);
        $this->getJson('/api/operations/projects')->assertForbidden();
        $this->getJson("/api/operations/projects/$project->id")->assertForbidden();
        config(['operationPortal.internal_project_roles' => ['admin', 'technician']]);
        $this->getJson("/api/operations/projects/$project->id")->assertOk();
        $worker->update(['status' => 'inactive']);
        $this->signIn($worker);
        $this->getJson('/api/operations/projects')->assertForbidden();
        $this->signIn(User::factory()->create(['role' => 'user']));
        $this->getJson('/api/operations/projects')->assertForbidden();
    }

    public function test_invalid_content_and_publication_metadata_cannot_be_written_through_content_routes(): void
    {
        $this->signIn(User::factory()->create(['role' => 'admin']));
        $base = '/api/operations/projects';
        $this->postJson($base, [])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->post($base, ['name' => 'Wrong form', 'cover' => UploadedFile::fake()->image('erp.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors('cover');
        $this->postJson($base, ['name' => 'Wrong form', 'slug' => 'slug', 'is_featured' => true, 'title' => 'Website'])
            ->assertUnprocessable()->assertJsonValidationErrors(['slug', 'is_featured', 'title']);
        $this->postJson($base, ['name' => 'Bad', 'is_published' => true])->assertUnprocessable()
            ->assertJsonValidationErrors('is_published');
        $this->assertDatabaseEmpty('projects');
        $id = $this->postJson($base, ['name' => 'Draft'])->assertCreated()->json('data.id');
        $this->patchJson("$base/$id", ['name' => 'Changed', 'published_by' => 123, 'created_by' => 1, 'sort_order' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors(['published_by', 'created_by', 'sort_order']);
        $this->assertDatabaseHas('projects', ['id' => $id, 'name' => 'Draft', 'is_published' => false]);
    }
}
