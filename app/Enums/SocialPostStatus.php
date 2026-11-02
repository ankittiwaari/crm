<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum SocialPostStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Publishing = 'publishing';
    case Published = 'published';
    case PartiallyFailed = 'partially_failed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Scheduled => 'Scheduled',
            self::Publishing => 'Publishing',
            self::Published => 'Published',
            self::PartiallyFailed => 'Partly failed',
            self::Failed => 'Failed',
        };
    }

    /**
     * Posts that can still be changed: nothing has gone out yet.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Scheduled], true);
    }
}
