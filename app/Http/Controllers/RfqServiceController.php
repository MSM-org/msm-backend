<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveRfqService;
use App\Http\Traits\ApiResponse;
use App\Models\RfqService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class RfqServiceController extends Controller
{
    use ApiResponse;

    public function publishedIndex(): JsonResponse
    {
        return $this->successResponse(RfqService::where('is_active', true)->ordered()->get(['key', 'label']));
    }

    public function index(): JsonResponse
    {
        return $this->successResponse(RfqService::ordered()->get());
    }

    public function store(SaveRfqService $request): JsonResponse
    {
        $service = RfqService::firstOrCreate(['key' => $request->validated('key')], $request->safe()->except('key'));
        if (! $service->wasRecentlyCreated) {
            throw ValidationException::withMessages(['key' => 'The key has already been taken.']);
        }

        return $this->successResponse($service->refresh(), 'Service created.', 201);
    }

    public function update(SaveRfqService $request, RfqService $service): JsonResponse
    {
        $service->update($request->validated());

        return $this->successResponse($service->refresh(), 'Service updated.');
    }
}
