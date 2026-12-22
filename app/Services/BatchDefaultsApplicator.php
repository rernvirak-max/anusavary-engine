<?php

namespace App\Services;

use App\Enums\DateSource;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Support\PhotoDate;
use Illuminate\Validation\ValidationException;

class BatchDefaultsApplicator
{
    /**
     * @param  array<string, mixed>  $defaults
     */
    public function validate(User $user, array $defaults): array
    {
        $albumId = $defaults['album_id'] ?? null;

        if ($albumId !== null && $albumId !== '') {
            $album = Album::query()->find($albumId);

            if ($album === null || ! $user->can('contribute', $album)) {
                throw ValidationException::withMessages([
                    'album_id' => ['You can only add uploads to an album you own or can contribute to.'],
                ]);
            }
        }

        return [
            'album_id' => $albumId !== null && $albumId !== '' ? (int) $albumId : null,
            'people' => array_values(array_filter(array_map(
                fn ($name) => is_string($name) ? trim($name) : '',
                (array) ($defaults['people'] ?? []),
            ))),
            'place' => isset($defaults['place']) && is_string($defaults['place']) ? trim($defaults['place']) : null,
            'date_precision' => $defaults['date_precision'] ?? null,
            'date_approximate' => (bool) ($defaults['date_approximate'] ?? false),
            'date_label' => $defaults['date_label'] ?? null,
            'year' => $defaults['year'] ?? null,
            'month' => $defaults['month'] ?? null,
            'day' => $defaults['day'] ?? null,
            'date' => $defaults['date'] ?? null,
            'decade' => $defaults['decade'] ?? null,
            'taken_start' => $defaults['taken_start'] ?? null,
            'taken_end' => $defaults['taken_end'] ?? null,
        ];
    }

    /**
     * Apply batch defaults that current tables support. People and place names
     * stay on import_defaults until the S4 people/places tables exist.
     *
     * @param  array<string, mixed>  $defaults
     */
    public function apply(Photo $photo, User $user, array $defaults): void
    {
        $updates = [
            'import_defaults' => $defaults,
        ];

        if (! empty($defaults['date_precision'])) {
            $updates = array_merge($updates, PhotoDate::fromInput($defaults, DateSource::Manual));
        }

        $photo->forceFill($updates)->save();

        if (! empty($defaults['album_id'])) {
            $album = Album::query()->find($defaults['album_id']);

            if ($album !== null && $user->can('contribute', $album)) {
                $album->photos()->syncWithoutDetaching([
                    $photo->id => [
                        'added_by' => $user->id,
                        'position' => 0,
                    ],
                ]);
            }
        }
    }
}
