<?php

namespace App\Services\Social\Threads;

use App\Enums\SocialAccountKind;
use App\Enums\SocialProvider;
use App\Services\Social\ConnectedAccount;
use App\Services\Social\SocialConnector;
use App\Services\Social\SocialException;

/**
 * Threads login for your own profile. The short-lived token is swapped for a 60-day one, after
 * which the profile has to be connected again.
 */
class ThreadsConnector implements SocialConnector
{
    /**
     * @var list<string>
     */
    private const array SCOPES = ['threads_basic', 'threads_content_publish'];

    public function __construct(private ThreadsClient $threads) {}

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return 'https://threads.net/oauth/authorize?'.http_build_query([
            'client_id' => config('services.social.threads.client_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'scope' => implode(',', self::SCOPES),
            'response_type' => 'code',
        ]);
    }

    public function connect(string $code, string $redirectUri): array
    {
        $shortLived = $this->threads->oauthPost('oauth/access_token', [
            'client_id' => config('services.social.threads.client_id'),
            'client_secret' => config('services.social.threads.client_secret'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ])->json('access_token');

        if (! is_string($shortLived)) {
            throw new SocialException('Threads did not return an access token.');
        }

        $token = $this->threads->oauthGet('access_token', [
            'grant_type' => 'th_exchange_token',
            'client_secret' => config('services.social.threads.client_secret'),
            'access_token' => $shortLived,
        ]);

        $accessToken = $token->json('access_token');

        if (! is_string($accessToken)) {
            throw new SocialException('Threads did not return a long-lived access token.');
        }

        $profile = $this->threads->get('me', $accessToken, ['fields' => 'id,username,name,threads_profile_picture_url']);

        if (! is_string($profile->json('id'))) {
            throw new SocialException('Threads did not return your profile.');
        }

        return [new ConnectedAccount(
            provider: SocialProvider::Threads,
            kind: SocialAccountKind::Profile,
            externalId: $profile->json('id'),
            name: (string) ($profile->json('name') ?: $profile->json('username') ?: 'Threads profile'),
            accessToken: $accessToken,
            handle: $profile->json('username'),
            avatarUrl: $profile->json('threads_profile_picture_url'),
            tokenExpiresAt: now()->addSeconds((int) $token->json('expires_in', 0)),
        )];
    }
}
