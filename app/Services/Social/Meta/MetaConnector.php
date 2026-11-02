<?php

namespace App\Services\Social\Meta;

use App\Enums\SocialAccountKind;
use App\Enums\SocialProvider;
use App\Services\Social\ConnectedAccount;
use App\Services\Social\SocialConnector;
use App\Services\Social\SocialException;

/**
 * Facebook Login for your own Pages. Each Page's token does not expire once it comes from a
 * long-lived user token, and an Instagram business account linked to a Page publishes with it.
 */
class MetaConnector implements SocialConnector
{
    /**
     * @var list<string>
     */
    private const array SCOPES = [
        'pages_show_list',
        'pages_read_engagement',
        'pages_manage_posts',
        'business_management',
        'instagram_basic',
        'instagram_content_publish',
    ];

    public function __construct(private GraphClient $graph) {}

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return "https://www.facebook.com/{$this->graph->version()}/dialog/oauth?".http_build_query([
            'client_id' => config('services.social.meta.client_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'scope' => implode(',', self::SCOPES),
            'response_type' => 'code',
        ]);
    }

    public function connect(string $code, string $redirectUri): array
    {
        $shortLived = $this->graph->get('oauth/access_token', null, [
            'client_id' => config('services.social.meta.client_id'),
            'client_secret' => config('services.social.meta.client_secret'),
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ])->json('access_token');

        $userToken = $this->graph->get('oauth/access_token', null, [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('services.social.meta.client_id'),
            'client_secret' => config('services.social.meta.client_secret'),
            'fb_exchange_token' => $shortLived,
        ])->json('access_token');

        if (! is_string($userToken)) {
            throw new SocialException('Meta did not return an access token.');
        }

        $pages = (array) $this->graph->get('me/accounts', $userToken, [
            'fields' => 'id,name,access_token,picture{url},instagram_business_account{id,username,name,profile_picture_url}',
            'limit' => 100,
        ])->json('data', []);

        $accounts = [];

        foreach ($pages as $page) {
            if (! isset($page['id'], $page['access_token'])) {
                continue;
            }

            $accounts[] = new ConnectedAccount(
                provider: SocialProvider::Facebook,
                kind: SocialAccountKind::Page,
                externalId: (string) $page['id'],
                name: (string) ($page['name'] ?? 'Facebook Page'),
                accessToken: (string) $page['access_token'],
                avatarUrl: $page['picture']['data']['url'] ?? null,
            );

            $instagram = $page['instagram_business_account'] ?? null;

            if (isset($instagram['id'])) {
                $accounts[] = new ConnectedAccount(
                    provider: SocialProvider::Instagram,
                    kind: SocialAccountKind::Business,
                    externalId: (string) $instagram['id'],
                    name: (string) ($instagram['name'] ?? $instagram['username'] ?? 'Instagram'),
                    accessToken: (string) $page['access_token'],
                    handle: $instagram['username'] ?? null,
                    avatarUrl: $instagram['profile_picture_url'] ?? null,
                    meta: ['page_id' => (string) $page['id']],
                );
            }
        }

        if ($accounts === []) {
            throw new SocialException('No Facebook Pages were shared. Log in again and tick the Pages you want to manage.');
        }

        return $accounts;
    }
}
