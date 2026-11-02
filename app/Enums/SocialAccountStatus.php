<?php

namespace App\Enums;

enum SocialAccountStatus: string
{
    case Connected = 'connected';
    case NeedsReconnect = 'needs_reconnect';
    case Disconnected = 'disconnected';

    public function label(): string
    {
        return match ($this) {
            self::Connected => 'Connected',
            self::NeedsReconnect => 'Reconnect needed',
            self::Disconnected => 'Disconnected',
        };
    }
}
