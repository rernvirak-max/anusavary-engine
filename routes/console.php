<?php

use App\Models\DownloadExport;
use App\Services\TrashService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('anusavary:heic-support', function () {
    $imagick = extension_loaded('imagick');
    $formats = $imagick && class_exists(Imagick::class)
        ? Imagick::queryFormats('HEI*')
        : [];

    $this->line('imagick loaded: '.($imagick ? 'yes' : 'no'));
    $this->line('imagick HEIC formats: '.($formats === [] ? '(none)' : implode(', ', $formats)));
    $this->line('gd loaded: '.(extension_loaded('gd') ? 'yes' : 'no'));
    $this->comment('GD cannot read HEIC. Variants need Imagick with libheif, or heif-convert.');
})->purpose('Report whether this PHP build can decode HEIC');

Artisan::command('anusavary:purge-trash', function () {
    $count = app(TrashService::class)->purgeExpired();
    $this->info("Purged {$count} expired trash photos.");
})->purpose('Permanently delete photos trashed more than 30 days ago');

Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('anusavary:purge-trash')->daily();

Artisan::command('anusavary:purge-exports', function () {
    $disk = Storage::disk((string) config('anusavary.exports_disk'));
    $count = 0;

    DownloadExport::query()
        ->where(function ($query): void {
            $query->where('expires_at', '<=', now())
                ->orWhere('created_at', '<=', now()->subDay());
        })
        ->each(function ($export) use ($disk, &$count): void {
            if (filled($export->path)) {
                $disk->delete($export->path);
            }
            $export->delete();
            $count++;
        });

    $this->info("Deleted {$count} expired ZIP exports.");
})->purpose('Delete ZIP exports older than 24 hours');

Schedule::command('anusavary:purge-exports')->hourly();
