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

class ModerationController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('moderate');

        $photos = Photo::query()->latest()->paginate(50);

        return response()->json(PhotoResource::collection($photos)->response()->getData(true));
    }

    public function hide(Request $request, string $photo, ModerationLogger $logger): PhotoResource
    {
        Gate::authorize('moderate');

        $record = Photo::query()->where('uuid', $photo)->firstOrFail();
        $record->forceFill(['hidden_at' => now()])->save();
        $logger->record($request->user(), 'hide', $record);

        return new PhotoResource($record->fresh());
    }

    public function destroy(Request $request, string $photo, TrashService $trash): JsonResponse
    {
        Gate::authorize('moderate');

        $record = Photo::query()->where('uuid', $photo)->firstOrFail();
        $trash->moveToTrash($record, $request->user());

        return response()->json(['message' => 'Photo moved to trash by the Admin.']);
    }
}
