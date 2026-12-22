<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\BuildZipExport;
use App\Models\DownloadExport;
use App\Models\Photo;
use App\Support\PhotoVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'photo_ids' => ['required', 'array', 'min:1'],
            'photo_ids.*' => ['required', 'uuid'],
        ]);

        $ids = array_values(array_unique($validated['photo_ids']));
        $photos = Photo::query()->whereIn('uuid', $ids)->get();
        $bytes = (int) $photos->sum('size_bytes');

        if (count($ids) > 200 || $bytes > 2 * 1024 * 1024 * 1024) {
            return response()->json([
                'code' => 'zip_too_large',
                'message' => 'Split the selection. ZIP downloads are limited to 200 photos or 2 GB.',
            ], 422);
        }

        $visible = 0;
        foreach ($ids as $uuid) {
            try {
                $photo = PhotoVisibility::findVisibleOrFail($request->user(), $uuid);
                if ($request->user()->can('download', $photo)) {
                    $visible++;
                }
            } catch (\Throwable) {
                // skipped later by the job
            }
        }

        $export = DownloadExport::query()->create([
            'user_id' => $request->user()->id,
            'status' => 'queued',
            'photo_ids' => $ids,
            'photo_count' => $visible,
            'skipped_count' => count($ids) - $visible,
        ]);

        BuildZipExport::dispatch($export->id);

        return response()->json([
            'id' => $export->uuid,
            'status' => 'queued',
        ], 202);
    }

    public function show(Request $request, DownloadExport $download): JsonResponse
    {
        abort_unless($download->user_id === $request->user()->id, 404);

        $download->refresh();

        $url = null;
        if ($download->status === 'ready') {
            $url = URL::temporarySignedRoute(
                'downloads.file',
                now()->addHour(),
                ['download' => $download->uuid],
            );
        }

        return response()->json([
            'id' => $download->uuid,
            'status' => $download->status,
            'photo_count' => $download->photo_count,
            'skipped_count' => $download->skipped_count,
            'download_url' => $url,
            'expires_at' => $download->expires_at,
        ]);
    }

    public function file(Request $request, DownloadExport $download): StreamedResponse
    {
        abort_unless($download->user_id === $request->user()->id, 403);
        abort_unless($download->status === 'ready' && filled($download->path), 404);
        abort_if($download->expires_at !== null && $download->expires_at->isPast(), 403);

        $disk = Storage::disk((string) config('anusavary.exports_disk'));
        abort_unless($disk->exists($download->path), 404);

        return $disk->download($download->path, 'anusavary-originals.zip');
    }
}
