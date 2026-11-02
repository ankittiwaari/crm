<?php

namespace App\Services\Social\LinkedIn;

use App\Services\Social\SocialException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * LinkedIn REST and OAuth calls, with LinkedIn's errors turned into SocialExceptions.
 */
class LinkedInClient
{
    public const string OAUTH_URL = 'https://www.linkedin.com/oauth/v2';

    public const string API_URL = 'https://api.linkedin.com';

    /**
     * A request to the versioned REST API (https://api.linkedin.com/rest/...).
     */
    public function rest(string $token): PendingRequest
    {
        return $this->http($token)
            ->baseUrl(self::API_URL.'/rest')
            ->withHeaders([
                'LinkedIn-Version' => (string) config('services.social.linkedin.api_version'),
                'X-Restli-Protocol-Version' => '2.0.0',
            ]);
    }

    public function http(?string $token = null): PendingRequest
    {
        return Http::acceptJson()
            ->timeout(30)
            ->connectTimeout(5)
            ->when(filled($token), fn (PendingRequest $http) => $http->withToken((string) $token));
    }

    /**
     * @param  callable(): Response  $request
     */
    public function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $exception) {
            throw new SocialException('Could not reach LinkedIn: '.$exception->getMessage(), previous: $exception);
        }

        if ($response->failed()) {
            $message = $response->json('message')
                ?? $response->json('error_description')
                ?? 'LinkedIn request failed with status '.$response->status().'.';

            throw new SocialException(trim((string) $message), needsReconnect: $response->status() === 401);
        }

        return $response;
    }
}
