<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PhotoResource;
use App\Jobs\ProcessPhoto;
use App\Models\Photo;
use App\Services\PhotoMetadataUpdater;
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
            'year' => ['sometimes', 'integer', 'min:1850', 'max:2100'],
            'decade' => ['sometimes', 'integer', 'min:1850', 'max:2100'],
        ]);

        $scope = $validated['scope'] ?? 'all';
        $query = PhotoVisibility::queryFor($request->user());

        if ($scope === 'mine') {
            $query->where('owner_id', $request->user()->id);
        } elseif ($scope === 'shared') {
            $query->where('owner_id', '!=', $request->user()->id);
        }

        if (isset($validated['year'])) {
            $year = (int) $validated['year'];
            $query->whereNotNull('taken_start')
                ->whereDate('taken_start', '<=', sprintf('%04d-12-31', $year))
                ->whereDate('taken_end', '>=', sprintf('%04d-01-01', $year));
        }

        if (isset($validated['decade'])) {
            $decade = intdiv((int) $validated['decade'], 10) * 10;
            $query->whereNotNull('taken_start')
                ->whereDate('taken_start', '<=', sprintf('%04d-12-31', $decade + 9))
                ->whereDate('taken_end', '>=', sprintf('%04d-01-01', $decade));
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
