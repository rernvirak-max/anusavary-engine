<?php

namespace Database\Factories;

use App\Enums\Visibility;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'owner_id' => User::factory(),
            'uploaded_by' => fn (array $attributes) => $attributes['owner_id'],
            'visibility' => Visibility::Private,
            'original_name' => 'scan.jpg',
            'disk' => 'originals',
            'original_path' => 'originals/aa/'.Str::random(64).'.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'sha256' => hash('sha256', Str::random(32)),
            'date_precision' => 'unknown',
            'date_approximate' => false,
            'date_source' => 'none',
            'date_label' => 'Unknown date',
            'processing_status' => 'pending',
        ];
    }

    public function family(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => Visibility::Family,
        ]);
    }

    public function shared(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => Visibility::Shared,
        ]);
    }
}
