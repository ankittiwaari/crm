<?php

namespace App\Enums;

enum SocialTargetStatus: string
{
    case Pending = 'pending';
    case Queued = 'queued';
    case Published = 'published';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting',
            self::Queued => 'Sending',
            self::Published => 'Published',
            self::Failed => 'Failed',
        };
    }
}
