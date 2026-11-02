<?php

namespace App\Models;

use App\Enums\SocialTargetStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SocialPostTargetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A post going out on one account, optionally with its own wording, and how that went.
 *
 * @property int $id
 * @property int $social_post_id
 * @property int $social_account_id
 * @property string|null $body_override
 * @property SocialTargetStatus $status
 * @property array<string, mixed>|null $provider_state
 * @property string|null $provider_post_id
 * @property string|null $permalink
 * @property string|null $error
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'social_post_id', 'social_account_id', 'body_override', 'status', 'provider_state', 'provider_post_id',
    'permalink', 'error', 'published_at',
])]
class SocialPostTarget extends Model
{
    /** @use HasFactory<SocialPostTargetFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SocialTargetStatus::class,
            'provider_state' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SocialPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'social_post_id');
    }

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    /**
     * The words to publish on this account: its own version, or the post's text.
     */
    public function text(): string
    {
        return trim((string) ($this->body_override ?? $this->post->body));
    }
}
