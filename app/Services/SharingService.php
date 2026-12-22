<?php

namespace App\Services;

use App\Enums\AlbumPermission;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class SharingService
{
    /**
     * @param  list<int>  $userIds
     */
    public function sharePhoto(Photo $photo, User $actor, string $visibility, array $userIds = []): Photo
    {
        $visibilityEnum = Visibility::from($visibility);

        $photo->forceFill(['visibility' => $visibilityEnum])->save();

        if ($visibilityEnum !== Visibility::Shared) {
            $photo->sharedWith()->detach();

            return $photo->fresh(['sharedWith']);
        }

        $sync = [];

        foreach ($this->validShareTargets($userIds, $photo->owner_id) as $userId) {
            $sync[$userId] = ['shared_by' => $actor->id];
        }

        $photo->sharedWith()->sync($sync);

        return $photo->fresh(['sharedWith']);
    }

    /**
     * @param  list<int>  $userIds
     */
    public function shareAlbum(Album $album, User $actor, string $visibility, array $userIds = [], ?string $familyPermission = null): Album
    {
        $visibilityEnum = Visibility::from($visibility);

        $album->forceFill([
            'visibility' => $visibilityEnum,
            'family_permission' => $familyPermission
                ? AlbumPermission::from($familyPermission)
                : $album->family_permission,
        ])->save();

        if ($visibilityEnum !== Visibility::Shared) {
            $album->members()->detach();

            return $album->fresh(['members']);
        }

        foreach ($this->validShareTargets($userIds, $album->owner_id) as $userId) {
            if (! $album->members()->where('users.id', $userId)->exists()) {
                $album->members()->attach($userId, [
                    'permission' => AlbumPermission::View->value,
                    'added_by' => $actor->id,
                ]);
            }
        }

        $album->members()->whereNotIn('users.id', $userIds)->detach();

        return $album->fresh(['members']);
    }

    public function setMember(Album $album, User $actor, User $member, string $permission): void
    {
        $permissionEnum = AlbumPermission::from($permission);

        if ($member->isViewer() && $permissionEnum === AlbumPermission::Contribute) {
            throw ValidationException::withMessages([
                'permission' => ['A Viewer cannot be given contribute rights.'],
            ]);
        }

        $album->members()->syncWithoutDetaching([
            $member->id => [
                'permission' => $permissionEnum->value,
                'added_by' => $actor->id,
            ],
        ]);

        if ($album->visibility === Visibility::Private) {
            $album->forceFill(['visibility' => Visibility::Shared])->save();
        }
    }

    /**
     * @param  list<int>  $userIds
     * @return list<int>
     */
    private function validShareTargets(array $userIds, int $ownerId): array
    {
        return User::query()
            ->whereIn('id', $userIds)
            ->whereNull('removed_at')
            ->where('id', '!=', $ownerId)
            ->pluck('id')
            ->all();
    }
}
