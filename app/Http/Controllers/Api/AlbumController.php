<?php

namespace App\Http\Controllers\Api;

use App\Enums\Visibility;
use App\Http\Controllers\Controller;
use App\Http\Resources\PhotoResource;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Services\SharingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AlbumController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Album::class);

        $albums = Album::query()
            ->visibleTo($request->user())
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $albums->map(fn (Album $album) => $this->payload($album))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Album::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
        ]);

        $album = Album::query()->create([
            'owner_id' => $request->user()->id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'visibility' => Visibility::Private,
        ]);

        return response()->json(['data' => $this->payload($album)], 201);
    }

    public function show(Request $request, Album $album): JsonResponse
    {
        if (! $request->user()->can('view', $album)) {
            abort(404);
        }

        $photos = Photo::query()
            ->visibleInAlbum($request->user(), $album)
            ->latest('photos.created_at')
            ->get();

        return response()->json([
            'data' => array_merge($this->payload($album), [
                'photos' => PhotoResource::collection($photos)->resolve(),
            ]),
        ]);
    }

    public function update(Request $request, Album $album): JsonResponse
    {
        if (! $request->user()->can('view', $album)) {
            abort(404);
        }

        Gate::authorize('update', $album);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
        ]);

        $album->fill($validated)->save();

        return response()->json(['data' => $this->payload($album->fresh())]);
    }

    public function destroy(Request $request, Album $album): JsonResponse
    {
        if (! $request->user()->can('view', $album)) {
            abort(404);
        }

        Gate::authorize('delete', $album);

        $album->photos()->detach();
        $album->members()->detach();
        $album->delete();

        return response()->json(['message' => 'Album deleted. Photos stay in their libraries.']);
    }

    public function addPhotos(Request $request, Album $album): JsonResponse
    {
        if (! $request->user()->can('view', $album)) {
            abort(404);
        }

        Gate::authorize('contribute', $album);

        $validated = $request->validate([
            'photo_ids' => ['required', 'array', 'min:1'],
            'photo_ids.*' => ['uuid'],
        ]);

        foreach ($validated['photo_ids'] as $uuid) {
            $photo = Photo::query()->where('uuid', $uuid)->first();

            if ($photo === null || $photo->owner_id !== $request->user()->id) {
                abort(403, 'You can only add photos you own.');
            }

            $album->photos()->syncWithoutDetaching([
                $photo->id => [
                    'added_by' => $request->user()->id,
                    'position' => 0,
                ],
            ]);
        }

        return $this->show($request, $album->fresh());
    }

    public function removePhoto(Request $request, Album $album, string $photo): JsonResponse
    {
        if (! $request->user()->can('view', $album)) {
            abort(404);
        }

        $record = Photo::query()->where('uuid', $photo)->firstOrFail();
        $pivot = $album->photos()->where('photos.id', $record->id)->first();

        abort_if($pivot === null, 404);

        $isOwner = $album->owner_id === $request->user()->id || $request->user()->isAdmin();
        $addedBySelf = (int) $pivot->pivot->added_by === $request->user()->id;

        abort_unless($isOwner || $addedBySelf, 403);

        $album->photos()->detach($record->id);

        return response()->json(['message' => 'Photo removed from the album.']);
    }

    public function setMember(Request $request, Album $album, User $user, SharingService $sharing): JsonResponse
    {
        if (! $request->user()->can('view', $album)) {
            abort(404);
        }

        Gate::authorize('share', $album);

        $validated = $request->validate([
            'permission' => ['required', Rule::in(['view', 'contribute'])],
        ]);

        $sharing->setMember($album, $request->user(), $user, $validated['permission']);

        return response()->json(['data' => $this->payload($album->fresh('members'))]);
    }

    public function removeMember(Request $request, Album $album, User $user): JsonResponse
    {
        if (! $request->user()->can('view', $album)) {
            abort(404);
        }

        Gate::authorize('share', $album);

        $album->members()->detach($user->id);

        return response()->json(['message' => 'Member removed from the album.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Album $album): array
    {
        $album->loadMissing('members');

        return [
            'id' => $album->id,
            'owner_id' => $album->owner_id,
            'name' => $album->name,
            'description' => $album->description,
            'visibility' => $album->visibility->value,
            'family_permission' => $album->family_permission->value,
            'members' => $album->members->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role->value,
                'permission' => $user->pivot->permission,
            ])->values(),
        ];
    }
}
