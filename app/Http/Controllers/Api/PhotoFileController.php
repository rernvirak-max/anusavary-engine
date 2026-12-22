<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Photo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhotoFileController extends Controller
{
    public function thumb(Request $request, string $photo): StreamedResponse
    {
        return $this->serve($request, $photo, 'thumb_path', 'variants');
    }

    public function web(Request $request, string $photo): StreamedResponse
    {
        return $this->serve($request, $photo, 'web_path', 'variants');
    }

    public function original(Request $request, string $photo): StreamedResponse
    {
        $record = $this->visiblePhoto($request, $photo);

        Gate::authorize('download', $record);

        $disk = Storage::disk($record->disk);

        abort_unless($disk->exists($record->original_path), 404);

        return $disk->download($record->original_path, $record->original_name);
    }

    private function serve(Request $request, string $photo, string $pathAttribute, string $diskName): StreamedResponse
    {
        $record = $this->visiblePhoto($request, $photo);

        Gate::authorize('view', $record);

        $path = $record->{$pathAttribute};

        abort_if(blank($path), 404);

        $disk = Storage::disk(config('anusavary.'.$diskName.'_disk', $diskName));

        abort_unless($disk->exists($path), 404);

        return $disk->response($path);
    }

    private function visiblePhoto(Request $request, string $uuid): Photo
    {
        $record = Photo::query()->where('uuid', $uuid)->first();

        abort_if($record === null, 404);
        abort_unless($request->user()->can('view', $record), 404);

        return $record;
    }
}
