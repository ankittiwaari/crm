<?php

namespace Database\Factories;

use App\Enums\SocialTargetStatus;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SocialPostTarget>
 */
class SocialPostTargetFactory extends Factory
{
    /**
     * Define the model's default state: waiting to be sent.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'social_post_id' => SocialPost::factory(),
            'social_account_id' => SocialAccount::factory(),
            'status' => SocialTargetStatus::Pending,
        ];
    }
}
