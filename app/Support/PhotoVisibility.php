<?php

namespace App\Support;

use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class PhotoVisibility
{
    /**
     * @return Builder<Photo>
     */
    public static function queryFor(User $user): Builder
    {
        return Photo::query()->visibleTo($user);
    }

    public static function findVisibleOrFail(User $user, string $uuid, ?Album $album = null): Photo
    {
        if ($album !== null) {
            return Photo::query()->visibleInAlbum($user, $album)->where('uuid', $uuid)->firstOrFail();
        }

        $photo = static::queryFor($user)->where('uuid', $uuid)->first();

        if ($photo !== null) {
            return $photo;
        }

        if ($user->isAdmin()) {
            $hidden = Photo::query()->where('uuid', $uuid)->first();
            abort_if($hidden === null, 404);

            return $hidden;
        }

        $albumVisible = Photo::query()
            ->where('uuid', $uuid)
            ->whereNull('hidden_at')
            ->whereHas('albums', fn (Builder $albums) => $albums->visibleTo($user))
            ->first();

        abort_if($albumVisible === null || ! $user->can('view', $albumVisible), 404);

        return $albumVisible;
    }
}
