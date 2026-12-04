<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveDailySiteReport;
use App\Http\Requests\SubmitDailySiteReport;
use App\Http\Requests\UploadDailySiteReportFile;
use App\Http\Services\DailySiteReportService;
use App\Http\Traits\ApiResponse;
use App\Models\DailySiteReport;
use App\Models\DailySiteReportFile;
use App\Models\Project;
use App\Models\ProjectAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailySiteReportController extends Controller
{
    use ApiResponse;

    public function __construct(private DailySiteReportService $reports) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['status' => ['sometimes', 'in:draft,submitted,approved']]);
        $query = DailySiteReport::orderByDesc('id');
        if ($request->user()->can('create-site-reports')) {
            $query->where('technician_id', $request->user()->id);
        } elseif (! $request->user()->can('manage-site-reports')) {
            $query->whereIn('status', ['submitted', 'approved']);
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $this->successResponse($query->paginate(25)->withQueryString());
    }

    public function store(SaveDailySiteReport $request): JsonResponse
    {
        return $this->successResponse($this->reports->saveDraft($request->user(), $request->validated()), 'Draft created.', 201);
    }

    public function show(DailySiteReport $report): JsonResponse
    {
        return $this->successResponse($report->load('files'));
    }

    public function assignmentProjects(DailySiteReport $report): JsonResponse
    {
        $assigned = ProjectAssignment::open()->where('user_id', $report->technician_id)->select('project_id');

        return $this->successResponse(Project::whereIn('id', $assigned)->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'location', 'main_contractor_name']));
    }

    public function assignmentOptions(DailySiteReport $report): JsonResponse
    {
        $options = ProjectAssignment::forReportSelection()
            ->with(['project:id,name,location,main_contractor_name', 'user:id,name,user_name'])
            ->orderByDesc('id')->get(['id', 'project_id', 'user_id']);

        return $this->successResponse($options);
    }

    public function update(SaveDailySiteReport $request, DailySiteReport $report): JsonResponse
    {
        return $this->successResponse($this->reports->update($request->user(), $report, $request->validated()), 'Report saved.');
    }

    public function upload(UploadDailySiteReportFile $request, DailySiteReport $report): JsonResponse
    {
        return $this->successResponse($this->reports->upload($request->user(), $report, $request->validated('category'), $request->file('file')), 'File saved.', 201);
    }

    public function destroy(Request $request, DailySiteReport $report): Response
    {
        $this->reports->deleteDraft($request->user(), $report);

        return response()->noContent();
    }

    public function remove(Request $request, DailySiteReport $report, DailySiteReportFile $file): Response
    {
        $this->reports->remove($request->user(), $report, $file);

        return response()->noContent();
    }

    public function submit(SubmitDailySiteReport $request, DailySiteReport $report): JsonResponse
    {
        return $this->successResponse($this->reports->submit($request->user(), $report, $request->file('signature')), 'Report submitted.');
    }

    public function approve(Request $request, DailySiteReport $report): JsonResponse
    {
        return $this->successResponse($this->reports->approve($report, $request->user()), 'Report approved.');
    }

    public function file(DailySiteReport $report, DailySiteReportFile $file): StreamedResponse
    {
        return $this->privateFile($file->path, $file->original_name, $file->mime_type);
    }

    public function pdf(DailySiteReport $report): StreamedResponse
    {
        $path = $report->amended_pdf_path ?? $report->approved_pdf_path ?? $report->submitted_pdf_path;
        abort_unless($path, 409, 'Submit the report to generate its PDF.');

        return $this->privateFile($path, "Daily Site Report {$report->id}.pdf", 'application/pdf');
    }

    private function privateFile(string $path, string $name, string $mime): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $name, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'"]);
    }
}
