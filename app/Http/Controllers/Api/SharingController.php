<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PhotoResource;
use App\Models\Album;
use App\Models\Photo;
use App\Services\SharingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SharingController extends Controller
{
    public function photo(Request $request, string $photo, SharingService $sharing): PhotoResource
    {
        $record = Photo::query()->where('uuid', $photo)->firstOrFail();

        if (! $request->user()->can('view', $record)) {
            abort(404);
        }

        Gate::authorize('share', $record);

        $validated = $request->validate([
            'visibility' => ['required', Rule::in(['private', 'shared', 'family'])],
            'user_ids' => ['sometimes', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $updated = $sharing->sharePhoto(
            $record,
            $request->user(),
            $validated['visibility'],
            $validated['user_ids'] ?? [],
        );

        return new PhotoResource($updated);
    }

    public function album(Request $request, Album $album, SharingService $sharing): JsonResponse
    {
        if (! $request->user()->can('view', $album)) {
            abort(404);
        }

        Gate::authorize('share', $album);

        $validated = $request->validate([
            'visibility' => ['required', Rule::in(['private', 'shared', 'family'])],
            'user_ids' => ['sometimes', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'family_permission' => ['sometimes', Rule::in(['view', 'contribute'])],
        ]);

        $updated = $sharing->shareAlbum(
            $album,
            $request->user(),
            $validated['visibility'],
            $validated['user_ids'] ?? [],
            $validated['family_permission'] ?? null,
        );

        return response()->json(['data' => $this->albumPayload($updated)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function albumPayload(Album $album): array
    {
        return [
            'id' => $album->id,
            'owner_id' => $album->owner_id,
            'name' => $album->name,
            'visibility' => $album->visibility->value,
            'family_permission' => $album->family_permission->value,
            'members' => $album->members->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role->value,
                'permission' => $user->pivot->permission,
            ])->values(),
        ];
    }
}
