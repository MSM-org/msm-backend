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
