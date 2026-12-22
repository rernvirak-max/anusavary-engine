<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PhotoResource;
use App\Jobs\ProcessPhoto;
use App\Models\Photo;
use App\Support\PhotoVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PhotoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Photo::class);

        $validated = $request->validate([
            'scope' => ['sometimes', Rule::in(['mine', 'shared', 'all'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $scope = $validated['scope'] ?? 'all';
        $query = PhotoVisibility::queryFor($request->user());

        if ($scope === 'mine') {
            $query->where('owner_id', $request->user()->id);
        } elseif ($scope === 'shared') {
            $query->where('owner_id', '!=', $request->user()->id);
        }

        $photos = $query
            ->orderByRaw('taken_start is null')
            ->orderByDesc('taken_start')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 50));

        return PhotoResource::collection($photos);
    }

    public function show(Request $request, string $photo): PhotoResource
    {
        return new PhotoResource($this->visiblePhoto($request, $photo));
    }

    public function update(Request $request, string $photo): PhotoResource
    {
        Gate::authorize('edit-photos');

        $record = Photo::query()->where('uuid', $photo)->firstOrFail();

        if (! $request->user()->can('view', $record)) {
            abort(404);
        }

        Gate::authorize('update', $record);

        $validated = $request->validate([
            'caption' => ['sometimes', 'nullable', 'string', 'max:255'],
            'story' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'date_precision' => ['sometimes', Rule::in(['day', 'month', 'year', 'decade', 'circa', 'unknown'])],
            'date_label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'taken_start' => ['sometimes', 'nullable', 'date'],
            'taken_end' => ['sometimes', 'nullable', 'date'],
        ]);

        if (array_key_exists('date_precision', $validated) || array_key_exists('taken_start', $validated)) {
            $validated['date_source'] = 'manual';
        }

        $record->fill($validated)->save();

        return new PhotoResource($record->fresh());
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

    public function retry(Request $request, string $photo): PhotoResource
    {
        $record = Photo::query()->where('uuid', $photo)->firstOrFail();

        if (! $request->user()->can('view', $record)) {
            abort(404);
        }

        abort_unless(
            $request->user()->isAdmin() || $record->owner_id === $request->user()->id,
            403,
        );

        $record->forceFill([
            'processing_status' => ProcessingStatus::Pending,
            'processing_error' => null,
        ])->save();

        ProcessPhoto::dispatch($record->id);

        return new PhotoResource($record->fresh());
    }

    private function visiblePhoto(Request $request, string $uuid): Photo
    {
        $record = PhotoVisibility::queryFor($request->user())
            ->where('uuid', $uuid)
            ->first();

        if ($record === null) {
            $albumVisible = Photo::query()
                ->where('uuid', $uuid)
                ->whereHas('albums', fn ($albums) => $albums->visibleTo($request->user()))
                ->first();

            abort_unless($albumVisible !== null && $request->user()->can('view', $albumVisible), 404);

            $record = $albumVisible;
        }

        Gate::authorize('view', $record);

        return $record;
    }
}
