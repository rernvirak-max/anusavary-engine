<?php

namespace Tests\Feature;

use App\Enums\ProcessingStatus;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class OriginalsAndDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('originals');
        Storage::fake('variants');
    }

    public function test_stored_original_hash_equals_the_uploaded_file_hash(): void
    {
        $member = User::factory()->member()->create();
        $file = ImageFixtures::jpeg('keep.jpg', 50, 40, 77);
        $uploadHash = hash_file('sha256', $file->getRealPath());

        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => $file,
        ], ['Accept' => 'application/json'])->assertOk()->json('results.0.photo_id');

        $photo = Photo::query()->where('uuid', $photoId)->firstOrFail();
        $stored = Storage::disk('originals')->get($photo->original_path);

        $this->assertSame($uploadHash, $photo->sha256);
        $this->assertSame($uploadHash, hash('sha256', $stored));
        $this->assertSame(
            sprintf('originals/%s/%s.jpg', substr($uploadHash, 0, 2), $uploadHash),
            $photo->original_path,
        );
    }

    public function test_processing_creates_thumb_and_web_variants_without_upscaling(): void
    {
        $member = User::factory()->member()->create();

        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg('small.jpg', 120, 80, 15),
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');

        $photo = Photo::query()->where('uuid', $photoId)->firstOrFail();

        $this->assertSame(ProcessingStatus::Ready, $photo->processing_status, (string) $photo->processing_error);
        Storage::disk('variants')->assertExists($photo->thumb_path);
        Storage::disk('variants')->assertExists($photo->web_path);

        $thumb = imagecreatefromstring(Storage::disk('variants')->get($photo->thumb_path));
        $web = imagecreatefromstring(Storage::disk('variants')->get($photo->web_path));

        $this->assertSame(120, imagesx($thumb));
        $this->assertSame(80, imagesy($thumb));
        $this->assertSame(120, imagesx($web));
        $this->assertSame(80, imagesy($web));
    }

    public function test_large_photos_are_scaled_to_about_400_and_2048_pixels(): void
    {
        $member = User::factory()->member()->create();

        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg('large.jpg', 2400, 1200, 18),
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');

        $photo = Photo::query()->where('uuid', $photoId)->firstOrFail();
        $thumb = imagecreatefromstring(Storage::disk('variants')->get($photo->thumb_path));
        $web = imagecreatefromstring(Storage::disk('variants')->get($photo->web_path));

        $this->assertSame(400, imagesx($thumb));
        $this->assertSame(200, imagesy($thumb));
        $this->assertSame(2048, imagesx($web));
        $this->assertSame(1024, imagesy($web));
    }

    public function test_orientation_is_applied_to_variants(): void
    {
        $member = User::factory()->member()->create();

        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::jpegWithOrientation(),
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');

        $photo = Photo::query()->where('uuid', $photoId)->firstOrFail();
        $thumb = imagecreatefromstring(Storage::disk('variants')->get($photo->thumb_path));

        $this->assertSame(20, imagesx($thumb));
        $this->assertSame(40, imagesy($thumb));
        $this->assertSame(20, $photo->width);
        $this->assertSame(40, $photo->height);
    }

    public function test_same_user_reupload_is_a_duplicate_and_creates_no_new_record(): void
    {
        $member = User::factory()->member()->create();
        $first = ImageFixtures::jpeg('same.jpg', 36, 24, 33);
        $bytes = file_get_contents($first->getRealPath());

        $created = $this->actingAs($member)->post('/api/uploads', [
            'file' => $first,
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');

        $copyPath = tempnam(sys_get_temp_dir(), 'dup-').'.jpg';
        file_put_contents($copyPath, $bytes);

        $response = $this->actingAs($member)->post('/api/uploads', [
            'file' => new UploadedFile($copyPath, 'same-again.jpg', 'image/jpeg', null, true),
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate')
            ->assertJsonPath('results.0.photo_id', $created);

        $this->assertSame(1, Photo::query()->count());
    }

    public function test_identical_files_in_one_batch_create_one_photo(): void
    {
        $member = User::factory()->member()->create();
        $file = ImageFixtures::jpeg('twin.jpg', 28, 20, 44);
        $bytes = file_get_contents($file->getRealPath());
        $copyPath = tempnam(sys_get_temp_dir(), 'twin-').'.jpg';
        file_put_contents($copyPath, $bytes);

        $response = $this->actingAs($member)->post('/api/uploads', [
            'files' => [
                $file,
                new UploadedFile($copyPath, 'twin-copy.jpg', 'image/jpeg', null, true),
            ],
        ], ['Accept' => 'application/json']);

        $response->assertOk();
        $this->assertSame('created', $response->json('results.0.status'));
        $this->assertSame('duplicate', $response->json('results.1.status'));
        $this->assertSame(1, Photo::query()->count());
    }

    public function test_another_user_uploading_identical_bytes_gets_their_own_record_without_leaking_the_first(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $file = ImageFixtures::jpeg('shared-bytes.jpg', 34, 22, 55);
        $bytes = file_get_contents($file->getRealPath());

        $firstId = $this->actingAs($owner)->post('/api/uploads', [
            'file' => $file,
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');

        $copyPath = tempnam(sys_get_temp_dir(), 'other-').'.jpg';
        file_put_contents($copyPath, $bytes);

        $response = $this->actingAs($other)->post('/api/uploads', [
            'file' => new UploadedFile($copyPath, 'mine.jpg', 'image/jpeg', null, true),
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('results.0.status', 'created')
            ->assertJsonMissing(['photo_id' => $firstId]);

        $this->assertNotSame($firstId, $response->json('results.0.photo_id'));
        $this->assertSame(2, Photo::query()->count());
        $this->assertSame(1, Photo::query()->where('owner_id', $other->id)->count());

        $paths = Photo::query()->pluck('original_path')->unique();
        $this->assertCount(1, $paths);
    }

    public function test_trashed_photo_still_counts_as_a_duplicate_and_offers_restore(): void
    {
        $member = User::factory()->member()->create();
        $file = ImageFixtures::jpeg('trash-me.jpg', 30, 20, 66);
        $bytes = file_get_contents($file->getRealPath());

        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => $file,
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');

        Photo::query()->where('uuid', $photoId)->firstOrFail()->delete();

        $copyPath = tempnam(sys_get_temp_dir(), 'trash-').'.jpg';
        file_put_contents($copyPath, $bytes);

        $this->actingAs($member)->post('/api/uploads', [
            'file' => new UploadedFile($copyPath, 'trash-me.jpg', 'image/jpeg', null, true),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate')
            ->assertJsonPath('results.0.photo_id', $photoId)
            ->assertJsonPath('results.0.trashed', true)
            ->assertJsonPath('results.0.restore', true);

        $this->assertSame(1, Photo::withTrashed()->count());
    }

    public function test_failed_processing_keeps_the_original_and_owner_or_admin_can_retry(): void
    {
        $member = User::factory()->member()->create();
        $admin = User::factory()->admin()->create();
        $other = User::factory()->member()->create();

        $response = $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::corruptHeic(),
        ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonPath('results.0.status', 'created');

        $photo = Photo::query()->where('uuid', $response->json('results.0.photo_id'))->firstOrFail();

        $this->assertSame(ProcessingStatus::Failed, $photo->processing_status);
        Storage::disk('originals')->assertExists($photo->original_path);

        $this->actingAs($member)
            ->get('/api/photos/'.$photo->uuid.'/thumb')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        $this->actingAs($other)
            ->postJson('/api/photos/'.$photo->uuid.'/processing/retry')
            ->assertNotFound();

        $this->actingAs($member)
            ->postJson('/api/photos/'.$photo->uuid.'/processing/retry')
            ->assertOk();

        $this->actingAs($admin)
            ->postJson('/api/photos/'.$photo->uuid.'/processing/retry')
            ->assertOk();
    }

    public function test_heic_original_is_kept_and_variants_are_created_when_conversion_works(): void
    {
        $member = User::factory()->member()->create();

        $response = $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::heic(),
        ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonPath('results.0.status', 'created');

        $photo = Photo::query()->where('uuid', $response->json('results.0.photo_id'))->firstOrFail();

        $this->assertSame('image/heic', $photo->mime_type);
        $this->assertStringEndsWith('.heic', $photo->original_path);
        $this->assertSame(ProcessingStatus::Ready, $photo->processing_status);
        Storage::disk('variants')->assertExists($photo->thumb_path);
    }

    public function test_metadata_edits_do_not_rewrite_the_original(): void
    {
        $member = User::factory()->member()->create();

        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg('edit-me.jpg', 42, 28, 88),
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');

        $photo = Photo::query()->where('uuid', $photoId)->firstOrFail();
        $before = hash('sha256', Storage::disk('originals')->get($photo->original_path));

        $this->actingAs($member)->patchJson('/api/photos/'.$photo->uuid, [
            'caption' => 'Grandparents wedding',
            'date_precision' => 'year',
            'date_label' => '1972',
            'taken_start' => '1972-01-01',
            'taken_end' => '1972-12-31',
        ])->assertOk()->assertJsonPath('data.caption', 'Grandparents wedding');

        $photo->refresh();
        $after = hash('sha256', Storage::disk('originals')->get($photo->original_path));

        $this->assertSame($before, $after);
        $this->assertSame($before, $photo->sha256);
    }
}
