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

class UploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('originals');
        Storage::fake('variants');
    }

    public function test_member_can_upload_many_jpegs_into_their_private_library(): void
    {
        $member = User::factory()->member()->create();

        for ($i = 0; $i < 100; $i++) {
            $response = $this->actingAs($member)->post('/api/uploads', [
                'file' => ImageFixtures::jpeg("scan-{$i}.jpg", 32, 24, $i + 1),
            ], ['Accept' => 'application/json']);

            $response->assertOk()
                ->assertJsonPath('results.0.status', 'created');
        }

        $this->assertSame(100, Photo::query()->where('owner_id', $member->id)->count());
        $this->assertTrue(Photo::query()->where('owner_id', $member->id)->where('visibility', Visibility::Private)->count() === 100);
    }

    public function test_phone_style_multi_file_upload_lands_private_in_the_members_library(): void
    {
        $member = User::factory()->member()->create();

        $response = $this->actingAs($member)->post('/api/uploads', [
            'files' => [
                ImageFixtures::jpeg('phone-1.jpg', 40, 30, 10),
                ImageFixtures::png('phone-2.png'),
            ],
        ], ['Accept' => 'application/json']);

        $response->assertOk();
        $this->assertCount(2, $response->json('results'));
        $this->assertSame(['created', 'created'], array_column($response->json('results'), 'status'));

        $this->assertSame(2, Photo::query()->where('owner_id', $member->id)->where('visibility', Visibility::Private)->count());
    }

    public function test_batch_defaults_apply_album_people_place_and_date_to_every_photo(): void
    {
        $member = User::factory()->member()->create();
        $album = Album::factory()->create(['owner_id' => $member->id]);

        $batch = $this->actingAs($member)->postJson('/api/upload-batches', [
            'album_id' => $album->id,
            'people' => ['Dara', 'Srey'],
            'place' => 'Phnom Penh',
            'date_precision' => 'year',
            'date_label' => '1998',
            'taken_start' => '1998-01-01',
            'taken_end' => '1998-12-31',
        ])->assertCreated()->json('data.id');

        $this->actingAs($member)->post('/api/uploads', [
            'batch_id' => $batch,
            'files' => [
                ImageFixtures::jpeg('a.jpg', 30, 20, 11),
                ImageFixtures::jpeg('b.jpg', 30, 20, 22),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $photos = Photo::query()->where('owner_id', $member->id)->get();
        $this->assertCount(2, $photos);

        foreach ($photos as $photo) {
            $this->assertSame('year', $photo->date_precision->value);
            $this->assertSame('1998', $photo->date_label);
            $this->assertSame(['Dara', 'Srey'], $photo->import_defaults['people']);
            $this->assertSame('Phnom Penh', $photo->import_defaults['place']);
            $this->assertTrue($album->photos()->where('photos.id', $photo->id)->exists());
        }
    }

    public function test_one_failed_file_does_not_block_the_rest_of_the_batch(): void
    {
        $member = User::factory()->member()->create();

        $response = $this->actingAs($member)->post('/api/uploads', [
            'files' => [
                ImageFixtures::jpeg('good.jpg'),
                ImageFixtures::textNamedAsJpeg('bad.jpg'),
            ],
        ], ['Accept' => 'application/json']);

        $response->assertOk();
        $this->assertSame('created', $response->json('results.0.status'));
        $this->assertSame('rejected', $response->json('results.1.status'));
        $this->assertSame(1, Photo::query()->count());
    }

    public function test_unsupported_or_oversized_files_are_rejected_with_allowed_types_and_limit(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::textNamedAsJpeg(),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.message', 'Allowed types: JPEG, PNG, HEIC, TIFF, WebP. Maximum size: 50 MB per file.');

        config(['anusavary.upload_max_kilobytes' => 1]);

        $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::largeJpeg(),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonFragment(['message' => 'Allowed types: JPEG, PNG, HEIC, TIFF, WebP. Maximum size: 1 KB per file.']);
    }

    public function test_viewer_upload_returns_forbidden(): void
    {
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg(),
        ], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_member_cannot_attach_uploads_to_an_album_they_cannot_contribute_to(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $album = Album::factory()->create([
            'owner_id' => $owner->id,
            'visibility' => Visibility::Shared,
        ]);
        $album->members()->attach($other->id, [
            'permission' => AlbumPermission::View->value,
            'added_by' => $owner->id,
        ]);

        $this->actingAs($other)->postJson('/api/upload-batches', [
            'album_id' => $album->id,
        ])->assertUnprocessable();
    }
}
