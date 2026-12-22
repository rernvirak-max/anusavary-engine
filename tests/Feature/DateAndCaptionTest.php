<?php

namespace Tests\Feature;

use App\Enums\DatePrecision;
use App\Enums\DateSource;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class DateAndCaptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('originals');
        Storage::fake('variants');
    }

    public function test_exif_datetime_original_sets_day_precision_and_exif_source(): void
    {
        $member = User::factory()->member()->create();
        $photoId = $this->uploadAs($member, ImageFixtures::jpegWithExifDate('2004:03:12 08:15:00'));

        $this->actingAs($member)->getJson('/api/photos/'.$photoId)
            ->assertOk()
            ->assertJsonPath('data.taken_start', '2004-03-12')
            ->assertJsonPath('data.taken_end', '2004-03-12')
            ->assertJsonPath('data.date_precision', 'day')
            ->assertJsonPath('data.date_source', 'exif')
            ->assertJsonPath('data.date_label', '12 Mar 2004')
            ->assertJsonPath('data.date_approximate', false);
    }

    public function test_photo_without_exif_stays_unknown_and_ignores_file_mtime(): void
    {
        $member = User::factory()->member()->create();
        $file = ImageFixtures::jpeg('scan.jpg', 40, 30, 19);
        touch($file->getRealPath(), strtotime('1999-01-01'));

        $photoId = $this->uploadAs($member, $file);

        $this->actingAs($member)->getJson('/api/photos/'.$photoId)
            ->assertOk()
            ->assertJsonPath('data.date_precision', 'unknown')
            ->assertJsonPath('data.date_source', 'none')
            ->assertJsonPath('data.date_label', 'Unknown date')
            ->assertJsonPath('data.taken_start', null);
    }

    public function test_around_year_is_stored_as_a_three_year_range(): void
    {
        $member = User::factory()->member()->create();
        $photoId = $this->uploadAs($member, ImageFixtures::jpeg('around.jpg', 40, 30, 21));

        $this->actingAs($member)->patchJson('/api/photos/'.$photoId, [
            'date_precision' => 'year',
            'year' => 1998,
            'date_approximate' => true,
        ])->assertOk()
            ->assertJsonPath('data.date_label', 'around 1998')
            ->assertJsonPath('data.taken_start', '1997-01-01')
            ->assertJsonPath('data.taken_end', '1999-12-31')
            ->assertJsonPath('data.date_precision', 'circa')
            ->assertJsonPath('data.date_approximate', true)
            ->assertJsonPath('data.date_source', 'manual');
    }

    public function test_decade_precision_stores_the_decade_range_and_sorts_inside_it(): void
    {
        $member = User::factory()->member()->create();
        $decadeId = $this->uploadAs($member, ImageFixtures::jpeg('decade.jpg', 40, 30, 22));
        $laterId = $this->uploadAs($member, ImageFixtures::jpeg('later.jpg', 40, 30, 23));

        $this->actingAs($member)->patchJson('/api/photos/'.$decadeId, [
            'date_precision' => 'decade',
            'decade' => '1990s',
        ])->assertOk()
            ->assertJsonPath('data.date_label', '1990s')
            ->assertJsonPath('data.taken_start', '1990-01-01')
            ->assertJsonPath('data.taken_end', '1999-12-31');

        $this->actingAs($member)->patchJson('/api/photos/'.$laterId, [
            'date_precision' => 'year',
            'year' => 2001,
        ])->assertOk();

        $ids = array_column($this->actingAs($member)->getJson('/api/photos?scope=mine')->json('data'), 'id');
        $this->assertSame([$laterId, $decadeId], $ids);

        $filtered = array_column($this->actingAs($member)->getJson('/api/photos?decade=1990')->json('data'), 'id');
        $this->assertSame([$decadeId], $filtered);
    }

    public function test_day_month_and_unknown_precisions_are_supported(): void
    {
        $member = User::factory()->member()->create();
        $photoId = $this->uploadAs($member, ImageFixtures::jpeg('precisions.jpg', 40, 30, 24));

        $this->actingAs($member)->patchJson('/api/photos/'.$photoId, [
            'date_precision' => 'day',
            'date' => '2004-03-12',
        ])->assertOk()->assertJsonPath('data.date_label', '12 Mar 2004');

        $this->actingAs($member)->patchJson('/api/photos/'.$photoId, [
            'date_precision' => 'month',
            'year' => 2004,
            'month' => 3,
        ])->assertOk()
            ->assertJsonPath('data.date_label', 'Mar 2004')
            ->assertJsonPath('data.taken_start', '2004-03-01')
            ->assertJsonPath('data.taken_end', '2004-03-31');

        $this->actingAs($member)->patchJson('/api/photos/'.$photoId, [
            'date_precision' => 'unknown',
        ])->assertOk()
            ->assertJsonPath('data.date_label', 'Unknown date')
            ->assertJsonPath('data.taken_start', null);
    }

    public function test_manual_date_overrides_exif(): void
    {
        $member = User::factory()->member()->create();
        $photoId = $this->uploadAs($member, ImageFixtures::jpegWithExifDate('2004:03:12 08:15:00', 'exif.jpg', 25));

        $this->actingAs($member)->patchJson('/api/photos/'.$photoId, [
            'date_precision' => 'year',
            'year' => 1998,
        ])->assertOk()
            ->assertJsonPath('data.date_source', 'manual')
            ->assertJsonPath('data.date_label', '1998')
            ->assertJsonPath('data.taken_start', '1998-01-01');
    }

    public function test_invalid_exif_dates_are_left_unknown(): void
    {
        $member = User::factory()->member()->create();

        $futureId = $this->uploadAs($member, ImageFixtures::jpegWithExifDate('2099:01:01 00:00:00', 'future.jpg', 26));
        $oldId = $this->uploadAs($member, ImageFixtures::jpegWithExifDate('1849:12:31 00:00:00', 'old.jpg', 27));

        $this->actingAs($member)->getJson('/api/photos/'.$futureId)
            ->assertJsonPath('data.date_precision', 'unknown')
            ->assertJsonPath('data.date_source', 'none');

        $this->actingAs($member)->getJson('/api/photos/'.$oldId)
            ->assertJsonPath('data.date_precision', 'unknown')
            ->assertJsonPath('data.taken_start', null);
    }

    public function test_khmer_and_english_captions_and_stories_round_trip(): void
    {
        $member = User::factory()->member()->create();
        $photoId = $this->uploadAs($member, ImageFixtures::jpeg('khmer.jpg', 40, 30, 28));
        $caption = 'ថ្ងៃមង្គលការ';
        $story = 'This is the wedding story. រឿងនេះជាភាសាខ្មែរ។';

        $this->actingAs($member)->patchJson('/api/photos/'.$photoId, [
            'caption' => $caption,
            'story' => $story,
            'date_label' => 'ប្រហែល ១៩៩៨',
            'date_precision' => 'year',
            'year' => 1998,
            'date_approximate' => true,
        ])->assertOk()
            ->assertJsonPath('data.caption', $caption)
            ->assertJsonPath('data.story', $story)
            ->assertJsonPath('data.date_label', 'ប្រហែល ១៩៩៨');

        $photo = Photo::query()->where('uuid', $photoId)->firstOrFail();
        $this->assertSame($caption, $photo->caption);
        $this->assertSame($story, $photo->story);
        $this->assertSame(DatePrecision::Circa, $photo->date_precision);
        $this->assertSame(DateSource::Manual, $photo->date_source);
    }

    public function test_bulk_date_and_caption_edit_reports_per_photo_results(): void
    {
        $owner = User::factory()->member()->create();
        $other = User::factory()->member()->create();
        $admin = User::factory()->admin()->create();

        $ownA = $this->uploadAs($owner, ImageFixtures::jpeg('a.jpg', 32, 24, 29));
        $ownB = $this->uploadAs($owner, ImageFixtures::jpeg('b.jpg', 32, 24, 30));
        $shared = $this->uploadAs($other, ImageFixtures::jpeg('shared.jpg', 32, 24, 31));
        Photo::query()->where('uuid', $shared)->update(['visibility' => 'family']);

        $response = $this->actingAs($owner)->postJson('/api/photos/bulk', [
            'photo_ids' => [$ownA, $ownB, $shared, '00000000-0000-4000-8000-000000000000'],
            'date_precision' => 'decade',
            'decade' => 1990,
            'caption' => 'School years',
        ])->assertOk();

        $statuses = collect($response->json('results'))->pluck('status', 'photo_id');
        $this->assertSame('updated', $statuses[$ownA]);
        $this->assertSame('updated', $statuses[$ownB]);
        $this->assertSame('forbidden', $statuses[$shared]);
        $this->assertSame('not_found', $statuses['00000000-0000-4000-8000-000000000000']);

        $this->assertSame('1990s', Photo::query()->where('uuid', $ownA)->firstOrFail()->date_label);
        $this->assertSame('School years', Photo::query()->where('uuid', $ownB)->firstOrFail()->caption);

        $this->actingAs($admin)->postJson('/api/photos/bulk', [
            'photo_ids' => [$shared],
            'date_precision' => 'year',
            'year' => 1985,
        ])->assertOk()->assertJsonPath('results.0.status', 'updated');
    }

    public function test_member_cannot_edit_a_photo_shared_with_them(): void
    {
        $owner = User::factory()->member()->create();
        $viewer = User::factory()->member()->create();
        $photoId = $this->uploadAs($owner, ImageFixtures::jpeg('shared-edit.jpg', 32, 24, 32));
        Photo::query()->where('uuid', $photoId)->update(['visibility' => 'family']);

        $this->actingAs($viewer)->getJson('/api/photos/'.$photoId)->assertOk();

        $this->actingAs($viewer)->patchJson('/api/photos/'.$photoId, [
            'date_precision' => 'year',
            'year' => 1990,
            'caption' => 'Nope',
        ])->assertForbidden();
    }

    public function test_year_filter_includes_overlapping_approximate_dates(): void
    {
        $member = User::factory()->member()->create();
        $around = $this->uploadAs($member, ImageFixtures::jpeg('around-filter.jpg', 32, 24, 33));
        $decade = $this->uploadAs($member, ImageFixtures::jpeg('decade-filter.jpg', 32, 24, 34));
        $other = $this->uploadAs($member, ImageFixtures::jpeg('other-filter.jpg', 32, 24, 35));

        $this->actingAs($member)->patchJson('/api/photos/'.$around, [
            'date_precision' => 'year',
            'year' => 1998,
            'date_approximate' => true,
        ])->assertOk();
        $this->actingAs($member)->patchJson('/api/photos/'.$decade, [
            'date_precision' => 'decade',
            'year' => 1990,
        ])->assertOk();
        $this->actingAs($member)->patchJson('/api/photos/'.$other, [
            'date_precision' => 'year',
            'year' => 2004,
        ])->assertOk();

        $ids = array_column($this->actingAs($member)->getJson('/api/photos?year=1998')->json('data'), 'id');
        $this->assertContains($around, $ids);
        $this->assertContains($decade, $ids);
        $this->assertNotContains($other, $ids);
    }

    public function test_viewer_cannot_edit_captions(): void
    {
        $owner = User::factory()->member()->create();
        $viewer = User::factory()->viewer()->create();
        $photoId = $this->uploadAs($owner, ImageFixtures::jpeg('view.jpg', 32, 24, 36));
        Photo::query()->where('uuid', $photoId)->update(['visibility' => 'family']);

        $this->actingAs($viewer)->patchJson('/api/photos/'.$photoId, [
            'caption' => 'Nope',
        ])->assertForbidden();
    }

    private function uploadAs(User $user, $file): string
    {
        return $this->actingAs($user)->post('/api/uploads', [
            'file' => $file,
        ], ['Accept' => 'application/json'])->assertOk()->json('results.0.photo_id');
    }
}
