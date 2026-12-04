<?php

namespace App\Http\Services\Rfqs;

use App\Models\Rfq;
use App\Models\RfqService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SubmitRfqService
{
    /**
     * @param array{fullName: string, companyName: string, email: string, mobileNumber: string,
     *     projectName: string, projectLocation: string, requiredService: string, expectedStartDate?: ?string,
     *     scopeDescription?: ?string, message?: ?string} $data
     * @param  list<UploadedFile>  $files
     */
    public function submit(array $data, array $files): Rfq
    {
        $directory = 'rfqs/'.Str::uuid();
        $disk = Storage::disk('local');

        try {
            return DB::transaction(function () use ($data, $files, $directory, $disk): Rfq {
                $service = RfqService::where('is_active', true)->sharedLock()->find($data['requiredService']);
                if ($service === null || $service->key !== $data['requiredService']) {
                    throw ValidationException::withMessages(['requiredService' => 'Please select an available service.']);
                }

                $rfq = Rfq::create([
                    'full_name' => $data['fullName'],
                    'company_name' => $data['companyName'],
                    'email' => $data['email'],
                    'mobile_number' => $data['mobileNumber'],
                    'project_name' => $data['projectName'],
                    'project_location' => $data['projectLocation'],
                    'service_key' => $service->key,
                    'service_label' => $service->label,
                    'expected_start_date' => $data['expectedStartDate'] ?? null,
                    'scope_description' => $data['scopeDescription'] ?? null,
                    'message' => $data['message'] ?? null,
                ]);

                foreach ($files as $file) {
                    $path = $disk->putFile($directory, $file, 'private');
                    if ($path === false) {
                        throw new RuntimeException('Unable to store the quotation attachment.');
                    }
                    $name = preg_replace('/[[:cntrl:]]/', '_', $file->getClientOriginalName());
                    $rfq->attachments()->create([
                        'name' => mb_substr($name, 0, 255), 'size' => $file->getSize(), 'path' => $path,
                    ]);
                }

                return $rfq;
            });
        } catch (Throwable $exception) {
            if ($files && ! $disk->deleteDirectory($directory)) {
                report(new RuntimeException("Unable to clean up quotation files in {$directory}."));
            }
            throw $exception;
        }
    }
}
