<?php

namespace App\Actions\Social;

use App\Enums\SocialAccountStatus;
use App\Models\SocialAccount;
use App\Services\Social\ConnectedAccount;

class ConnectSocialAccounts
{
    /**
     * Save the accounts a login gave access to. Reconnecting an account refreshes its token and
     * keeps its post history.
     *
     * @param  list<ConnectedAccount>  $accounts
     * @return list<SocialAccount>
     */
    public function handle(array $accounts): array
    {
        return array_map(fn (ConnectedAccount $account): SocialAccount => SocialAccount::query()->updateOrCreate(
            ['provider' => $account->provider, 'external_id' => $account->externalId],
            [
                'kind' => $account->kind,
                'name' => $account->name,
                'handle' => $account->handle,
                'avatar_url' => $account->avatarUrl,
                'access_token' => $account->accessToken,
                'refresh_token' => $account->refreshToken,
                'token_expires_at' => $account->tokenExpiresAt,
                'meta' => $account->meta ?: null,
                'status' => SocialAccountStatus::Connected,
                'last_error' => null,
                'connected_at' => now(),
            ],
        ), $accounts);
    }
}
