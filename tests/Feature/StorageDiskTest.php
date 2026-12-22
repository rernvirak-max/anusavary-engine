<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorageDiskTest extends TestCase
{
    use RefreshDatabase;

    public function test_originals_disk_is_private_and_writable(): void
    {
        $this->assertSame('originals', config('anusavary.originals_disk'));
        $this->assertFalse((bool) config('filesystems.disks.originals.serve'));
        $this->assertSame('private', config('filesystems.disks.originals.visibility'));
        $this->assertNotSame('', config('filesystems.disks.originals.root'));
        $this->assertSame(storage_path('app/private/originals'), config('filesystems.disks.originals.root'));
        $this->assertSame(storage_path('app/private/variants'), config('filesystems.disks.variants.root'));
        $this->assertSame(0644, config('filesystems.disks.variants.permissions.file.private'));
        $this->assertSame(0755, config('filesystems.disks.variants.permissions.dir.private'));

        Storage::fake('originals');
        Storage::disk('originals')->put('originals/aa/example.jpg', 'untouched-bytes');

        Storage::disk('originals')->assertExists('originals/aa/example.jpg');
    }

    public function test_owner_seeder_reads_credentials_from_the_environment(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', [
            'email' => 'owner@example.test',
            'role' => 'admin',
        ]);
    }
}
