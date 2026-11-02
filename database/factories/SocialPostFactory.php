<?php

namespace Database\Factories;

use App\Enums\SocialPostStatus;
use App\Models\SocialPost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SocialPost>
 */
class SocialPostFactory extends Factory
{
    /**
     * Define the model's default state: a draft.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'body' => fake()->sentence(12),
            'status' => SocialPostStatus::Draft,
        ];
    }

    public function scheduled(?string $at = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SocialPostStatus::Scheduled,
            'scheduled_at' => $at ?? now()->addDay(),
        ]);
    }
}
