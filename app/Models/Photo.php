<?php

namespace App\Models;

use App\Enums\DatePrecision;
use App\Enums\DateSource;
use App\Enums\ProcessingStatus;
use App\Enums\Visibility;
use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

#[Fillable([
    'uuid',
    'owner_id',
    'uploaded_by',
    'upload_batch_id',
    'visibility',
    'original_name',
    'disk',
    'original_path',
    'mime_type',
    'size_bytes',
    'width',
    'height',
    'sha256',
    'taken_start',
    'taken_end',
    'date_precision',
    'date_approximate',
    'date_label',
    'date_source',
    'caption',
    'story',
    'caption_edited_by',
    'caption_edited_at',
    'place_id',
    'thumb_path',
    'web_path',
    'processing_status',
    'import_defaults',
    'processing_error',
    'deleted_by',
    'hidden_at',
    'removed_by_admin',
])]
class Photo extends Model
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visibility' => Visibility::class,
            'processing_status' => ProcessingStatus::class,
            'date_precision' => DatePrecision::class,
            'date_source' => DateSource::class,
            'date_approximate' => 'boolean',
            'caption_edited_at' => 'datetime',
            'hidden_at' => 'datetime',
            'removed_by_admin' => 'boolean',
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'import_defaults' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Photo $photo): void {
            if (blank($photo->uuid)) {
                $photo->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function captionEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caption_edited_by');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function sharedWith(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'photo_user')
            ->withPivot('shared_by')
            ->withCasts(['created_at' => 'datetime']);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(UploadBatch::class, 'upload_batch_id');
    }

    public function albums(): BelongsToMany
    {
        return $this->belongsToMany(Album::class, 'album_photo')
            ->withPivot(['added_by', 'position'])
            ->withTimestamps();
    }

    /**
     * Limit photos to those the given user is allowed to see.
     *
     * Admins bypass this scope through the view-all-content gate.
     * Later list, search, timeline, person, and album queries should use this scope.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $query->whereNull('hidden_at');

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
                        ->whereHas('sharedWith', fn (Builder $users) => $users->where('users.id', $user->id));
                });
        });
    }

    /**
     * Photos visible inside one album, including private photos that are only
     * shared through that album.
     */
    public function scopeVisibleInAlbum(Builder $query, User $user, Album $album): Builder
    {
        $query->whereNull('hidden_at')
            ->whereHas('albums', fn (Builder $albums) => $albums->where('albums.id', $album->id));

        if (Gate::forUser($user)->allows('view-all-content') || $album->owner_id === $user->id) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($user): void {
            $visible
                ->where('owner_id', $user->id)
                ->orWhere('visibility', Visibility::Family)
                ->orWhere(function (Builder $shared) use ($user): void {
                    $shared
                        ->where('visibility', Visibility::Shared)
                        ->whereHas('sharedWith', fn (Builder $users) => $users->where('users.id', $user->id));
                })
                ->orWhereHas('albums', fn (Builder $albums) => $albums->visibleTo($user));
        });
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }
}
