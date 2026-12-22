<?php

namespace App\Support;

use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PhotoQuery
{
    /**
     * @return array<string, mixed>
     */
    public static function validate(Request $request): array
    {
        return $request->validate([
            'scope' => ['sometimes', Rule::in(['mine', 'shared', 'all'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'year' => ['sometimes', 'integer', 'min:1850', 'max:2100'],
            'decade' => ['sometimes', 'integer', 'min:1850', 'max:2100'],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'from_year' => ['sometimes', 'integer', 'min:1850', 'max:2100'],
            'to_year' => ['sometimes', 'integer', 'min:1850', 'max:2100'],
            'album' => ['sometimes', 'integer'],
            'undated' => ['sometimes'],
            'person' => ['sometimes'],
            'place' => ['sometimes'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Photo>
     */
    public static function forUser(User $user, array $filters): Builder
    {
        $query = PhotoVisibility::queryFor($user);
        $scope = $filters['scope'] ?? 'all';

        if ($scope === 'mine') {
            $query->where('owner_id', $user->id);
        } elseif ($scope === 'shared') {
            $query->where('owner_id', '!=', $user->id);
        }

        if (! empty($filters['q'])) {
            $term = '%'.mb_strtolower(trim((string) $filters['q'])).'%';
            $query->where(function (Builder $search) use ($term): void {
                $search
                    ->whereRaw('lower(caption) like ?', [$term])
                    ->orWhereRaw('lower(story) like ?', [$term])
                    ->orWhereRaw('lower(original_name) like ?', [$term])
                    ->orWhereHas('albums', fn (Builder $albums) => $albums->whereRaw('lower(name) like ?', [$term]));
            });
        }

        if (isset($filters['from_year']) || isset($filters['to_year'])) {
            $from = (int) ($filters['from_year'] ?? 1850);
            $to = (int) ($filters['to_year'] ?? 2100);
            $query->whereNotNull('taken_start')
                ->whereDate('taken_start', '<=', sprintf('%04d-12-31', $to))
                ->whereDate('taken_end', '>=', sprintf('%04d-01-01', $from));
        }

        if (isset($filters['year'])) {
            $year = (int) $filters['year'];
            $query->whereNotNull('taken_start')
                ->whereDate('taken_start', '<=', sprintf('%04d-12-31', $year))
                ->whereDate('taken_end', '>=', sprintf('%04d-01-01', $year));
        }

        if (isset($filters['decade'])) {
            $decade = intdiv((int) $filters['decade'], 10) * 10;
            $query->whereNotNull('taken_start')
                ->whereDate('taken_start', '<=', sprintf('%04d-12-31', $decade + 9))
                ->whereDate('taken_end', '>=', sprintf('%04d-01-01', $decade));
        }

        if (isset($filters['album'])) {
            $albumId = (int) $filters['album'];
            $query->whereHas('albums', fn (Builder $albums) => $albums->where('albums.id', $albumId));
        }

        if (filter_var($filters['undated'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereNull('taken_start');
        }

        return $query;
    }

    /**
     * @param  Builder<Photo>  $query
     * @return Builder<Photo>
     */
    public static function timelineSort(Builder $query): Builder
    {
        return $query
            ->orderByRaw('taken_start is null')
            ->orderByDesc('taken_start')
            ->orderByRaw("case when date_precision in ('day', 'month') then 0 else 1 end")
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
