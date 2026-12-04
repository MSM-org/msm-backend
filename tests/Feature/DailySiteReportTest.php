<?php

namespace Tests\Feature;

use App\Http\Services\DailySiteReportPdf;
use App\Models\DailySiteReport;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class DailySiteReportTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/operations/site-reports';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['jwt.secret' => str_repeat('s', 64)]);
    }

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        $this->withCredentials()->withCookie(config('operationPortal.cookie'), auth('api')->login($user));
        Auth::forgetGuards();
    }

    private function assignedProject(User $technician): Project
    {
        $project = Project::create(['name' => 'Workshop extension', 'location' => 'Dubai', 'main_contractor_name' => 'Atlas Construction']);
        $project->assignedStaff()->attach($technician->id, ['assigned_at' => today()]);

        return $project;
    }

    private function reportWithRequiredFields(User $technician): string
    {
        $this->signIn($technician);
        $project = $this->assignedProject($technician);
        $id = $this->postJson(self::BASE, [
            'project_id' => $project->id,
            'representative_name' => 'Omar Hassan', 'representative_position' => 'Site engineer', 'declaration_confirmed' => true,
        ])->assertCreated()->json('data.id');
        $url = self::BASE.'/'.$id;
        $this->upload($url, 'signature', $this->signature())->assertCreated();

        return $url;
    }

    private function signature(): UploadedFile
    {
        $image = imagecreatetruecolor(300, 90);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $ink = imagecolorallocate($image, 21, 54, 85);
        imagesetthickness($image, 3);
        imageopenpolygon($image, [18, 65, 56, 20, 43, 59, 70, 32, 64, 53, 100, 40, 120, 50, 175, 44, 236, 49], $ink);
        ob_start();
        imagepng($image);

        return UploadedFile::fake()->createWithContent('signature.png', ob_get_clean());
    }

    private function upload(string $url, string $category, UploadedFile $file): TestResponse
    {
        return $this->post("$url/files", compact('category', 'file'), ['Accept' => 'application/json']);
    }

    public function test_a_technician_can_start_reports_only_for_their_own_open_project_assignments(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $colleague = User::factory()->create(['role' => 'technician']);
        $open = $this->assignedProject($technician);
        $closed = $this->assignedProject($technician);
        $closed->assignedStaff()->updateExistingPivot($technician->id, ['status' => 'closed']);
        $unassigned = Project::create(['name' => 'Future site']);
        $other = $this->assignedProject($colleague);
        $this->signIn($technician);
        $this->postJson(self::BASE, [])->assertUnprocessable()->assertJsonValidationErrors('project_id');
        foreach ([$closed->id, $other->id, $unassigned->id, null, 99999] as $unavailableProject) {
            $this->postJson(self::BASE, ['project_id' => $unavailableProject])
                ->assertUnprocessable()->assertJsonValidationErrors('project_id');
        }
        $this->assertDatabaseCount('daily_technical_reports', 0);
        $this->postJson(self::BASE, ['project_id' => $open->id])->assertCreated()
            ->assertJsonPath('data.technician_id', $technician->id)->assertJsonPath('data.project.id', $open->id);
    }

    public function test_management_can_move_a_report_to_another_open_assignment_without_changing_its_signature(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $url = $this->reportWithRequiredFields($technician);
        $originalId = $this->getJson($url)->assertOk()->json('data.project.id');
        $otherAssigned = $this->assignedProject($technician);
        $newProject = Project::create(['name' => 'New assignment site']);
        $assignments = '/api/operations/projects/assignments';
        $rows = $this->getJson($assignments)->assertOk()->json('data.data');
        $assignmentId = collect($rows)->firstWhere('project_id', $originalId)['id'];
        foreach ([$otherAssigned->id, $originalId, null] as $replacement) {
            $this->patchJson($url, ['project_id' => $replacement, 'representative_position' => 'Changed'])
                ->assertUnprocessable()->assertJsonValidationErrors('project_id');
        }
        $signatureUrl = $this->getJson($url)->json('data.files.0.view_url');
        $signature = $this->get($signatureUrl)->streamedContent();
        $manager = User::factory()->create(['role' => 'management']);
        $this->signIn($manager);
        $this->patchJson($url, ['project_id' => $newProject->id])->assertUnprocessable()->assertJsonValidationErrors('project_id');
        $this->patchJson("$assignments/$assignmentId", ['project_id' => $newProject->id])
            ->assertOk()->assertJsonPath('data.project_id', $newProject->id);
        $this->getJson("$url/assignment-projects")->assertOk()->assertJsonCount(2, 'data');
        $this->patchJson($url, ['project_id' => $otherAssigned->id])->assertOk()->assertJsonPath('data.project.id', $otherAssigned->id);
        $this->signIn($technician);
        $this->postJson(self::BASE, ['project_id' => $originalId])->assertUnprocessable()->assertJsonValidationErrors('project_id');
        $this->getJson($url)->assertOk()->assertJsonPath('data.project_id', $otherAssigned->id)
            ->assertJsonPath('data.representative_position', 'Site engineer');
        $this->patchJson($url, ['representative_phone' => '0501234567'])->assertOk()->assertJsonPath('data.project_id', $otherAssigned->id);
        $this->postJson("$url/submit")->assertOk()->assertJsonPath('data.project.id', $otherAssigned->id);
        $this->postJson(self::BASE, ['project_id' => $newProject->id])->assertCreated()->assertJsonPath('data.project.id', $newProject->id);
        $this->signIn($manager);
        $this->patchJson($url, ['project_id' => $newProject->id])->assertUnprocessable()->assertJsonValidationErrors('project_location');
        $newProject->update(['location' => 'Dubai', 'main_contractor_name' => 'Atlas']);
        $this->patchJson($url, ['project_id' => $newProject->id])->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->postJson("$url/approve")->assertOk();
        $this->signIn(User::factory()->create(['role' => 'admin']));
        $this->patchJson($url, ['project_id' => $otherAssigned->id])->assertOk()->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.project.id', $otherAssigned->id);
        $replacement = User::factory()->create(['role' => 'technician']);
        $destination = $this->assignedProject($replacement);
        $options = $this->getJson("$url/assignment-options")->assertOk()->json('data');
        $choice = collect($options)->firstWhere('user_id', $replacement->id);
        $this->patchJson($url, ['assignment_id' => $choice['id'], 'assignment_user_id' => $technician->id])
            ->assertUnprocessable()->assertJsonValidationErrors('assignment_id');
        $this->patchJson($url, ['assignment_id' => $choice['id'], 'assignment_user_id' => $replacement->id, 'project_id' => $destination->id])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.technician.id', $replacement->id)
            ->assertJsonPath('data.project.id', $destination->id);
        $this->signIn($technician);
        $this->getJson($url)->assertForbidden();
        $this->signIn($replacement);
        $this->assertSame($signature, $this->get($signatureUrl)->assertOk()->streamedContent());
    }

    public function test_partial_draft_reopens_and_submits_with_only_a_signature_and_approves_once(): void
    {
        $this->freezeTime();
        $technician = User::factory()->create(['role' => 'technician', 'name' => 'Amina Salem']);
        $approver = User::factory()->create(['role' => 'supervisor', 'name' => 'Mona Ali']);
        $project = $this->assignedProject($technician);
        $this->signIn($technician);
        $draft = $this->postJson(self::BASE, ['project_id' => $project->id])->assertCreated()->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.project.id', $project->id)
            ->assertJsonPath('data.technician_name', $technician->name)->assertJsonPath('data.employee_id', $technician->id)
            ->assertJsonMissingPath('data.consultant')->assertJsonMissingPath('data.site_zone')
            ->assertJsonPath('data.pdf_url', null)->json('data');
        $url = self::BASE.'/'.$draft['id'];
        $this->postJson("$url/submit")->assertUnprocessable()->assertJsonValidationErrors([
            'representative_name', 'representative_position', 'signature', 'declaration_confirmed',
        ]);
        $this->getJson("$url/pdf")->assertConflict();
        $this->travel(1)->hours();
        $this->patchJson($url, ['representative_name' => 'Omar Hassan',
            'representative_position' => 'Foreman', 'declaration_confirmed' => true])->assertOk();
        $project->update(['name' => 'Workshop renovation', 'location' => null]);
        $technician->update(['name' => 'Amina S.']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.created_at', $draft['created_at'])
            ->assertJsonPath('data.project.name', 'Workshop renovation')->assertJsonPath('data.project_name', 'Workshop renovation')
            ->assertJsonPath('data.technician.name', 'Amina S.')->assertJsonPath('data.project_location', null)
            ->assertJsonMissingPath('data.technician.email')->assertJsonPath('data.files', []);
        $this->patchJson($url, ['project_name' => 'Local override'])->assertUnprocessable()->assertJsonValidationErrors('project_name');
        $this->postJson("$url/submit")->assertUnprocessable()->assertJsonValidationErrors('project_location');
        $project->update(['location' => 'Dubai']);
        $this->upload($url, 'signature', $this->signature())->assertCreated();
        $this->postJson("$url/submit")->assertOk()->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.pdf_url', "$url/pdf")->assertJsonCount(1, 'data.files');
        $submitted = $this->get("$url/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->streamedContent();
        $this->assertStringStartsWith('%PDF-', $submitted);
        $this->assertStringContainsString('/Subtype /Image', $submitted);
        $this->postJson("$url/submit")->assertOk();
        $this->patchJson($url, ['representative_position' => 'Changed'])->assertConflict();
        $this->postJson("$url/approve")->assertForbidden();
        $this->signIn($approver);
        $this->getJson(self::BASE.'?status=submitted')->assertOk()->assertJsonPath('data.total', 1);
        $approved = $this->postJson("$url/approve")->assertOk()->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.approver.name', $approver->name)
            ->assertJsonPath('data.approver_name', $approver->name)->json('data.approved_at');
        $this->assertNotNull($approved);
        $this->travel(1)->hours();
        $this->postJson("$url/approve")->assertOk()->assertJsonPath('data.approved_at', $approved);
        $this->signIn($technician);
        $this->getJson($url)->assertOk()->assertJsonPath('data.approved_by', $approver->id);
        $pdf = $this->get("$url/pdf")->assertOk()->streamedContent();
        $this->assertNotSame($submitted, $pdf);
        $this->assertStringContainsString('/Subtype /Image', $pdf);
        $this->assertCount(3, Storage::disk('local')->allFiles('site-reports'));
    }

    public function test_report_and_file_access_and_draft_transitions_are_scoped(): void
    {
        $this->getJson(self::BASE)->assertUnauthorized();
        $first = User::factory()->create(['role' => 'technician']);
        $second = User::factory()->create(['role' => 'technician']);
        $url = $this->reportWithRequiredFields($first);
        $file = $this->getJson($url)->json('data.files.0');
        $other = self::BASE.'/'.$this->postJson(self::BASE, ['project_id' => $this->assignedProject($first)->id])->assertCreated()->json('data.id');
        $this->getJson("$other/files/".$file['id'])->assertNotFound();
        $this->deleteJson("$other/files/".$file['id'])->assertNotFound();
        $this->postJson(self::BASE, ['status' => 'approved', 'employee_id' => 42])->assertUnprocessable();
        $this->signIn($second);
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson($url)->assertForbidden();
        $this->patchJson($url, ['representative_position' => 'Engineer'])->assertForbidden();
        $this->getJson($file['view_url'])->assertForbidden();
        $this->postJson("$url/submit")->assertForbidden();
        $this->signIn(User::factory()->create(['role' => 'management']));
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('data.total', 2);
        $this->getJson($url)->assertOk();
        $this->get($file['view_url'])->assertOk();
        $this->patchJson($url, ['representative_position' => 'Site engineer'])->assertOk();
        $this->deleteJson($file['view_url'])->assertForbidden();
        $this->upload($url, 'signature', $this->signature())->assertForbidden();
        $this->postJson("$url/approve")->assertConflict();
        $this->signIn($first);
        $this->postJson("$url/submit")->assertOk();
        $this->deleteJson($file['view_url'])->assertConflict();
        $this->signIn($second);
        $this->getJson("$url/pdf")->assertForbidden();
        $this->signIn(User::factory()->create(['role' => 'store_keeper']));
        $this->getJson(self::BASE)->assertForbidden();
        $this->postJson("$url/approve")->assertForbidden();
    }

    public function test_file_limits_types_signature_replacement_and_removal(): void
    {
        $url = $this->reportWithRequiredFields(User::factory()->create(['role' => 'technician']));
        $id = $this->getJson($url)->json('data.files.0.id');
        $this->upload($url, 'signature', UploadedFile::fake()->image('new.jpg')->size(5120))
            ->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertCount(1, Storage::disk('local')->allFiles('site-reports'));
        $this->upload($url, 'signature', UploadedFile::fake()->image('large.png')->size(5121))->assertUnprocessable();
        $this->upload($url, 'signature', UploadedFile::fake()->createWithContent('sig.pdf', "%PDF-1.4\n"))->assertUnprocessable();
        $text = UploadedFile::fake()->createWithContent('plain.txt', 'plain text');
        $this->upload($url, 'worksheet', new UploadedFile($text->getPathname(), 'fake.jpg', 'image/jpeg', null, true))
            ->assertUnprocessable();
        $this->upload($url, 'site_photo', UploadedFile::fake()->image('big.jpeg')->size(10241))->assertUnprocessable();
        $this->upload($url, 'site_photo', UploadedFile::fake()->image('site.jpeg')->size(10240))->assertCreated();
        $worksheet = $this->upload($url, 'worksheet', UploadedFile::fake()->createWithContent('sheet.pdf', "%PDF-1.4\n"))
            ->assertCreated()->json('data.view_url');
        $this->get($worksheet)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->deleteJson($worksheet)->assertNoContent();
        $this->getJson($worksheet)->assertNotFound();
        $this->deleteJson("$url/files/$id")->assertNoContent();
        $this->postJson("$url/submit")->assertUnprocessable()->assertJsonValidationErrors('signature');
    }

    public function test_only_the_owner_can_delete_a_draft_with_its_files(): void
    {
        $owner = User::factory()->create(['role' => 'technician']);
        $reviewer = User::factory()->create(['role' => 'supervisor']);
        $draft = $this->reportWithRequiredFields($owner);
        $this->upload($draft, 'worksheet', UploadedFile::fake()->createWithContent('sheet.pdf', "%PDF-1.4\n"))->assertCreated();
        $other = $this->reportWithRequiredFields($owner);
        $signature = $this->getJson($draft)->json('data.files.0.view_url');
        $this->signIn(User::factory()->create(['role' => 'technician']));
        $this->deleteJson($draft)->assertForbidden();
        $this->signIn($reviewer);
        $this->deleteJson($draft)->assertForbidden();
        $this->signIn($owner);
        $this->deleteJson($draft)->assertNoContent();
        $this->getJson($draft)->assertNotFound();
        $this->getJson($signature)->assertNotFound();
        $this->assertDatabaseCount('daily_site_report_files', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('site-reports'));
        $this->postJson("$other/submit")->assertOk();
        $this->deleteJson($other)->assertConflict();
        $this->signIn($reviewer);
        $this->postJson("$other/approve")->assertOk();
        $this->signIn($owner);
        $this->deleteJson($other)->assertConflict();
        $this->getJson($other)->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_handwritten_submission_validates_both_fields_and_keeps_the_exact_private_png(): void
    {
        $technician = User::factory()->create(['role' => 'technician']);
        $reviewer = User::factory()->create(['role' => 'supervisor']);
        $url = $this->reportWithRequiredFields($technician);
        $this->patchJson($url, ['declaration_confirmed' => false])->assertOk();
        $old = $this->getJson($url)->json('data.files.0');
        $disk = Storage::disk('local');
        $previousFiles = $disk->allFiles('site-reports');
        $headers = ['Accept' => 'application/json'];
        $drawing = $this->signature();
        $bytes = file_get_contents($drawing->getPathname());
        $this->post("$url/submit", ['signature' => $drawing], $headers)->assertUnprocessable()->assertJsonValidationErrors('declaration_confirmed');
        $this->post("$url/submit", ['declaration_confirmed' => '1'], $headers)->assertUnprocessable()->assertJsonValidationErrors('signature');
        $this->post("$url/submit", ['signature' => $drawing, 'declaration_confirmed' => '0'], $headers)->assertUnprocessable()->assertJsonValidationErrors('declaration_confirmed');
        $this->post("$url/submit", ['signature' => $this->signature()->size(5121), 'declaration_confirmed' => '1'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('signature');
        $this->post("$url/submit", ['signature' => UploadedFile::fake()->image('blank.png'), 'declaration_confirmed' => '1'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('signature');
        $this->getJson($url)->assertJsonPath('data.status', 'draft')->assertJsonPath('data.declaration_confirmed', false)
            ->assertJsonPath('data.files.0.id', $old['id']);
        $this->assertSame($previousFiles, $disk->allFiles('site-reports'));

        $payload = ['signature' => $drawing, 'declaration_confirmed' => '1'];
        $this->post("$url/submit", $payload, $headers)->assertOk()->assertJsonPath('data.declaration_confirmed', true)
            ->assertJsonPath('data.status', 'submitted')->assertJsonCount(1, 'data.files');
        $fileUrl = $this->getJson($url)->assertOk()->json('data.files.0.view_url');
        $this->assertSame($bytes, $this->get($fileUrl)->assertOk()->assertHeader('Content-Type', 'image/png')->streamedContent());
        $this->assertCount(2, $disk->allFiles('site-reports'));
        $this->signIn($reviewer);
        $this->assertSame($bytes, $this->get($fileUrl)->assertOk()->streamedContent());
        $this->post("$url/submit", $payload, $headers)->assertForbidden();
        $this->deleteJson($fileUrl)->assertForbidden();
    }

    public function test_failed_generation_rolls_back_the_transition_and_allows_retry(): void
    {
        $url = $this->reportWithRequiredFields(User::factory()->create(['role' => 'technician']));
        $renderer = new DailySiteReportPdf;
        $attempt = 0;
        $this->mock(DailySiteReportPdf::class)->shouldReceive('render')->times(3)
            ->andReturnUsing(function (DailySiteReport $report) use ($renderer, &$attempt): string {
                if (++$attempt !== 2) {
                    throw new RuntimeException('Renderer unavailable');
                }

                return $renderer->render($report);
            });
        $this->postJson("$url/submit")->assertServerError();
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.pdf_url', null);
        $this->postJson("$url/submit")->assertOk();
        $this->signIn(User::factory()->create(['role' => 'admin']));
        $this->postJson("$url/approve")->assertServerError();
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.approved_at', null);
        $this->get("$url/pdf")->assertOk();
    }

    public function test_pdf_includes_signature_and_first_four_finished_images_only(): void
    {
        $url = $this->reportWithRequiredFields(User::factory()->create(['role' => 'technician', 'name' => 'Amina Salem']));
        $this->upload($url, 'finished_work_photo', UploadedFile::fake()->createWithContent('drawing.pdf', "%PDF-1.4\n"))->assertCreated();
        $images = [];
        for ($number = 1; $number <= 5; $number++) {
            $image = imagecreatetruecolor(240, 140);
            imagefill($image, 0, 0, imagecolorallocate($image, 20 * $number, 75, 110));
            imagestring($image, 5, 45, 60, "Finished photo $number", imagecolorallocate($image, 255, 255, 255));
            ob_start();
            imagejpeg($image);
            $bytes = ob_get_clean();
            $images[] = $bytes;
            $this->upload($url, 'finished_work_photo', UploadedFile::fake()->createWithContent("photo-$number.jpg", $bytes))->assertCreated();
        }
        $this->postJson("$url/submit")->assertOk();
        $report = DailySiteReport::firstOrFail();
        $report->project->update(['name' => 'Renamed after submission']);
        $this->signIn(User::factory()->create(['role' => 'management', 'name' => 'Mona Ali']));
        $this->postJson("$url/approve")->assertOk()->assertJsonPath('data.project.name', 'Renamed after submission');
        $pdf = $this->get("$url/pdf")->assertOk()->streamedContent();
        $this->assertSame(5, substr_count($pdf, '/Subtype /Image'));
        $this->assertStringNotContainsString(array_pop($images), $pdf);
        foreach ($images as $bytes) {
            $this->assertStringContainsString($bytes, $pdf);
        }
        $this->assertSame('approved', DailySiteReport::firstOrFail()->status);
    }
}
