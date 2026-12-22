<?php

namespace Tests\Feature\Auth;

use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_column_uses_admin_member_and_viewer(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->member()->create();
        $viewer = User::factory()->viewer()->create();

        $this->assertSame('admin', $admin->role->value);
        $this->assertSame('member', $member->role->value);
        $this->assertSame('viewer', $viewer->role->value);
    }

    public function test_viewer_upload_edit_and_delete_return_forbidden(): void
    {
        $viewer = User::factory()->viewer()->create();
        $photo = Photo::factory()->family()->create();

        $this->actingAs($viewer)
            ->postJson('/api/uploads')
            ->assertForbidden();

        $this->actingAs($viewer)
            ->patchJson('/api/photos/'.$photo->uuid, ['caption' => 'Nope'])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->deleteJson('/api/photos/'.$photo->uuid)
            ->assertForbidden();
    }

    public function test_member_and_viewer_cannot_call_user_invite_or_settings_endpoints(): void
    {
        $member = User::factory()->member()->create();
        $viewer = User::factory()->viewer()->create();

        foreach ([$member, $viewer] as $user) {
            $this->actingAs($user)->getJson('/api/users')->assertForbidden();
            $this->actingAs($user)->getJson('/api/invitations')->assertForbidden();
            $this->actingAs($user)->postJson('/api/invitations')->assertForbidden();
            $this->actingAs($user)->getJson('/api/settings')->assertForbidden();
        }
    }

    public function test_admin_can_call_user_invite_and_settings_endpoints(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->getJson('/api/users')->assertOk();
        $this->actingAs($admin)->getJson('/api/invitations')->assertOk();
        $this->actingAs($admin)->postJson('/api/invitations', ['role' => 'member'])->assertCreated();
        $this->actingAs($admin)->getJson('/api/settings')->assertOk();
    }

    public function test_signed_out_file_requests_are_refused(): void
    {
        $photo = Photo::factory()->create();

        $this->getJson('/api/photos/'.$photo->uuid.'/thumb')->assertUnauthorized();
        $this->getJson('/api/photos/'.$photo->uuid.'/web')->assertUnauthorized();
        $this->getJson('/api/photos/'.$photo->uuid.'/original')->assertUnauthorized();
    }

    public function test_member_cannot_open_another_members_private_photo_file(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $photo = Photo::factory()->create(['owner_id' => $owner->id, 'uploaded_by' => $owner->id]);

        $this->actingAs($other)
            ->getJson('/api/photos/'.$photo->uuid.'/original')
            ->assertNotFound();
    }
}
