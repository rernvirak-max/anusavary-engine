<?php

namespace Tests\Feature;

use App\Enums\AlbumPermission;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('originals');
        Storage::fake('variants');
    }

    public function test_permission_matrix_for_roles_and_visibility(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin']);
        $memberA = User::factory()->member()->create(['name' => 'Member A']);
        $memberB = User::factory()->member()->create(['name' => 'Member B']);
        $viewer = User::factory()->viewer()->create(['name' => 'Viewer']);

        $private = $this->uploadAs($memberA, 11);
        $shared = $this->uploadAs($memberA, 12);
        $family = $this->uploadAs($memberA, 13);
        $albumPhoto = $this->uploadAs($memberA, 14);

        $this->actingAs($memberA)->putJson('/api/photos/'.$shared.'/sharing', [
            'visibility' => 'shared',
            'user_ids' => [$memberB->id, $viewer->id],
        ])->assertOk();

        $this->actingAs($memberA)->putJson('/api/photos/'.$family.'/sharing', [
            'visibility' => 'family',
        ])->assertOk();

        $album = Album::factory()->create([
            'owner_id' => $memberA->id,
            'name' => 'Wedding',
            'visibility' => Visibility::Shared,
        ]);
        $album->members()->attach($memberB->id, [
            'permission' => AlbumPermission::View->value,
            'added_by' => $memberA->id,
        ]);
        $album->photos()->attach(Photo::query()->where('uuid', $albumPhoto)->value('id'), [
            'added_by' => $memberA->id,
            'position' => 0,
        ]);

        $actors = [
            'admin' => $admin,
            'memberA' => $memberA,
            'memberB' => $memberB,
            'viewer' => $viewer,
        ];

        $photos = [
            'private' => $private,
            'shared' => $shared,
            'family' => $family,
            'album' => $albumPhoto,
        ];

        $expectSee = [
            'admin' => ['private' => true, 'shared' => true, 'family' => true, 'album' => true],
            'memberA' => ['private' => true, 'shared' => true, 'family' => true, 'album' => true],
            'memberB' => ['private' => false, 'shared' => true, 'family' => true, 'album' => true],
            'viewer' => ['private' => false, 'shared' => true, 'family' => true, 'album' => false],
        ];

        $expectList = [
            'admin' => ['private' => true, 'shared' => true, 'family' => true, 'album' => true],
            'memberA' => ['private' => true, 'shared' => true, 'family' => true, 'album' => true],
            'memberB' => ['private' => false, 'shared' => true, 'family' => true, 'album' => false],
            'viewer' => ['private' => false, 'shared' => true, 'family' => true, 'album' => false],
        ];

        foreach ($actors as $actorName => $actor) {
            $listIds = array_column($this->actingAs($actor)->getJson('/api/photos?scope=all')->json('data'), 'id');

            foreach ($photos as $kind => $uuid) {
                $inList = in_array($uuid, $listIds, true);
                $this->assertSame($expectList[$actorName][$kind], $inList, "{$actorName} list {$kind}");

                $detail = $this->actingAs($actor)->getJson('/api/photos/'.$uuid);
                $thumb = $this->actingAs($actor)->get('/api/photos/'.$uuid.'/thumb');
                $original = $this->actingAs($actor)->get('/api/photos/'.$uuid.'/original');

                if ($expectSee[$actorName][$kind]) {
                    $detail->assertOk();
                    $thumb->assertOk();
                    if ($actor->isViewer()) {
                        $original->assertForbidden();
                    } else {
                        $original->assertOk();
                    }
                } else {
                    $detail->assertNotFound();
                    $thumb->assertNotFound();
                    $original->assertNotFound();
                }

                $edit = $this->actingAs($actor)->patchJson('/api/photos/'.$uuid, ['caption' => 'Edited caption']);
                $share = $this->actingAs($actor)->putJson('/api/photos/'.$uuid.'/sharing', ['visibility' => 'family']);

                if ($actor->isViewer()) {
                    $edit->assertForbidden();
                    $this->actingAs($actor)->deleteJson('/api/photos/'.$uuid)->assertForbidden();
                    if ($expectSee[$actorName][$kind]) {
                        $share->assertForbidden();
                    } else {
                        $share->assertNotFound();
                    }
                } elseif ($actor->id === $memberA->id || $actor->isAdmin()) {
                    $edit->assertOk();
                    $share->assertOk();
                    $originalVisibility = match ($kind) {
                        'shared' => 'shared',
                        'family' => 'family',
                        default => 'private',
                    };
                    $this->actingAs($memberA)->putJson('/api/photos/'.$uuid.'/sharing', [
                        'visibility' => $originalVisibility,
                        'user_ids' => $kind === 'shared' ? [$memberB->id, $viewer->id] : [],
                    ])->assertOk();
                    $this->actingAs($actor)->deleteJson('/api/photos/'.$uuid)->assertOk();
                    $this->actingAs($admin)->postJson('/api/trash/'.$uuid.'/restore')->assertOk();
                } elseif ($expectSee[$actorName][$kind]) {
                    $edit->assertForbidden();
                    $share->assertForbidden();
                    $this->actingAs($actor)->deleteJson('/api/photos/'.$uuid)->assertForbidden();
                } else {
                    $edit->assertNotFound();
                    $share->assertNotFound();
                    $this->actingAs($actor)->deleteJson('/api/photos/'.$uuid)->assertNotFound();
                }
            }
        }

    }

    private function uploadAs(User $user, int $seed): string
    {
        return $this->actingAs($user)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg("m-{$seed}.jpg", 32, 24, $seed),
        ], ['Accept' => 'application/json'])->assertOk()->json('results.0.photo_id');
    }
}
