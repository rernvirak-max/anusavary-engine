<?php

namespace App\Services;

use App\Enums\DateSource;
use App\Models\Photo;
use App\Models\User;
use App\Support\PhotoDate;

class PhotoMetadataUpdater
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function update(Photo $photo, User $user, array $input): Photo
    {
        $updates = [];

        if (array_key_exists('caption', $input) || array_key_exists('story', $input)) {
            if (array_key_exists('caption', $input)) {
                $updates['caption'] = $input['caption'];
            }

            if (array_key_exists('story', $input)) {
                $updates['story'] = $input['story'];
            }

            $updates['caption_edited_by'] = $user->id;
            $updates['caption_edited_at'] = now();
        }

        if ($this->hasDateInput($input)) {
            $updates = array_merge($updates, PhotoDate::fromInput($input, DateSource::Manual));
        }

        if ($updates !== []) {
            $photo->forceFill($updates)->save();
        }

        return $photo->fresh();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function hasDateInput(array $input): bool
    {
        foreach (['date_precision', 'date_approximate', 'year', 'month', 'day', 'date', 'decade', 'taken_start'] as $key) {
            if (array_key_exists($key, $input)) {
                return true;
            }
        }

        return false;
    }
}
