<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class PhotoLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('originals');
        Storage::fake('variants');
    }

    public function test_photo_list_is_visible_to_scoped_and_supports_mine_shared_all(): void
    {
        $owner = User::factory()->member()->create();
        $viewer = User::factory()->member()->create();

        $mine = $this->uploadAs($owner, ImageFixtures::jpeg('mine.jpg', 24, 18, 1));
        $family = $this->uploadAs($owner, ImageFixtures::jpeg('family.jpg', 24, 18, 2));
        Photo::query()->where('uuid', $family)->update(['visibility' => 'family']);
        $private = $this->uploadAs($owner, ImageFixtures::jpeg('secret.jpg', 24, 18, 3));
        $theirs = $this->uploadAs($viewer, ImageFixtures::jpeg('theirs.jpg', 24, 18, 4));

        $all = $this->actingAs($viewer)->getJson('/api/photos?scope=all')->assertOk()->json('data');
        $ids = array_column($all, 'id');

        $this->assertContains($family, $ids);
        $this->assertContains($theirs, $ids);
        $this->assertNotContains($mine, $ids);
        $this->assertNotContains($private, $ids);

        $mineIds = array_column($this->actingAs($viewer)->getJson('/api/photos?scope=mine')->json('data'), 'id');
        $this->assertSame([$theirs], $mineIds);

        $sharedIds = array_column($this->actingAs($viewer)->getJson('/api/photos?scope=shared')->json('data'), 'id');
        $this->assertContains($family, $sharedIds);
        $this->assertNotContains($theirs, $sharedIds);
    }

    public function test_photo_list_orders_by_taken_date_then_created_and_paginates(): void
    {
        $member = User::factory()->member()->create();

        $older = $this->uploadAs($member, ImageFixtures::jpeg('older.jpg', 20, 16, 5));
        $newer = $this->uploadAs($member, ImageFixtures::jpeg('newer.jpg', 20, 16, 6));
        $undated = $this->uploadAs($member, ImageFixtures::jpeg('undated.jpg', 20, 16, 7));

        Photo::query()->where('uuid', $older)->update(['taken_start' => '1990-01-01']);
        Photo::query()->where('uuid', $newer)->update(['taken_start' => '2001-01-01']);

        $page = $this->actingAs($member)->getJson('/api/photos?per_page=2')->assertOk();
        $this->assertSame([$newer, $older], array_column($page->json('data'), 'id'));
        $this->assertSame(2, $page->json('meta.last_page'));

        $next = $this->actingAs($member)
            ->getJson('/api/photos?per_page=2&page=2')
            ->assertOk();

        $this->assertSame([$undated], array_column($next->json('data'), 'id'));
    }

    public function test_photo_detail_includes_processing_status(): void
    {
        $member = User::factory()->member()->create();
        $photoId = $this->uploadAs($member, ImageFixtures::jpeg());

        $this->actingAs($member)
            ->getJson('/api/photos/'.$photoId)
            ->assertOk()
            ->assertJsonPath('data.id', $photoId)
            ->assertJsonPath('data.processing_status', 'ready')
            ->assertJsonPath('data.visibility', 'private');
    }

    public function test_invisible_photo_detail_and_files_return_not_found(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $photoId = $this->uploadAs($owner, ImageFixtures::jpeg());

        $this->actingAs($other)->getJson('/api/photos/'.$photoId)->assertNotFound();
        $this->actingAs($other)->get('/api/photos/'.$photoId.'/thumb')->assertNotFound();
        $this->actingAs($other)->get('/api/photos/'.$photoId.'/web')->assertNotFound();
        $this->actingAs($other)->get('/api/photos/'.$photoId.'/original')->assertNotFound();
    }

    public function test_signed_out_variant_requests_are_unauthorized(): void
    {
        $member = User::factory()->member()->create();
        $photoId = $this->uploadAs($member, ImageFixtures::jpeg());

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->get('/api/photos/'.$photoId.'/thumb')->assertUnauthorized();
        $this->get('/api/photos/'.$photoId.'/web')->assertUnauthorized();
    }

    public function test_owner_can_stream_thumb_and_web_variants(): void
    {
        $member = User::factory()->member()->create();
        $photoId = $this->uploadAs($member, ImageFixtures::jpeg());

        $this->actingAs($member)
            ->get('/api/photos/'.$photoId.'/thumb')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        $this->actingAs($member)
            ->get('/api/photos/'.$photoId.'/web')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');
    }

    private function uploadAs(User $user, $file): string
    {
        return $this->actingAs($user)->post('/api/uploads', [
            'file' => $file,
        ], ['Accept' => 'application/json'])->assertOk()->json('results.0.photo_id');
    }
}
