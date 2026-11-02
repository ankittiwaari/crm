<?php

namespace App\Services\Social\LinkedIn;

use App\Enums\SocialAccountKind;
use App\Enums\SocialProvider;
use App\Services\Social\ConnectedAccount;
use App\Services\Social\SocialConnector;
use App\Services\Social\SocialException;

/**
 * "Sign In with LinkedIn" plus "Share on LinkedIn", which lets the CRM post as your own profile.
 * Tokens last 60 days, after which the profile has to be connected again.
 */
class LinkedInConnector implements SocialConnector
{
    public function __construct(private LinkedInClient $linkedIn) {}

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return LinkedInClient::OAUTH_URL.'/authorization?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.social.linkedin.client_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'scope' => 'openid profile w_member_social',
        ]);
    }

    public function connect(string $code, string $redirectUri): array
    {
        $token = $this->linkedIn->send(fn () => $this->linkedIn->http()->asForm()->post(LinkedInClient::OAUTH_URL.'/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => config('services.social.linkedin.client_id'),
            'client_secret' => config('services.social.linkedin.client_secret'),
        ]));

        $accessToken = $token->json('access_token');

        if (! is_string($accessToken)) {
            throw new SocialException('LinkedIn did not return an access token.');
        }

        $profile = $this->linkedIn->send(fn () => $this->linkedIn->http($accessToken)->get(LinkedInClient::API_URL.'/v2/userinfo'));

        if (! is_string($profile->json('sub'))) {
            throw new SocialException('LinkedIn did not return your profile.');
        }

        return [new ConnectedAccount(
            provider: SocialProvider::LinkedIn,
            kind: SocialAccountKind::Profile,
            externalId: $profile->json('sub'),
            name: (string) ($profile->json('name') ?? 'LinkedIn profile'),
            accessToken: $accessToken,
            avatarUrl: $profile->json('picture'),
            refreshToken: $token->json('refresh_token'),
            tokenExpiresAt: now()->addSeconds((int) $token->json('expires_in', 0)),
        )];
    }
}
