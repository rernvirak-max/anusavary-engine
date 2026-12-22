<?php

namespace App\Support;

use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class PhotoVisibility
{
    /**
     * Query photos the user may see. Use this (or Photo::visibleTo) on every
     * list, search, timeline, person, place, album, and file lookup.
     *
     * @return Builder<Photo>
     */
    public static function queryFor(User $user): Builder
    {
        return Photo::query()->visibleTo($user);
    }

    public static function findVisibleOrFail(User $user, string $uuid): Photo
    {
        return static::queryFor($user)->where('uuid', $uuid)->firstOrFail();
    }
}
