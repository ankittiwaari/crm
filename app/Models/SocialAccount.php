<?php

namespace App\Models;

use App\Enums\SocialAccountKind;
use App\Enums\SocialAccountStatus;
use App\Enums\SocialProvider;
use Carbon\CarbonImmutable;
use Database\Factories\SocialAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One of your own social accounts the CRM can publish to: a Facebook Page, an Instagram business
 * account or a LinkedIn profile.
 *
 * @property int $id
 * @property SocialProvider $provider
 * @property SocialAccountKind $kind
 * @property string $external_id The account's ID at the provider.
 * @property string $name
 * @property string|null $handle
 * @property string|null $avatar_url
 * @property string|null $access_token Encrypted at rest.
 * @property string|null $refresh_token Encrypted at rest.
 * @property CarbonImmutable|null $token_expires_at
 * @property array<string, mixed>|null $meta
 * @property SocialAccountStatus $status
 * @property string|null $last_error
 * @property CarbonImmutable|null $connected_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'provider', 'kind', 'external_id', 'name', 'handle', 'avatar_url', 'access_token', 'refresh_token',
    'token_expires_at', 'meta', 'status', 'last_error', 'connected_at',
])]
#[Hidden(['access_token', 'refresh_token'])]
class SocialAccount extends Model
{
    /** @use HasFactory<SocialAccountFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => SocialProvider::class,
            'kind' => SocialAccountKind::class,
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'meta' => 'array',
            'status' => SocialAccountStatus::class,
            'connected_at' => 'datetime',
        ];
    }

    /**
     * Accounts that can be published to right now.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function connected(Builder $query): Builder
    {
        return $query->where('status', SocialAccountStatus::Connected);
    }

    /**
     * Ask for a fresh login: the provider rejected the stored token.
     */
    public function markNeedsReconnect(string $error): void
    {
        $this->update(['status' => SocialAccountStatus::NeedsReconnect, 'last_error' => $error]);
    }
}
