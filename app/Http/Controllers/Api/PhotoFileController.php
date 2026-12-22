<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Models\Album;
use App\Models\Photo;
use App\Services\VariantProcessor;
use App\Support\PhotoVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhotoFileController extends Controller
{
    public function thumb(Request $request, string $photo, VariantProcessor $processor): StreamedResponse|Response
    {
        return $this->serveVariant($request, $photo, 'thumb_path', $processor);
    }

    public function web(Request $request, string $photo, VariantProcessor $processor): StreamedResponse|Response
    {
        return $this->serveVariant($request, $photo, 'web_path', $processor);
    }

    public function original(Request $request, string $photo): StreamedResponse
    {
        $record = $this->visiblePhoto($request, $photo);

        Gate::authorize('download', $record);

        $disk = Storage::disk($record->disk);

        abort_unless($disk->exists($record->original_path), 404);

        return $disk->download($record->original_path, $record->original_name, [
            'Content-Disposition' => 'attachment; filename="'.$record->original_name.'"',
        ]);
    }

    private function serveVariant(Request $request, string $photo, string $pathAttribute, VariantProcessor $processor): StreamedResponse|Response
    {
        $record = $this->visiblePhoto($request, $photo);

        Gate::authorize('view', $record);

        $path = $record->{$pathAttribute};
        $disk = Storage::disk((string) config('anusavary.variants_disk'));

        if (filled($path) && $disk->exists($path)) {
            return $disk->response($path, headers: [
                'Content-Type' => 'image/webp',
                'Cache-Control' => 'private, max-age=3600',
            ]);
        }

        if ($record->processing_status === ProcessingStatus::Failed
            || $record->processing_status === ProcessingStatus::Pending
            || $record->processing_status === ProcessingStatus::Processing) {
            return response($processor->placeholder(), 200, [
                'Content-Type' => 'image/webp',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        abort(404);
    }

    private function visiblePhoto(Request $request, string $uuid): Photo
    {
        $album = null;

        if ($request->filled('album_id')) {
            $album = Album::query()->find($request->integer('album_id'));
            abort_if($album === null || ! $request->user()->can('view', $album), 404);
        }

        return PhotoVisibility::findVisibleOrFail($request->user(), $uuid, $album);
    }
}
