<?php

namespace App\Services;

use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class TrashService
{
    public function __construct(private ModerationLogger $moderation) {}

    public function moveToTrash(Photo $photo, User $actor): void
    {
        $byAdmin = $actor->isAdmin() && $photo->owner_id !== $actor->id;

        $photo->forceFill([
            'deleted_by' => $actor->id,
            'removed_by_admin' => $byAdmin,
        ])->save();

        $photo->delete();

        if ($byAdmin) {
            $this->moderation->record($actor, 'delete', $photo);
        }
    }

    public function restore(Photo $photo, User $actor): Photo
    {
        $photo->restore();
        $photo->forceFill([
            'deleted_by' => null,
            'removed_by_admin' => false,
        ])->save();

        if ($actor->isAdmin() && $photo->owner_id !== $actor->id) {
            $this->moderation->record($actor, 'restore', $photo);
        }

        return $photo->fresh();
    }

    public function purge(Photo $photo): void
    {
        $variants = Storage::disk((string) config('anusavary.variants_disk'));

        if (filled($photo->thumb_path)) {
            $variants->delete($photo->thumb_path);
        }

        if (filled($photo->web_path)) {
            $variants->delete($photo->web_path);
        }

        $sha256 = $photo->sha256;
        $disk = $photo->disk;
        $path = $photo->original_path;

        $photo->sharedWith()->detach();
        $photo->albums()->detach();
        $photo->forceDelete();

        $stillUsed = Photo::withTrashed()->where('sha256', $sha256)->exists();

        if (! $stillUsed) {
            Storage::disk($disk)->delete($path);
        }
    }

    public function purgeExpired(): int
    {
        $cutoff = now()->subDays((int) config('anusavary.trash_retention_days', 30));
        $count = 0;

        Photo::onlyTrashed()
            ->where('deleted_at', '<=', $cutoff)
            ->orderBy('id')
            ->each(function (Photo $photo) use (&$count): void {
                $this->purge($photo);
                $count++;
            });

        return $count;
    }
}
