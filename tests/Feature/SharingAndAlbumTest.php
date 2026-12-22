<?php

namespace Tests\Feature;

use App\Enums\AlbumPermission;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class SharingAndAlbumTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('originals');
        Storage::fake('variants');
    }

    public function test_shared_photo_is_visible_only_to_chosen_users(): void
    {
        $owner = User::factory()->member()->create();
        $one = User::factory()->member()->create();
        $two = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $photo = $this->uploadAs($owner, 41);

        $this->actingAs($owner)->putJson('/api/photos/'.$photo.'/sharing', [
            'visibility' => 'shared',
            'user_ids' => [$one->id, $two->id],
        ])->assertOk();

        $this->assertContains($photo, array_column($this->actingAs($one)->getJson('/api/photos?scope=shared')->json('data'), 'id'));
        $this->assertContains($photo, array_column($this->actingAs($two)->getJson('/api/photos?scope=shared')->json('data'), 'id'));
        $this->assertNotContains($photo, array_column($this->actingAs($other)->getJson('/api/photos?scope=all')->json('data'), 'id'));
    }

    public function test_family_album_is_visible_to_members_and_viewers(): void
    {
        $owner = User::factory()->member()->create();
        $member = User::factory()->member()->create();
        $viewer = User::factory()->viewer()->create();
        $album = Album::factory()->create(['owner_id' => $owner->id, 'name' => 'Family album']);

        $this->actingAs($owner)->putJson('/api/albums/'.$album->id.'/sharing', [
            'visibility' => 'family',
        ])->assertOk();

        $this->assertContains($album->id, array_column($this->actingAs($member)->getJson('/api/albums')->json('data'), 'id'));
        $this->assertContains($album->id, array_column($this->actingAs($viewer)->getJson('/api/albums')->json('data'), 'id'));
    }

    public function test_non_owner_cannot_change_sharing(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $photo = $this->uploadAs($owner, 42);
        $this->actingAs($owner)->putJson('/api/photos/'.$photo.'/sharing', ['visibility' => 'family'])->assertOk();

        $this->actingAs($other)->putJson('/api/photos/'.$photo.'/sharing', [
            'visibility' => 'private',
        ])->assertForbidden();
    }

    public function test_contribute_and_view_members_have_the_specified_album_rights(): void
    {
        $owner = User::factory()->member()->create();
        $contributor = User::factory()->member()->create();
        $reader = User::factory()->member()->create();
        $viewer = User::factory()->viewer()->create();
        $album = Album::factory()->create(['owner_id' => $owner->id, 'name' => 'Shared event']);

        $this->actingAs($owner)->putJson('/api/albums/'.$album->id.'/sharing', [
            'visibility' => 'shared',
            'user_ids' => [$contributor->id, $reader->id, $viewer->id],
        ])->assertOk();

        $this->actingAs($owner)->putJson('/api/albums/'.$album->id.'/members/'.$contributor->id, [
            'permission' => 'contribute',
        ])->assertOk();
        $this->actingAs($owner)->putJson('/api/albums/'.$album->id.'/members/'.$reader->id, [
            'permission' => 'view',
        ])->assertOk();
        $this->actingAs($owner)->putJson('/api/albums/'.$album->id.'/members/'.$viewer->id, [
            'permission' => 'contribute',
        ])->assertUnprocessable();

        $photo = $this->uploadAs($contributor, 43);
        $this->actingAs($contributor)->postJson('/api/albums/'.$album->id.'/photos', [
            'photo_ids' => [$photo],
        ])->assertOk();

        $this->actingAs($reader)->postJson('/api/albums/'.$album->id.'/photos', [
            'photo_ids' => [$photo],
        ])->assertForbidden();

        $this->actingAs($contributor)->patchJson('/api/albums/'.$album->id, ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($reader)->putJson('/api/albums/'.$album->id.'/sharing', ['visibility' => 'private'])->assertForbidden();

        $this->actingAs($contributor)->deleteJson('/api/albums/'.$album->id.'/photos/'.$photo)->assertOk();
        $this->assertTrue(Photo::query()->where('uuid', $photo)->exists());
    }

    public function test_unsharing_or_removing_a_member_removes_album_access(): void
    {
        $owner = User::factory()->member()->create();
        $member = User::factory()->member()->create();
        $album = Album::factory()->create(['owner_id' => $owner->id, 'name' => 'Temporary share']);
        $photo = $this->uploadAs($member, 44);

        $this->actingAs($owner)->putJson('/api/albums/'.$album->id.'/sharing', [
            'visibility' => 'shared',
            'user_ids' => [$member->id],
        ])->assertOk();
        $this->actingAs($owner)->putJson('/api/albums/'.$album->id.'/members/'.$member->id, [
            'permission' => AlbumPermission::Contribute->value,
        ])->assertOk();
        $this->actingAs($member)->postJson('/api/albums/'.$album->id.'/photos', [
            'photo_ids' => [$photo],
        ])->assertOk();

        $this->actingAs($owner)->deleteJson('/api/albums/'.$album->id.'/members/'.$member->id)->assertOk();
        $this->actingAs($member)->getJson('/api/albums/'.$album->id)->assertNotFound();
        $this->assertTrue(Photo::query()->where('uuid', $photo)->where('owner_id', $member->id)->exists());
        $this->assertTrue($album->fresh()->photos()->where('photos.uuid', $photo)->exists());
    }

    private function uploadAs(User $user, int $seed): string
    {
        return $this->actingAs($user)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg("s-{$seed}.jpg", 32, 24, $seed),
        ], ['Accept' => 'application/json'])->assertOk()->json('results.0.photo_id');
    }
}
