<?php

namespace App\Services\Social;

/**
 * Signs in to a social network with OAuth and lists the accounts the login can publish to.
 */
interface SocialConnector
{
    public function authorizationUrl(string $state, string $redirectUri): string;

    /**
     * Swap the code from the OAuth callback for tokens and the accounts they unlock.
     *
     * @return list<ConnectedAccount>
     *
     * @throws SocialException
     */
    public function connect(string $code, string $redirectUri): array;
}
