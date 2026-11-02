<?php

namespace App\Enums;

/**
 * A sign-in that connects accounts: one Meta login brings in Facebook Pages and their Instagram accounts.
 */
enum SocialNetwork: string
{
    case Meta = 'meta';
    case LinkedIn = 'linkedin';
    case Threads = 'threads';

    public function label(): string
    {
        return match ($this) {
            self::Meta => 'Facebook & Instagram',
            self::LinkedIn => 'LinkedIn',
            self::Threads => 'Threads',
        };
    }

    /**
     * @return list<SocialProvider>
     */
    public function providers(): array
    {
        return array_values(array_filter(
            SocialProvider::cases(),
            fn (SocialProvider $provider): bool => $provider->network() === $this,
        ));
    }

    /**
     * Whether the app's client ID and secret are in the environment.
     */
    public function isConfigured(): bool
    {
        return filled(config("services.social.{$this->value}.client_id"))
            && filled(config("services.social.{$this->value}.client_secret"));
    }
}
