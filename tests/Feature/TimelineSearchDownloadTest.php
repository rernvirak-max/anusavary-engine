<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\DownloadExport;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class TimelineSearchDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('originals');
        Storage::fake('variants');
        Storage::fake('exports');
    }

    public function test_timeline_sorts_newest_first_with_year_precision_after_day_and_undated_last(): void
    {
        $member = User::factory()->member()->create();
        $day = $this->uploadAs($member, 'day.jpg', 11);
        $month = $this->uploadAs($member, 'month.jpg', 12);
        $year = $this->uploadAs($member, 'year.jpg', 13);
        $older = $this->uploadAs($member, 'older.jpg', 14);
        $undated = $this->uploadAs($member, 'undated.jpg', 15);

        Photo::query()->where('uuid', $day)->update([
            'taken_start' => '2004-03-12', 'taken_end' => '2004-03-12', 'date_precision' => 'day',
        ]);
        Photo::query()->where('uuid', $month)->update([
            'taken_start' => '2004-03-01', 'taken_end' => '2004-03-31', 'date_precision' => 'month',
        ]);
        Photo::query()->where('uuid', $year)->update([
            'taken_start' => '2004-01-01', 'taken_end' => '2004-12-31', 'date_precision' => 'year',
        ]);
        Photo::query()->where('uuid', $older)->update([
            'taken_start' => '1990-01-01', 'taken_end' => '1990-12-31', 'date_precision' => 'year',
        ]);

        $ids = array_column($this->actingAs($member)->getJson('/api/photos')->assertOk()->json('data'), 'id');
        $this->assertSame([$day, $month, $year, $older, $undated], $ids);

        $summary = $this->actingAs($member)->getJson('/api/timeline/summary?scope=mine')->assertOk();
        $this->assertSame([
            ['year' => 2004, 'count' => 3],
            ['year' => 1990, 'count' => 1],
        ], $summary->json('years'));
        $this->assertSame(1, $summary->json('undated'));
    }

    public function test_timeline_pages_and_hides_other_users_private_photos(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $first = $this->uploadAs($owner, 'one.jpg', 21);
        $second = $this->uploadAs($owner, 'two.jpg', 22);
        $secret = $this->uploadAs($owner, 'secret.jpg', 23);

        Photo::query()->where('uuid', $first)->update(['taken_start' => '2001-01-01', 'taken_end' => '2001-12-31']);
        Photo::query()->where('uuid', $second)->update(['taken_start' => '2000-01-01', 'taken_end' => '2000-12-31']);

        $page = $this->actingAs($owner)->getJson('/api/photos?per_page=1')->assertOk();
        $this->assertSame([$first], array_column($page->json('data'), 'id'));
        $this->assertSame(3, $page->json('meta.last_page'));

        $next = $this->actingAs($owner)->getJson('/api/photos?per_page=1&page=2')->assertOk();
        $this->assertSame([$second], array_column($next->json('data'), 'id'));

        $this->assertNotContains($secret, array_column($this->actingAs($other)->getJson('/api/photos')->json('data'), 'id'));
    }

    public function test_search_matches_caption_story_filename_and_album_and_respects_visibility(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $caption = $this->uploadAs($owner, 'caption.jpg', 31);
        $story = $this->uploadAs($owner, 'story.jpg', 32);
        $file = $this->uploadAs($owner, 'GrandparentsScan.jpg', 33);
        $albumPhoto = $this->uploadAs($owner, 'album.jpg', 34);
        $hidden = $this->uploadAs($owner, 'hidden.jpg', 35);

        Photo::query()->where('uuid', $caption)->update(['caption' => 'Wedding day']);
        Photo::query()->where('uuid', $story)->update(['story' => 'A long wedding story']);
        $album = Album::factory()->create(['owner_id' => $owner->id, 'name' => 'Wedding album']);
        $album->photos()->attach(Photo::query()->where('uuid', $albumPhoto)->value('id'), [
            'added_by' => $owner->id,
            'position' => 0,
        ]);

        $ids = array_column($this->actingAs($owner)->getJson('/api/photos?q=wedding')->assertOk()->json('data'), 'id');
        $this->assertContains($caption, $ids);
        $this->assertContains($story, $ids);
        $this->assertContains($albumPhoto, $ids);
        $this->assertNotContains($hidden, $ids);

        $fileIds = array_column($this->actingAs($owner)->getJson('/api/photos?q=grandpa')->json('data'), 'id');
        $this->assertSame([$file], $fileIds);

        $this->assertSame([], $this->actingAs($other)->getJson('/api/photos?q=wedding')->json('data'));
        $this->assertSame([], $this->actingAs($owner)->getJson('/api/photos?q=no-such-memory')->json('data'));
    }

    public function test_year_range_includes_around_and_decade_overlaps(): void
    {
        $member = User::factory()->member()->create();
        $around = $this->uploadAs($member, 'around.jpg', 41);
        $decade = $this->uploadAs($member, 'decade.jpg', 42);
        $later = $this->uploadAs($member, 'later.jpg', 43);

        $this->actingAs($member)->patchJson('/api/photos/'.$around, [
            'date_precision' => 'year',
            'year' => 1998,
            'date_approximate' => true,
        ])->assertOk();
        $this->actingAs($member)->patchJson('/api/photos/'.$decade, [
            'date_precision' => 'decade',
            'year' => 1990,
        ])->assertOk();
        $this->actingAs($member)->patchJson('/api/photos/'.$later, [
            'date_precision' => 'year',
            'year' => 2004,
        ])->assertOk();

        $ids = array_column($this->actingAs($member)->getJson('/api/photos?from_year=1995&to_year=1999')->json('data'), 'id');
        $this->assertContains($around, $ids);
        $this->assertContains($decade, $ids);
        $this->assertNotContains($later, $ids);
    }

    public function test_original_download_returns_unchanged_file_with_original_name(): void
    {
        $member = User::factory()->member()->create();
        $file = ImageFixtures::jpeg('Grandparents.jpg', 40, 30, 51);
        $hash = hash_file('sha256', $file->getRealPath());
        $photoId = $this->actingAs($member)->post('/api/uploads', [
            'file' => $file,
        ], ['Accept' => 'application/json'])->json('results.0.photo_id');

        $response = $this->actingAs($member)->get('/api/photos/'.$photoId.'/original');
        $response->assertOk();
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('Grandparents.jpg', (string) $response->headers->get('content-disposition'));
        $this->assertSame($hash, hash('sha256', $response->streamedContent()));
    }

    public function test_invisible_original_returns_not_found_and_viewer_download_respects_setting(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $viewer = User::factory()->viewer()->create();
        $photoId = $this->uploadAs($owner, 'family.jpg', 52);
        $this->actingAs($owner)->putJson('/api/photos/'.$photoId.'/sharing', ['visibility' => 'family'])->assertOk();

        $this->actingAs($other)->get('/api/photos/'.$photoId.'/original')->assertOk();
        $private = $this->uploadAs($owner, 'private.jpg', 53);
        $this->actingAs($other)->get('/api/photos/'.$private.'/original')->assertNotFound();
        $this->actingAs($viewer)->get('/api/photos/'.$photoId.'/original')->assertForbidden();
    }

    public function test_zip_download_queues_builds_and_refuses_expired_or_signed_out_links(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $mine = $this->uploadAs($owner, 'mine.jpg', 61);
        $theirs = $this->uploadAs($other, 'theirs.jpg', 62);

        $created = $this->actingAs($owner)->postJson('/api/downloads', [
            'photo_ids' => [$mine, $theirs],
        ])->assertStatus(202);

        $this->assertSame('queued', $created->json('status'));
        $id = $created->json('id');

        $status = $this->actingAs($owner)->getJson('/api/downloads/'.$id)->assertOk();
        $this->assertSame('ready', $status->json('status'));
        $this->assertSame(1, $status->json('photo_count'));
        $this->assertSame(1, $status->json('skipped_count'));
        $this->assertNotEmpty($status->json('download_url'));

        $this->actingAs($owner)->get($status->json('download_url'))->assertOk();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($status->json('download_url'))->assertUnauthorized();

        $expired = URL::temporarySignedRoute('downloads.file', now()->subMinute(), ['download' => $id]);
        $this->actingAs($owner)->get($expired)->assertForbidden();
    }

    public function test_zip_too_large_is_refused(): void
    {
        $member = User::factory()->member()->create();
        $ids = [];
        for ($i = 0; $i < 201; $i++) {
            $ids[] = sprintf('00000000-0000-4000-8000-%012d', $i);
        }

        $this->actingAs($member)->postJson('/api/downloads', ['photo_ids' => $ids])
            ->assertStatus(422)
            ->assertJsonPath('code', 'zip_too_large');
    }

    public function test_expired_exports_are_deleted(): void
    {
        $member = User::factory()->member()->create();
        $photo = $this->uploadAs($member, 'zip.jpg', 71);
        $id = $this->actingAs($member)->postJson('/api/downloads', ['photo_ids' => [$photo]])->json('id');
        $export = DownloadExport::query()->where('uuid', $id)->firstOrFail();
        Storage::disk('exports')->assertExists($export->path);

        $export->forceFill(['expires_at' => now()->subHour(), 'created_at' => now()->subDays(2)])->save();
        $this->artisan('anusavary:purge-exports')->assertSuccessful();

        $this->assertNull(DownloadExport::query()->where('uuid', $id)->first());
        Storage::disk('exports')->assertMissing($export->path);
    }

    private function uploadAs(User $user, string $name, int $seed): string
    {
        return $this->actingAs($user)->post('/api/uploads', [
            'file' => ImageFixtures::jpeg($name, 32, 24, $seed),
        ], ['Accept' => 'application/json'])->assertOk()->json('results.0.photo_id');
    }
}
