<?php

namespace App\Models;

use App\Enums\AlbumPermission;
use App\Enums\Visibility;
use Database\Factories\AlbumFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Gate;

#[Fillable(['owner_id', 'name', 'description', 'cover_photo_id', 'visibility', 'family_permission'])]
class Album extends Model
{
    /** @use HasFactory<AlbumFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visibility' => Visibility::class,
            'family_permission' => AlbumPermission::class,
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function coverPhoto(): BelongsTo
    {
        return $this->belongsTo(Photo::class, 'cover_photo_id');
    }

    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(Photo::class, 'album_photo')
            ->withPivot(['added_by', 'position'])
            ->withTimestamps();
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'album_user')
            ->withPivot(['permission', 'added_by'])
            ->withCasts(['created_at' => 'datetime']);
    }

    /**
     * Limit albums to those the given user is allowed to see.
     *
     * Admins bypass this scope through the view-all-content gate.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (Gate::forUser($user)->allows('view-all-content')) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($user): void {
            $visible
                ->where('owner_id', $user->id)
                ->orWhere('visibility', Visibility::Family)
                ->orWhere(function (Builder $shared) use ($user): void {
                    $shared
                        ->where('visibility', Visibility::Shared)
                        ->whereHas('members', fn (Builder $members) => $members->where('users.id', $user->id));
                });
        });
    }
}
