<?php

namespace Tests\Feature;

use App\Http\Services\Auth\LoginChallengeService;
use App\Http\Services\Auth\LoginDecryptor;
use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaffApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['jwt.secret' => str_repeat('s', 64)]);
        Storage::fake('local');
    }

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        $this->withCredentials()->withCookie(config('operationPortal.cookie'), auth('api')->login($user));
        Auth::forgetGuards();
    }

    private function staffData(): array
    {
        return [
            'name' => 'Site technician', 'user_name' => 'site-tech', 'email' => 'tech@example.test',
            'role' => 'technician', 'password' => 'example-password', 'password_confirmation' => 'example-password',
        ];
    }

    private function documentData(): array
    {
        return [
            'name' => 'Site permit', 'type' => 'permit', 'issue_date' => '2026-01-01', 'expiry_date' => '2026-12-31',
            'file' => UploadedFile::fake()->createWithContent('permit.pdf', "%PDF-1.4\nPermit"),
        ];
    }

    public function test_admin_can_manage_staff_and_audit_changes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->signIn($admin);
        $id = $this->postJson('/api/staff', $this->staffData())->assertCreated()
            ->assertJsonPath('data.added_by', $admin->id)->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.documents', [])->assertJsonMissingPath('data.password')->json('data.id');
        $this->assertTrue(Hash::check('example-password', User::findOrFail($id)->password));
        $this->postJson('/api/staff', $this->staffData())->assertUnprocessable()->assertJsonValidationErrors(['user_name', 'email']);
        $this->getJson('/api/staff')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $id);
        $this->patchJson("/api/staff/{$id}", ['email' => 'tech@example.test', 'name' => 'Updated', 'status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.name', 'Updated')->assertJsonPath('data.status', 'inactive');
        $this->assertDatabaseHas('user_updates', ['user_id' => $id, 'updated_by' => $admin->id]);
        $this->deleteJson("/api/staff/{$id}")->assertNoContent();
        $this->getJson("/api/staff/{$id}")->assertNotFound();
    }

    public function test_profiles_include_private_documents_and_replacements_and_deletes_remove_files(): void
    {
        $manager = User::factory()->create(['role' => 'management']);
        $staff = User::factory()->create(['role' => 'technician']);
        $this->signIn($manager);
        $base = "/api/staff/{$staff->id}/documents";
        $created = $this->post($base, $this->documentData())->assertCreated()->assertJsonPath('data.added_by', $manager->id)
            ->assertJsonMissingPath('data.path')->json('data');
        $path = UserDocument::findOrFail($created['id'])->path;
        $endpoint = $base.'/'.$created['id'];
        $this->patchJson($endpoint, ['issue_date' => '2027-01-01'])->assertUnprocessable()->assertJsonValidationErrors('expiry_date');
        $this->patchJson($endpoint, ['name' => 'Updated permit'])->assertOk()->assertJsonPath('data.updated_by', $manager->id);
        Storage::disk('local')->assertExists($path);
        $this->post($endpoint, ['_method' => 'PATCH', 'file' => UploadedFile::fake()->createWithContent('new.pdf', "%PDF-1.4\nUpdated")])
            ->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->signIn($staff);
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.id', $staff->id)
            ->assertJsonPath('data.documents.0.name', 'Updated permit')->assertJsonPath('data.documents.0.view_url', $created['view_url']);
        $file = $this->get($created['view_url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame("%PDF-1.4\nUpdated", $file->streamedContent());
        $this->deleteJson($endpoint)->assertForbidden();
        $this->signIn($manager);
        $this->deleteJson($endpoint)->assertNoContent();
        $this->get($created['view_url'])->assertNotFound();
        $this->post($base, $this->documentData())->assertCreated();
        $this->deleteJson("/api/staff/{$staff->id}")->assertNoContent();
        $this->assertDatabaseEmpty('user_documents');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_permissions_and_document_binding_cover_other_people_and_roles(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $manager = User::factory()->create(['role' => 'management']);
        $worker = User::factory()->create(['role' => 'store_keeper']);
        $other = User::factory()->create(['role' => 'staff']);
        $this->getJson('/api/profile')->assertUnauthorized();
        $this->signIn($manager);
        $this->getJson('/api/staff')->assertOk()->assertJsonCount(2, 'data.data');
        $this->postJson('/api/staff', ['role' => 'management'] + $this->staffData())->assertForbidden();
        $this->patchJson("/api/staff/{$worker->id}", ['role' => 'management'])->assertForbidden();
        $this->deleteJson("/api/staff/{$admin->id}")->assertForbidden();
        $this->deleteJson("/api/staff/{$manager->id}")->assertForbidden();
        $document = $this->post("/api/staff/{$worker->id}/documents", $this->documentData())->assertCreated()->json('data');
        $wrongParent = "/api/staff/{$other->id}/documents/".$document['id'];
        $this->get($wrongParent.'/file')->assertNotFound();
        $this->deleteJson($wrongParent)->assertNotFound();
        $this->signIn($other);
        $this->getJson('/api/staff')->assertForbidden();
        $this->postJson('/api/staff', $this->staffData())->assertForbidden();
        $this->getJson("/api/staff/{$worker->id}")->assertForbidden();
        $this->get($document['view_url'])->assertForbidden();
        $other->update(['status' => 'inactive']);
        $this->signIn($other);
        $this->getJson('/api/profile')->assertForbidden();
    }

    public function test_specialist_can_sign_in_through_the_operations_login(): void
    {
        $staff = User::factory()->create(['role' => 'hse_engineer']);
        $this->mock(LoginDecryptor::class)->shouldReceive('decrypt')->once()->andReturn([
            'user_name' => $staff->user_name, 'password' => 'password', 'challenge' => str_repeat('a', 64),
        ]);
        $this->mock(LoginChallengeService::class)->shouldReceive('consume')->once()->andReturn(true);
        $this->postJson('/api/operations/login', ['jwe' => 'a.b.c.d.e'])->assertOk()
            ->assertJsonPath('user.role', 'hse_engineer')->assertCookie(config('operationPortal.cookie'));
    }

    public function test_admin_can_create_management_and_invalid_inputs_leave_existing_data_intact(): void
    {
        $this->signIn(User::factory()->create(['role' => 'admin']));
        $id = $this->postJson('/api/staff', ['role' => 'management'] + $this->staffData())
            ->assertCreated()->assertJsonPath('data.role', 'management')->json('data.id');
        $this->patchJson("/api/staff/{$id}", ['role' => 'admin', 'password' => 'unconfirmed'])
            ->assertUnprocessable()->assertJsonValidationErrors(['role', 'password']);
        $this->assertDatabaseHas('users', ['id' => $id, 'role' => 'management']);
        $endpoint = "/api/staff/{$id}/documents";
        $doc = $this->post($endpoint, $this->documentData())->assertCreated()->json('data.id');
        $path = UserDocument::findOrFail($doc)->path;
        $this->post($endpoint.'/'.$doc, [
            '_method' => 'PATCH', 'file' => UploadedFile::fake()->createWithContent('permit.txt', 'Plain text'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseHas('user_documents', ['id' => $doc, 'path' => $path]);
        $this->assertSame([$path], Storage::disk('local')->allFiles());
    }
}
