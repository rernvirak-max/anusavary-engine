<?php

namespace Database\Factories;

use App\Enums\AlbumPermission;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Album>
 */
class AlbumFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'name' => 'Family album',
            'visibility' => Visibility::Private,
            'family_permission' => AlbumPermission::View,
        ];
    }

    public function family(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => Visibility::Family,
        ]);
    }
}
