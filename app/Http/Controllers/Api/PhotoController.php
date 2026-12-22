<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Photo;
use App\Support\PhotoVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PhotoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Photo::class);

        $photos = PhotoVisibility::queryFor($request->user())
            ->latest()
            ->limit(50)
            ->get(['uuid', 'owner_id', 'visibility', 'original_name', 'caption', 'processing_status']);

        return response()->json(['data' => $photos]);
    }

    public function show(Request $request, string $photo): JsonResponse
    {
        $record = PhotoVisibility::queryFor($request->user())
            ->where('uuid', $photo)
            ->first();

        if ($record === null) {
            $albumVisible = Photo::query()
                ->where('uuid', $photo)
                ->whereHas('albums', fn ($albums) => $albums->visibleTo($request->user()))
                ->first();

            abort_unless($albumVisible !== null && $request->user()->can('view', $albumVisible), 404);

            $record = $albumVisible;
        }

        Gate::authorize('view', $record);

        return response()->json(['data' => $record]);
    }

    public function update(Request $request, string $photo): JsonResponse
    {
        Gate::authorize('edit-photos');

        $record = Photo::query()->where('uuid', $photo)->firstOrFail();

        if (! $request->user()->can('view', $record)) {
            abort(404);
        }

        Gate::authorize('update', $record);

        return response()->json([
            'message' => 'Photo metadata edits are scheduled for later slices.',
        ], 501);
    }

    public function destroy(Request $request, string $photo): JsonResponse
    {
        Gate::authorize('delete-photos');

        $record = Photo::query()->where('uuid', $photo)->firstOrFail();

        if (! $request->user()->can('view', $record)) {
            abort(404);
        }

        Gate::authorize('delete', $record);

        return response()->json([
            'message' => 'Photo delete is scheduled for slice S6.',
        ], 501);
    }
}
