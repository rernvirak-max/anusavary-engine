<?php

namespace App\Policies;

use App\Enums\Visibility;
use App\Models\Photo;
use App\Models\User;

class PhotoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    public function view(User $user, Photo $photo): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($photo->isHidden() && ! $user->isAdmin()) {
            return false;
        }

        if ($user->isAdmin() || $photo->owner_id === $user->id) {
            return true;
        }

        if ($photo->visibility === Visibility::Family) {
            return true;
        }

        if ($photo->visibility === Visibility::Shared
            && $photo->sharedWith()->where('users.id', $user->id)->exists()) {
            return true;
        }

        return $photo->albums()->visibleTo($user)->exists();
    }

    public function create(User $user): bool
    {
        return $user->isActive() && $user->role->canUpload();
    }

    public function update(User $user, Photo $photo): bool
    {
        return $user->isActive()
            && ($user->isAdmin() || $photo->owner_id === $user->id)
            && ! $user->isViewer();
    }

    public function delete(User $user, Photo $photo): bool
    {
        return $this->update($user, $photo);
    }

    public function share(User $user, Photo $photo): bool
    {
        return $this->update($user, $photo);
    }

    public function download(User $user, Photo $photo): bool
    {
        if (! $this->view($user, $photo)) {
            return false;
        }

        if ($user->isViewer()) {
            return (bool) config('anusavary.viewers_can_download_originals');
        }

        return true;
    }

    public function restore(User $user, Photo $photo): bool
    {
        return $user->isActive()
            && ($user->isAdmin() || $photo->owner_id === $user->id)
            && ! $user->isViewer();
    }

    public function forceDelete(User $user, Photo $photo): bool
    {
        return $this->restore($user, $photo);
    }

    public function hide(User $user, Photo $photo): bool
    {
        return $user->isActive() && $user->isAdmin();
    }
}
