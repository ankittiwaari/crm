<?php

namespace App\Services\Social\Threads;

use App\Services\Social\SocialException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Threads API calls (graph.threads.net). The token goes in the access_token parameter, as the
 * Threads docs show, and Meta's errors are turned into SocialExceptions.
 */
class ThreadsClient
{
    /**
     * Error code for an expired or revoked access token.
     */
    private const int INVALID_TOKEN = 190;

    /**
     * A call to the versioned API, e.g. "me" or "{user-id}/threads".
     *
     * @param  array<string, mixed>  $query
     */
    public function get(string $path, ?string $token, array $query = []): Response
    {
        return $this->send(fn (PendingRequest $http) => $http->get($this->versioned($path), $this->withToken($query, $token)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function post(string $path, ?string $token, array $data = []): Response
    {
        return $this->send(fn (PendingRequest $http) => $http->asForm()->post($this->versioned($path), $this->withToken($data, $token)));
    }

    /**
     * A call to the unversioned OAuth endpoints, e.g. "oauth/access_token".
     *
     * @param  array<string, mixed>  $query
     */
    public function oauthGet(string $path, array $query): Response
    {
        return $this->send(fn (PendingRequest $http) => $http->get($path, $query));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function oauthPost(string $path, array $data): Response
    {
        return $this->send(fn (PendingRequest $http) => $http->asForm()->post($path, $data));
    }

    private function versioned(string $path): string
    {
        return config('services.social.threads.api_version').'/'.ltrim($path, '/');
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function withToken(array $parameters, ?string $token): array
    {
        return filled($token) ? [...$parameters, 'access_token' => $token] : $parameters;
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     */
    private function send(callable $request): Response
    {
        $http = Http::baseUrl(rtrim((string) config('services.social.threads.api_url'), '/'))
            ->acceptJson()
            ->timeout(30)
            ->connectTimeout(5);

        try {
            $response = $request($http);
        } catch (ConnectionException $exception) {
            throw new SocialException('Could not reach Threads: '.$exception->getMessage(), previous: $exception);
        }

        if ($response->failed()) {
            $message = $response->json('error.error_user_msg')
                ?? $response->json('error.message')
                ?? $response->json('error_message')
                ?? 'Threads request failed with status '.$response->status().'.';

            throw new SocialException(trim((string) $message), needsReconnect: $response->json('error.code') === self::INVALID_TOKEN);
        }

        return $response;
    }
}
