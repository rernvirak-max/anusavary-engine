<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class InviteFamilyPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_invite_without_role_creates_a_member_and_requires_privacy_acceptance(): void
    {
        $admin = User::factory()->admin()->create();

        $created = $this->actingAs($admin)->postJson('/api/invitations')->assertCreated();
        $token = $created->json('data.token');
        $this->assertSame('member', $created->json('data.role'));

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $accepted = $this->postJson('/api/invitations/'.$token.'/accept', [
            'name' => 'Srey Mom',
            'email' => 'srey@example.test',
            'password' => 'family-password',
            'password_confirmation' => 'family-password',
        ])->assertOk();

        $this->assertSame('member', $accepted->json('data.role'));
        $this->assertTrue($accepted->json('data.privacy_notice_required'));

        $this->getJson('/api/photos')->assertStatus(409)->assertJsonPath('code', 'privacy_notice_required');
        $this->postJson('/api/me/accept-privacy')->assertOk()->assertJsonPath('data.privacy_notice_required', false);
        $this->getJson('/api/photos')->assertOk();
    }

    public function test_viewer_invite_lands_as_viewer_and_sees_only_shared_photos(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->member()->create();
        Storage::fake('originals');
        Storage::fake('variants');

        $private = $this->actingAs($owner)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg('private.jpg', 32, 24, 51),
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');
        $family = $this->actingAs($owner)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg('family.jpg', 32, 24, 52),
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');
        $this->actingAs($owner)->putJson('/api/photos/'.$family.'/sharing', ['visibility' => 'family'])->assertOk();

        $token = $this->actingAs($admin)->postJson('/api/invitations', ['role' => 'viewer'])->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->postJson('/api/invitations/'.$token.'/accept', [
            'name' => 'Viewer Relative',
            'email' => 'viewer@example.test',
            'password' => 'family-password',
            'password_confirmation' => 'family-password',
        ])->assertOk()->assertJsonPath('data.role', 'viewer');

        $this->postJson('/api/me/accept-privacy')->assertOk();

        $ids = array_column($this->getJson('/api/photos')->json('data'), 'id');
        $this->assertContains($family, $ids);
        $this->assertNotContains($private, $ids);
    }

    public function test_expired_or_reused_invite_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $this->actingAs($admin)->postJson('/api/invitations')->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->postJson('/api/invitations/'.$token.'/accept', [
            'name' => 'First Use',
            'email' => 'first@example.test',
            'password' => 'family-password',
            'password_confirmation' => 'family-password',
        ])->assertOk();

        $this->postJson('/api/invitations/'.$token.'/accept', [
            'name' => 'Second Use',
            'email' => 'second@example.test',
            'password' => 'family-password',
            'password_confirmation' => 'family-password',
        ])->assertStatus(410)->assertJsonPath('code', 'invite_invalid');
    }

    public function test_family_list_role_change_and_member_removal(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->member()->create(['name' => 'Dara']);
        $other = User::factory()->member()->create();
        Storage::fake('originals');
        Storage::fake('variants');

        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg('keep.jpg', 32, 24, 53),
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');
        $album = Album::factory()->create(['owner_id' => $member->id, 'name' => 'Dara album']);
        $shared = $this->actingAs($other)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg('shared.jpg', 32, 24, 54),
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');
        $this->actingAs($other)->putJson('/api/photos/'.$shared.'/sharing', [
            'visibility' => 'shared',
            'user_ids' => [$member->id],
        ])->assertOk();

        $this->actingAs($admin)->postJson('/api/invitations', ['role' => 'viewer'])->assertCreated();

        $family = $this->actingAs($admin)->getJson('/api/family')->assertOk();
        $this->assertNotEmpty($family->json('data.members'));
        $this->assertNotEmpty($family->json('data.invitations'));

        $this->actingAs($admin)->patchJson('/api/users/'.$member->id.'/role', ['role' => 'viewer'])->assertOk();
        $this->assertSame('viewer', $member->fresh()->role->value);

        $this->actingAs($member->fresh())->getJson('/api/me')->assertOk()->assertJsonPath('data.role', 'viewer');

        $this->actingAs($admin)->deleteJson('/api/users/'.$member->id)->assertOk();

        $this->assertNotNull($member->fresh()->removed_at);
        $this->assertSame($admin->id, Photo::query()->where('uuid', $photoId)->value('owner_id'));
        $this->assertSame($admin->id, $album->fresh()->owner_id);
        $this->assertFalse(Photo::query()->where('uuid', $shared)->first()->sharedWith()->where('users.id', $member->id)->exists());

        $this->actingAs($member->fresh())->getJson('/api/me')->assertForbidden();
    }
}
