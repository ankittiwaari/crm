<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * A social network the CRM publishes to. Each connected account belongs to one provider.
 */
enum SocialProvider: string
{
    use HasOptions;

    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case LinkedIn = 'linkedin';
    case Threads = 'threads';

    public function label(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
            self::LinkedIn => 'LinkedIn',
            self::Threads => 'Threads',
        };
    }

    /**
     * The login used to connect accounts of this provider.
     */
    public function network(): SocialNetwork
    {
        return match ($this) {
            self::Facebook, self::Instagram => SocialNetwork::Meta,
            self::LinkedIn => SocialNetwork::LinkedIn,
            self::Threads => SocialNetwork::Threads,
        };
    }

    /**
     * The longest caption the provider accepts.
     */
    public function maxLength(): int
    {
        return match ($this) {
            self::Facebook => 63206,
            self::Instagram => 2200,
            self::LinkedIn => 3000,
            self::Threads => 500,
        };
    }

    /**
     * Most images or videos one post may carry.
     */
    public function maxMedia(): int
    {
        return match ($this) {
            self::Facebook, self::Instagram => 10,
            self::LinkedIn => 9,
            self::Threads => 20,
        };
    }

    public function requiresMedia(): bool
    {
        return $this === self::Instagram;
    }

    public function supportsVideo(): bool
    {
        return $this !== self::LinkedIn;
    }
}
