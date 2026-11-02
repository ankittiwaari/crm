<?php

namespace App\Services\Social;

final readonly class PublishedPost
{
    public function __construct(public string $id, public ?string $permalink = null) {}
}
