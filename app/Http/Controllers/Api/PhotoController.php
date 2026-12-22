<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PhotoResource;
use App\Jobs\ProcessPhoto;
use App\Models\Photo;
use App\Services\PhotoMetadataUpdater;
use App\Services\TrashService;
use App\Support\PhotoQuery;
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

        $validated = PhotoQuery::validate($request);
        $photos = PhotoQuery::timelineSort(PhotoQuery::forUser($request->user(), $validated))
            ->paginate((int) ($validated['per_page'] ?? 50));

        return PhotoResource::collection($photos);
    }

    public function timelineSummary(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Photo::class);

        $validated = PhotoQuery::validate($request);
        $query = PhotoQuery::forUser($request->user(), $validated);

        $years = (clone $query)
            ->whereNotNull('taken_start')
            ->get(['taken_start'])
            ->groupBy(fn (Photo $photo) => (int) substr((string) $photo->taken_start, 0, 4))
            ->map(fn ($photos, $year) => ['year' => (int) $year, 'count' => $photos->count()])
            ->sortByDesc('year')
            ->values();

        return response()->json([
            'years' => $years,
            'undated' => (clone $query)->whereNull('taken_start')->count(),
        ]);
    }

    public function show(Request $request, string $photo): PhotoResource
    {
        return new PhotoResource($this->visiblePhoto($request, $photo));
    }

    public function update(Request $request, string $photo, PhotoMetadataUpdater $updater): PhotoResource
    {
        Gate::authorize('edit-photos');

        $record = Photo::query()->where('uuid', $photo)->firstOrFail();

        if (! $request->user()->can('view', $record)) {
            abort(404);
        }

        Gate::authorize('update', $record);

        $validated = $request->validate($this->metadataRules());

        return new PhotoResource($updater->update($record, $request->user(), $validated));
    }

    public function bulk(Request $request, PhotoMetadataUpdater $updater): JsonResponse
    {
        Gate::authorize('edit-photos');

        $validated = $request->validate(array_merge($this->metadataRules(), [
            'photo_ids' => ['required', 'array', 'min:1'],
            'photo_ids.*' => ['required', 'uuid'],
        ]));

        $results = [];

        foreach ($validated['photo_ids'] as $uuid) {
            $record = Photo::query()->where('uuid', $uuid)->first();

            if ($record === null || ! $request->user()->can('view', $record)) {
                $results[] = [
                    'photo_id' => $uuid,
                    'status' => 'not_found',
                    'message' => 'Photo not found.',
                ];

                continue;
            }

            if (! $request->user()->can('update', $record)) {
                $results[] = [
                    'photo_id' => $uuid,
                    'status' => 'forbidden',
                    'message' => 'You can only edit your own photos.',
                ];

                continue;
            }

            $photo = $updater->update($record, $request->user(), $validated);
            $results[] = [
                'photo_id' => $photo->uuid,
                'status' => 'updated',
                'message' => 'Photo updated.',
                'photo' => (new PhotoResource($photo))->resolve(),
            ];
        }

        return response()->json(['results' => $results]);
    }

    public function destroy(Request $request, string $photo, TrashService $trash): JsonResponse
    {
        Gate::authorize('delete-photos');

        $record = Photo::query()->where('uuid', $photo)->firstOrFail();

        if (! $request->user()->can('view', $record)) {
            abort(404);
        }

        Gate::authorize('delete', $record);

        $trash->moveToTrash($record, $request->user());

        return response()->json(['message' => 'Photo moved to trash.']);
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

    /**
     * @return array<string, list<mixed>>
     */
    private function metadataRules(): array
    {
        return [
            'caption' => ['sometimes', 'nullable', 'string', 'max:255'],
            'story' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'date_precision' => ['sometimes', Rule::in(['day', 'month', 'year', 'decade', 'circa', 'unknown'])],
            'date_approximate' => ['sometimes', 'boolean'],
            'date_label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'year' => ['sometimes', 'integer'],
            'month' => ['sometimes', 'integer'],
            'day' => ['sometimes', 'integer'],
            'date' => ['sometimes', 'date'],
            'decade' => ['sometimes'],
            'taken_start' => ['sometimes', 'nullable', 'date'],
            'taken_end' => ['sometimes', 'nullable', 'date'],
        ];
    }

    private function visiblePhoto(Request $request, string $uuid): Photo
    {
        $record = PhotoVisibility::findVisibleOrFail($request->user(), $uuid);

        Gate::authorize('view', $record);

        return $record;
    }
}
