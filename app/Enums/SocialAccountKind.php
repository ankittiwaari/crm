<?php

namespace App\Enums;

enum SocialAccountKind: string
{
    case Page = 'page';
    case Business = 'business';
    case Profile = 'profile';
    case Organization = 'organization';

    public function label(): string
    {
        return match ($this) {
            self::Page => 'Page',
            self::Business => 'Business account',
            self::Profile => 'Personal profile',
            self::Organization => 'Company page',
        };
    }
}
