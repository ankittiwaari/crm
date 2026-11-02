<?php

namespace Database\Factories;

use App\Enums\SocialAccountKind;
use App\Enums\SocialAccountStatus;
use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SocialAccount>
 */
class SocialAccountFactory extends Factory
{
    /**
     * Define the model's default state: a connected Facebook Page.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => SocialProvider::Facebook,
            'kind' => SocialAccountKind::Page,
            'external_id' => (string) fake()->unique()->numberBetween(100000000, 999999999),
            'name' => fake()->company(),
            'access_token' => 'page-token',
            'status' => SocialAccountStatus::Connected,
            'connected_at' => now(),
        ];
    }

    public function instagram(string $pageId = '111222333'): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => SocialProvider::Instagram,
            'kind' => SocialAccountKind::Business,
            'handle' => fake()->userName(),
            'meta' => ['page_id' => $pageId],
        ]);
    }

    public function linkedIn(): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => SocialProvider::LinkedIn,
            'kind' => SocialAccountKind::Profile,
            'external_id' => fake()->unique()->bothify('??##??##'),
            'access_token' => 'linkedin-token',
            'token_expires_at' => now()->addDays(60),
        ]);
    }

    public function threads(): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => SocialProvider::Threads,
            'kind' => SocialAccountKind::Profile,
            'handle' => fake()->userName(),
            'access_token' => 'threads-token',
            'token_expires_at' => now()->addDays(60),
        ]);
    }
}
