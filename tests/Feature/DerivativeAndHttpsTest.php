<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class DerivativeAndHttpsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('originals');
        Storage::fake('variants');
    }

    public function test_ready_photo_serves_thumb_and_web_after_missing_files_are_regenerated(): void
    {
        $member = User::factory()->member()->create();
        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg('family-scan.jpg', 64, 48, 22),
        ], ['Accept' => 'application/json'])->assertOk()->json('results.0.photo_id');

        $photo = Photo::query()->where('uuid', $photoId)->firstOrFail();

        Storage::disk('variants')->delete($photo->thumb_path);
        Storage::disk('variants')->delete($photo->web_path);

        $this->actingAs($member)
            ->get('/api/photos/'.$photoId.'/thumb')
            ->assertNotFound()
            ->assertJsonPath('message', '');

        $this->artisan('photos:regenerate-derivatives')
            ->assertSuccessful();

        $photo->refresh();
        Storage::disk('variants')->assertExists($photo->thumb_path);
        Storage::disk('variants')->assertExists($photo->web_path);

        $this->actingAs($member)
            ->get('/api/photos/'.$photoId.'/thumb')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        $this->actingAs($member)
            ->get('/api/photos/'.$photoId.'/web')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');
    }

    public function test_photo_file_urls_use_https_when_app_url_is_https(): void
    {
        config(['app.url' => 'https://photos-api.mxlab.site']);
        (new AppServiceProvider($this->app))->configureHttpsUrls();

        $member = User::factory()->member()->create();
        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg('https-scan.jpg', 32, 24, 9),
        ], ['Accept' => 'application/json'])->assertOk()->json('results.0.photo_id');

        $detail = $this->actingAs($member)
            ->getJson('/api/photos/'.$photoId)
            ->assertOk();

        $this->assertSame('https://photos-api.mxlab.site/api/photos/'.$photoId.'/thumb', $detail->json('data.thumb_url'));
        $this->assertSame('https://photos-api.mxlab.site/api/photos/'.$photoId.'/web', $detail->json('data.web_url'));
        $this->assertSame('https://photos-api.mxlab.site/api/photos/'.$photoId.'/original', $detail->json('data.original_url'));

        URL::forceScheme('http');
        URL::forceRootUrl(null);
    }
}
