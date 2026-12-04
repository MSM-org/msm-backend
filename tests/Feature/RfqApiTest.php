<?php

namespace Tests\Feature;

use App\Models\Rfq;
use App\Models\RfqAttachment;
use App\Models\User;
use Database\Seeders\RfqServiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class RfqApiTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = '/api/operations/settings/rfq-services';

    private const INBOX = '/api/operations/rfqs';

    protected function setUp(): void
    {
        parent::setUp();
        config(['jwt.secret' => str_repeat('s', 64)]);
        Storage::fake('local');
        $this->seed(RfqServiceSeeder::class);
    }

    private function signIn(string $role, string $status = 'active'): void
    {
        Auth::forgetGuards();
        $user = User::factory()->create(['role' => $role, 'status' => $status]);
        $this->withCredentials()->withCookie(config('operationPortal.cookie'), auth('api')->login($user));
        Auth::forgetGuards();
    }

    private function form(): array
    {
        return [
            'fullName' => 'Mona Ali', 'companyName' => 'Example Co', 'email' => 'mona@example.test',
            'mobileNumber' => '0020 010 1234', 'projectName' => 'Workshop', 'projectLocation' => 'Cairo',
            'requiredService' => 'hvac-ventilation',
        ];
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".$name);
    }

    public function test_guest_submission_uses_the_session_csrf_token_and_staff_share_one_review(): void
    {
        // Exercise the production CSRF middleware path, including session cookies, inside the feature test.
        $this->app->instance('env', 'local');
        $this->getJson('/api/rfq-services')->assertOk()->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0', ['key' => 'hvac-ventilation', 'label' => 'HVAC & Ventilation'])
            ->assertJsonPath('data.1.key', 'plumbing-sanitary')->assertJsonPath('data.2.key', 'electrical-works')
            ->assertJsonPath('data.3.key', 'technical-finishing');
        $this->postJson('/api/rfqs', $this->form())->assertStatus(419);
        $csrf = $this->getJson('/api/auth/csrf')->assertOk();
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $csrf->getCookie($cookie)->getValue())
            ->withHeader('X-CSRF-TOKEN', $csrf->json('csrf_token'));
        $id = $this->post('/api/rfqs', $this->form() + [
            'expectedStartDate' => '2027-02-01', 'message' => 'Please call before visiting.',
            'scopeDescription' => 'Install an exhaust fan.', 'attachments' => [$this->pdf('plan.pdf'), $this->pdf('brief.pdf')],
        ])->assertCreated()->assertJsonPath('message', 'Quotation received.')->json('data.id');
        $this->assertCount(2, Storage::disk('local')->allFiles());
        $this->signIn('admin');
        $this->patchJson(self::SETTINGS.'/hvac-ventilation', ['label' => 'Cooling'])->assertOk();
        $second = $this->post('/api/rfqs', $this->form())->assertCreated()->json('data.id');
        $this->signIn('management');
        $this->getJson(self::INBOX)->assertOk()->assertJsonPath('data.data.0.id', $second)
            ->assertJsonPath('data.data.0.service_label', 'Cooling')->assertJsonPath('data.data.1.id', $id)
            ->assertJsonPath('data.data.1.service_label', 'HVAC & Ventilation')->assertJsonPath('data.per_page', 25)
            ->assertJsonMissingPath('data.data.1.message');
        $endpoint = self::INBOX.'/'.$id;
        $details = $this->getJson($endpoint)->assertOk()->assertJsonPath('data.message', 'Please call before visiting.')
            ->assertJsonPath('data.scope_description', 'Install an exhaust fan.')->assertJsonPath('data.mobile_number', '0020 010 1234')
            ->assertJsonPath('data.expected_start_date', '2027-02-01')->assertJsonPath('data.service_label', 'HVAC & Ventilation')
            ->assertJsonPath('data.reviewed_at', null)->assertJsonCount(2, 'data.attachments')
            ->assertJsonMissingPath('data.attachments.0.path');
        $attachment = $details->json('data.attachments.0');
        $download = $this->get($attachment['download_url'])->assertDownload('plan.pdf');
        $this->assertSame("%PDF-1.4\nplan.pdf", $download->streamedContent());
        $this->get(self::INBOX.'/'.$second.'/attachments/'.$attachment['id'])->assertNotFound();
        $this->withHeader('X-CSRF-TOKEN', 'invalid')->patchJson($endpoint, ['reviewed' => true])->assertStatus(419);
        $this->withHeader('X-CSRF-TOKEN', $csrf->json('csrf_token'));
        $reviewedAt = $this->patchJson($endpoint, ['reviewed' => true])->assertOk()->json('data.reviewed_at');
        $this->assertNotNull($reviewedAt);
        $this->travel(1)->minute();
        $this->signIn('supervisor');
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.reviewed_at', $reviewedAt);
        $this->patchJson($endpoint, ['reviewed' => true])->assertOk()->assertJsonPath('data.reviewed_at', $reviewedAt);
        $this->patchJson($endpoint, ['reviewed' => false])->assertUnprocessable()->assertJsonValidationErrors('reviewed');
    }

    public function test_admin_edits_survive_reseeding_and_unavailable_keys_are_rejected(): void
    {
        $this->signIn('admin');
        $this->getJson('/api/user')->assertOk()->assertJsonPath('can_edit_rfq_services', true);
        $custom = ['key' => 'fire-alarm', 'label' => 'Fire alarms', 'sort_order' => 1];
        $this->postJson(self::SETTINGS, $custom)->assertCreated()->assertJsonPath('data.is_active', true);
        $this->postJson(self::SETTINGS, $custom)->assertUnprocessable()->assertJsonValidationErrors('key');
        $this->patchJson(self::SETTINGS.'/fire-alarm', ['key' => 'renamed'])->assertUnprocessable()->assertJsonValidationErrors('key');
        $endpoint = self::SETTINGS.'/hvac-ventilation';
        $this->getJson('/api/rfq-services')->assertJsonPath('data.0.key', 'fire-alarm');
        $this->patchJson($endpoint, ['label' => 'HVAC', 'sort_order' => 0, 'is_active' => false])->assertOk();
        $this->seed(RfqServiceSeeder::class);
        $this->getJson(self::SETTINGS)->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.0.label', 'HVAC')
            ->assertJsonPath('data.0.is_active', false)->assertJsonPath('data.0.sort_order', 0)->assertJsonPath('data.1.key', 'fire-alarm');
        $this->getJson('/api/rfq-services')->assertOk()->assertJsonCount(4, 'data')->assertJsonMissing(['key' => 'hvac-ventilation']);
        foreach (['hvac-ventilation', 'unknown', 'HVAC-VENTILATION'] as $key) {
            $this->post('/api/rfqs', ['requiredService' => $key] + $this->form())
                ->assertUnprocessable()->assertJsonValidationErrors('requiredService');
        }
        $this->assertDatabaseEmpty('rfqs');
        $this->patchJson($endpoint, ['is_active' => true])->assertOk();
        $this->getJson('/api/rfq-services')->assertJsonPath('data.0.label', 'HVAC');
        $this->post('/api/rfqs', ['requiredService' => 'fire-alarm'] + $this->form())->assertCreated();
    }

    public function test_inbox_and_settings_enforce_separate_permissions_including_downloads(): void
    {
        $id = $this->post('/api/rfqs', $this->form() + ['attachments' => [$this->pdf('plan.pdf')]])->assertCreated()->json('data.id');
        $detail = self::INBOX.'/'.$id;
        $download = $detail.'/attachments/'.RfqAttachment::sole()->id;
        $this->getJson(self::INBOX)->assertUnauthorized();
        $this->get($download)->assertUnauthorized();
        $this->getJson(self::SETTINGS)->assertUnauthorized();

        foreach (['admin', 'management', 'supervisor', 'technician', 'staff', 'hse_engineer', 'store_keeper'] as $role) {
            $this->signIn($role);
            $inboxStatus = in_array($role, ['admin', 'management', 'supervisor'], true) ? 200 : 403;
            $this->getJson(self::INBOX)->assertStatus($inboxStatus);
            $this->getJson($detail)->assertStatus($inboxStatus);
            $this->get($download)->assertStatus($inboxStatus);
            $this->patchJson($detail, ['reviewed' => true])->assertStatus($inboxStatus);
            $this->getJson('/api/user')->assertJsonPath('can_edit_rfq_services', $role === 'admin');
            if ($role !== 'admin') {
                $this->getJson(self::SETTINGS)->assertForbidden();
                $this->postJson(self::SETTINGS)->assertForbidden();
                $this->patchJson(self::SETTINGS.'/electrical-works')->assertForbidden();
            }
        }
        config(['operationPortal.rfq_service_editor_roles' => ['technician']]);
        $this->signIn('technician');
        $this->getJson('/api/user')->assertJsonPath('can_edit_rfq_services', true);
        $this->patchJson(self::SETTINGS.'/electrical-works', ['sort_order' => 0])->assertOk();
        $this->getJson(self::INBOX)->assertForbidden();
        $this->signIn('admin');
        $this->getJson(self::SETTINGS)->assertForbidden();
        $this->getJson(self::INBOX)->assertOk();
        config(['operationPortal.rfq_service_editor_roles' => ['admin']]);
        $this->signIn('admin', 'inactive');
        $this->getJson(self::INBOX)->assertForbidden();
        $this->get($download)->assertForbidden();
        $this->patchJson($detail, ['reviewed' => true])->assertForbidden();
        $this->patchJson(self::SETTINGS.'/electrical-works', ['is_active' => true])->assertForbidden();
    }

    public function test_invalid_form_fields_and_attachments_leave_no_submission(): void
    {
        $this->postJson('/api/rfqs')->assertUnprocessable()->assertJsonValidationErrors(array_keys($this->form()));
        $files = [$this->pdf('a.pdf'), $this->pdf('b.pdf'), $this->pdf('c.pdf'), $this->pdf('d.pdf')];
        $this->post('/api/rfqs', ['expectedStartDate' => '2027-02-30', 'email' => 'invalid', 'mobileNumber' => 123,
            'attachments' => $files] + $this->form())->assertUnprocessable()
            ->assertJsonValidationErrors(['expectedStartDate', 'email', 'mobileNumber', 'attachments']);
        $this->post('/api/rfqs', $this->form() + ['attachments' => [
            new UploadedFile(__FILE__, 'invalid.pdf', 'application/pdf', null, true), $this->pdf('large.pdf')->size(5121),
            $this->pdf('brief.exe'),
        ]])->assertUnprocessable()->assertJsonValidationErrors(['attachments.0', 'attachments.1', 'attachments.2']);
        $this->assertDatabaseEmpty('rfqs');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_failure_storing_second_file_rolls_back_database_and_removes_private_files(): void
    {
        $disk = Storage::disk('local');
        $failingDisk = Mockery::mock($disk);
        $failingDisk->shouldReceive('putFile')->once()->ordered()->andReturnUsing($disk->putFile(...));
        $failingDisk->shouldReceive('putFile')->once()->ordered()->andReturn(false);
        Storage::set('local', $failingDisk);
        $this->post('/api/rfqs', $this->form() + ['attachments' => [$this->pdf('first.pdf'), $this->pdf('second.pdf')]])
            ->assertInternalServerError();
        $this->assertDatabaseEmpty('rfqs');
        $this->assertDatabaseEmpty('rfq_attachments');
        $this->assertSame([], $disk->allFiles());
    }

    public function test_submission_limit_applies_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/api/rfqs', $this->form())->assertCreated();
        }
        $this->post('/api/rfqs', $this->form())->assertTooManyRequests()->assertHeader('Retry-After');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->post('/api/rfqs', $this->form())->assertCreated();
        $this->assertDatabaseCount('rfqs', 6);
    }

    public function test_inbox_paginates_with_stable_order_for_simultaneous_submissions(): void
    {
        $id = $this->post('/api/rfqs', $this->form())->assertCreated()->json('data.id');
        $rfq = Rfq::findOrFail($id);
        $this->travelTo($rfq->created_at);
        for ($i = 0; $i < 25; $i++) {
            $rfq->replicate()->save();
        }
        $this->signIn('supervisor');
        $this->getJson(self::INBOX)->assertOk()->assertJsonPath('data.total', 26)->assertJsonPath('data.last_page', 2)
            ->assertJsonCount(25, 'data.data')->assertJsonPath('data.data.0.id', Rfq::max('id'));
        $this->getJson(self::INBOX.'?page=2')->assertOk()->assertJsonPath('data.current_page', 2)
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $id);
    }
}
