<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\ModerationLog;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class TrashAndModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('originals');
        Storage::fake('variants');
    }

    public function test_upload_is_private_and_hidden_from_other_members(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $photo = $this->uploadAs($owner, 61);

        $this->assertSame('private', Photo::query()->where('uuid', $photo)->value('visibility')->value);
        $this->assertNotContains($photo, array_column($this->actingAs($other)->getJson('/api/photos')->json('data'), 'id'));
    }

    public function test_delete_moves_photo_to_trash_and_restore_brings_albums_and_shares_back(): void
    {
        $owner = User::factory()->member()->create();
        $friend = User::factory()->member()->create();
        $photo = $this->uploadAs($owner, 62);
        $album = Album::factory()->create(['owner_id' => $owner->id, 'name' => 'Keep album']);
        $album->photos()->attach(Photo::query()->where('uuid', $photo)->value('id'), [
            'added_by' => $owner->id,
            'position' => 0,
        ]);
        $this->actingAs($owner)->putJson('/api/photos/'.$photo.'/sharing', [
            'visibility' => 'shared',
            'user_ids' => [$friend->id],
        ])->assertOk();

        $this->actingAs($owner)->deleteJson('/api/photos/'.$photo)->assertOk();

        $this->assertNotContains($photo, array_column($this->actingAs($owner)->getJson('/api/photos')->json('data'), 'id'));
        $trash = $this->actingAs($owner)->getJson('/api/trash')->assertOk();
        $this->assertSame($photo, $trash->json('data.0.id'));
        $this->assertGreaterThan(0, $trash->json('data.0.days_left'));

        $this->actingAs($owner)->postJson('/api/trash/'.$photo.'/restore')->assertOk();
        $restored = Photo::query()->where('uuid', $photo)->firstOrFail();
        $this->assertTrue($album->photos()->where('photos.id', $restored->id)->exists());
        $this->assertTrue($restored->sharedWith()->where('users.id', $friend->id)->exists());
    }

    public function test_purge_after_thirty_days_removes_record_and_unused_original(): void
    {
        $owner = User::factory()->member()->create();
        $photoId = $this->uploadAs($owner, 63);
        $photo = Photo::query()->where('uuid', $photoId)->firstOrFail();
        $path = $photo->original_path;

        $this->actingAs($owner)->deleteJson('/api/photos/'.$photoId)->assertOk();
        Photo::onlyTrashed()->where('uuid', $photoId)->update(['deleted_at' => now()->subDays(31)]);

        $this->artisan('anusavary:purge-trash')->assertSuccessful();

        $this->assertNull(Photo::withTrashed()->where('uuid', $photoId)->first());
        Storage::disk('originals')->assertMissing($path);
    }

    public function test_member_cannot_delete_someone_elses_shared_photo(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $photo = $this->uploadAs($owner, 64);
        $this->actingAs($owner)->putJson('/api/photos/'.$photo.'/sharing', ['visibility' => 'family'])->assertOk();

        $this->actingAs($other)->deleteJson('/api/photos/'.$photo)->assertForbidden();
    }

    public function test_admin_can_see_restore_and_purge_member_trash_and_actions_are_logged(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->member()->create();
        $photo = $this->uploadAs($member, 65);

        $this->actingAs($admin)->deleteJson('/api/admin/photos/'.$photo)->assertOk();
        $this->assertTrue((bool) Photo::onlyTrashed()->where('uuid', $photo)->value('removed_by_admin'));
        $this->assertDatabaseHas('moderation_log', ['action' => 'delete', 'admin_id' => $admin->id]);

        $trash = $this->actingAs($admin)->getJson('/api/trash')->assertOk();
        $this->assertSame($photo, $trash->json('data.0.id'));
        $this->assertTrue($trash->json('data.0.removed_by_admin'));

        $this->actingAs($admin)->postJson('/api/trash/'.$photo.'/restore')->assertOk();
        $this->actingAs($admin)->postJson('/api/admin/photos/'.$photo.'/hide')->assertOk();
        $this->assertNotNull(Photo::query()->where('uuid', $photo)->value('hidden_at'));
        $this->assertTrue(ModerationLog::query()->where('action', 'hide')->exists());

        $this->actingAs($member)->getJson('/api/photos/'.$photo)->assertNotFound();
    }

    public function test_viewer_cannot_download_originals_by_default(): void
    {
        $owner = User::factory()->member()->create();
        $viewer = User::factory()->viewer()->create();
        $photo = $this->uploadAs($owner, 66);
        $this->actingAs($owner)->putJson('/api/photos/'.$photo.'/sharing', ['visibility' => 'family'])->assertOk();

        $this->actingAs($viewer)->get('/api/photos/'.$photo.'/thumb')->assertOk();
        $this->actingAs($viewer)->get('/api/photos/'.$photo.'/original')->assertForbidden();
    }

    private function uploadAs(User $user, int $seed): string
    {
        return $this->actingAs($user)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg("t-{$seed}.jpg", 32, 24, $seed),
        ], ['Accept' => 'application/json'])->assertOk()->json('results.0.photo_id');
    }
}
