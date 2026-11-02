<?php

namespace App\Services\Social;

use App\Enums\SocialAccountKind;
use App\Enums\SocialProvider;
use Carbon\CarbonImmutable;

/**
 * An account a login gave the CRM access to, ready to be saved.
 */
final readonly class ConnectedAccount
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public SocialProvider $provider,
        public SocialAccountKind $kind,
        public string $externalId,
        public string $name,
        public string $accessToken,
        public ?string $handle = null,
        public ?string $avatarUrl = null,
        public ?string $refreshToken = null,
        public ?CarbonImmutable $tokenExpiresAt = null,
        public array $meta = [],
    ) {}
}
