<?php

namespace App\Services\Social;

use RuntimeException;
use Throwable;

/**
 * A social network rejected a request, or the integration is not set up. When the stored token is
 * no longer valid, the account has to be connected again.
 */
class SocialException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $needsReconnect = false, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
