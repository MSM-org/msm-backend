<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitRfq;
use App\Http\Services\Rfqs\SubmitRfqService;
use App\Http\Traits\ApiResponse;
use App\Models\Rfq;
use App\Models\RfqAttachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RfqController extends Controller
{
    use ApiResponse;

    public function store(SubmitRfq $request, SubmitRfqService $submissions): JsonResponse
    {
        $rfq = $submissions->submit($request->safe()->except('attachments'), $request->file('attachments', []));

        return $this->successResponse(['id' => $rfq->id], 'Quotation received.', 201);
    }

    public function index(): JsonResponse
    {
        $rfqs = Rfq::latest()->orderByDesc('id')->paginate(25, [
            'id', 'full_name', 'company_name', 'project_name', 'service_key', 'service_label', 'reviewed_at', 'created_at',
        ]);

        return $this->successResponse($rfqs);
    }

    public function show(Rfq $rfq): JsonResponse
    {
        return $this->successResponse($rfq->load('attachments'));
    }

    public function review(Request $request, Rfq $rfq): JsonResponse
    {
        $request->validate(['reviewed' => ['required', 'boolean', 'accepted']]);
        Rfq::whereKey($rfq->id)->whereNull('reviewed_at')->update(['reviewed_at' => now()]);

        return $this->show($rfq->refresh());
    }

    public function download(Rfq $rfq, RfqAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
