<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UploadBatch;
use App\Services\BatchDefaultsApplicator;
use App\Services\PhotoUploader;
use App\Support\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

class UploadController extends Controller
{
    public function limits(): JsonResponse
    {
        Gate::authorize('upload-photos');

        return response()->json([
            'data' => [
                'allowed_types' => ['JPEG', 'PNG', 'HEIC', 'TIFF', 'WebP'],
                'allowed_extensions' => UploadLimits::allowedExtensions(),
                'max_kilobytes' => UploadLimits::maxKilobytes(),
                'max_bytes' => UploadLimits::maxBytes(),
                'message' => UploadLimits::rejectionMessage(),
            ],
        ]);
    }

    public function storeBatch(Request $request, BatchDefaultsApplicator $defaults): JsonResponse
    {
        Gate::authorize('upload-photos');

        $validated = $defaults->validate($request->user(), $request->all());

        $batch = UploadBatch::query()->create([
            'user_id' => $request->user()->id,
            'defaults' => $validated,
        ]);

        return response()->json([
            'data' => [
                'id' => $batch->uuid,
                'defaults' => $batch->defaults,
            ],
        ], 201);
    }

    public function store(Request $request, PhotoUploader $uploader, BatchDefaultsApplicator $defaults): JsonResponse
    {
        Gate::authorize('upload-photos');

        $files = $this->filesFrom($request);

        if ($files === []) {
            return response()->json([
                'message' => 'Attach a file field named file, or files[] for a small batch.',
            ], 422);
        }

        $batch = $this->batchFrom($request);
        $payload = $batch?->defaults ?? $request->all();
        $validated = $defaults->validate($request->user(), $payload);

        $results = [];

        foreach ($files as $file) {
            if ($batch !== null) {
                $batch->increment('total');
            }

            $result = $uploader->upload($request->user(), $file, $validated, $batch);
            $results[] = $result;

            if ($batch !== null && $result['status'] === 'rejected') {
                $batch->increment('failed');
            }
        }

        $status = collect($results)->every(fn (array $result) => $result['status'] === 'rejected') ? 422 : 200;

        return response()->json([
            'results' => $results,
            'batch_id' => $batch?->uuid,
        ], $status);
    }

    /**
     * @return list<UploadedFile>
     */
    private function filesFrom(Request $request): array
    {
        $files = [];

        if ($request->hasFile('file')) {
            $files[] = $request->file('file');
        }

        if ($request->hasFile('files')) {
            foreach ((array) $request->file('files') as $file) {
                if ($file instanceof UploadedFile) {
                    $files[] = $file;
                }
            }
        }

        return $files;
    }

    private function batchFrom(Request $request): ?UploadBatch
    {
        $batchId = $request->input('batch_id');

        if (! is_string($batchId) || $batchId === '') {
            return null;
        }

        return UploadBatch::query()
            ->where('uuid', $batchId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }
}
