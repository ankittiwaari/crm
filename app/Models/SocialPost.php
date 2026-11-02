<?php

namespace App\Models;

use App\Enums\SocialPostStatus;
use App\Enums\SocialTargetStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SocialPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A promotion written once and published to one or more social accounts, now or at a set time.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $body
 * @property string|null $link_url
 * @property string|null $campaign
 * @property SocialPostStatus $status
 * @property CarbonImmutable|null $scheduled_at
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'body', 'link_url', 'campaign', 'status', 'scheduled_at', 'published_at'])]
class SocialPost extends Model
{
    /** @use HasFactory<SocialPostFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SocialPostStatus::class,
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<SocialPostTarget, $this>
     */
    public function targets(): HasMany
    {
        return $this->hasMany(SocialPostTarget::class);
    }

    /**
     * @return HasMany<SocialMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(SocialMedia::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * Scheduled posts whose time has come.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function due(Builder $query): Builder
    {
        return $query->where('status', SocialPostStatus::Scheduled)->where('scheduled_at', '<=', now());
    }

    /**
     * Work out the post's status from its targets once they have been sent.
     */
    public function refreshStatus(): void
    {
        $statuses = $this->targets()->pluck('status');

        if ($statuses->isEmpty() || $statuses->contains(SocialTargetStatus::Queued) || $statuses->contains(SocialTargetStatus::Pending)) {
            return;
        }

        $published = $statuses->filter(fn (SocialTargetStatus $status): bool => $status === SocialTargetStatus::Published)->count();

        $this->update([
            'status' => match (true) {
                $published === $statuses->count() => SocialPostStatus::Published,
                $published === 0 => SocialPostStatus::Failed,
                default => SocialPostStatus::PartiallyFailed,
            },
            'published_at' => $published > 0 ? ($this->published_at ?? now()) : null,
        ]);
    }
}
