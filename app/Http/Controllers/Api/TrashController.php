<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PhotoResource;
use App\Models\Photo;
use App\Services\ModerationLogger;
use App\Services\TrashService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TrashController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Photo::onlyTrashed()->orderByDesc('deleted_at');

        if (! $request->user()->isAdmin()) {
            $query->where('owner_id', $request->user()->id);
        }

        $days = (int) config('anusavary.trash_retention_days', 30);

        return response()->json([
            'data' => $query->get()->map(function (Photo $photo) use ($days) {
                $payload = (new PhotoResource($photo))->resolve();
                $payload['days_left'] = max(0, $days - $photo->deleted_at->diffInDays(now()));
                $payload['removed_by_admin'] = (bool) $photo->removed_by_admin;

                return $payload;
            }),
        ]);
    }

    public function restore(Request $request, string $photo, TrashService $trash): PhotoResource
    {
        $record = Photo::onlyTrashed()->where('uuid', $photo)->firstOrFail();

        Gate::authorize('restore', $record);

        return new PhotoResource($trash->restore($record, $request->user()));
    }

    public function destroy(Request $request, string $photo, TrashService $trash): JsonResponse
    {
        $record = Photo::onlyTrashed()->where('uuid', $photo)->firstOrFail();

        Gate::authorize('forceDelete', $record);

        if ($request->user()->isAdmin() && $record->owner_id !== $request->user()->id) {
            app(ModerationLogger::class)->record($request->user(), 'purge', $record);
        }

        $trash->purge($record);

        return response()->json(['message' => 'Photo permanently deleted.']);
    }
}
