<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisibilityScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_visible_to_hides_other_members_private_photos(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $admin = User::factory()->admin()->create();

        $private = Photo::factory()->create([
            'owner_id' => $owner->id,
            'uploaded_by' => $owner->id,
        ]);
        $family = Photo::factory()->family()->create([
            'owner_id' => $owner->id,
            'uploaded_by' => $owner->id,
        ]);
        $shared = Photo::factory()->shared()->create([
            'owner_id' => $owner->id,
            'uploaded_by' => $owner->id,
        ]);
        $shared->sharedWith()->attach($other->id, ['shared_by' => $owner->id]);

        $visibleToOther = Photo::query()->visibleTo($other)->pluck('id');

        $this->assertFalse($visibleToOther->contains($private->id));
        $this->assertTrue($visibleToOther->contains($family->id));
        $this->assertTrue($visibleToOther->contains($shared->id));

        $visibleToAdmin = Photo::query()->visibleTo($admin)->pluck('id');
        $this->assertTrue($visibleToAdmin->contains($private->id));
    }

    public function test_album_visible_to_includes_family_albums_and_hides_private_ones(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();

        $private = Album::factory()->create(['owner_id' => $owner->id]);
        $family = Album::factory()->family()->create(['owner_id' => $owner->id]);

        $visible = Album::query()->visibleTo($other)->pluck('id');

        $this->assertFalse($visible->contains($private->id));
        $this->assertTrue($visible->contains($family->id));
    }
}
