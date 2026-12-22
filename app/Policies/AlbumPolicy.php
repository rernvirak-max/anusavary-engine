<?php

namespace App\Policies;

use App\Enums\AlbumPermission;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\User;

class AlbumPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    public function view(User $user, Album $album): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($user->isAdmin() || $album->owner_id === $user->id) {
            return true;
        }

        if ($album->visibility === Visibility::Family) {
            return true;
        }

        return $album->members()->where('users.id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->isActive() && ($user->isAdmin() || $user->isMember());
    }

    public function update(User $user, Album $album): bool
    {
        return $user->isActive()
            && ($user->isAdmin() || $album->owner_id === $user->id)
            && ! $user->isViewer();
    }

    public function delete(User $user, Album $album): bool
    {
        return $this->update($user, $album);
    }

    public function share(User $user, Album $album): bool
    {
        return $this->update($user, $album);
    }

    public function contribute(User $user, Album $album): bool
    {
        if (! $user->isActive() || $user->isViewer()) {
            return false;
        }

        if ($user->isAdmin() || $album->owner_id === $user->id) {
            return true;
        }

        if ($album->visibility === Visibility::Family
            && $album->family_permission === AlbumPermission::Contribute
            && ($user->isAdmin() || $user->isMember())) {
            return true;
        }

        return $album->members()
            ->where('users.id', $user->id)
            ->wherePivot('permission', AlbumPermission::Contribute->value)
            ->exists();
    }
}
