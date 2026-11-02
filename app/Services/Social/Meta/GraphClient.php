<?php

namespace App\Services\Social\Meta;

use App\Services\Social\SocialException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Meta Graph API calls shared by the Facebook and Instagram drivers.
 */
class GraphClient
{
    /**
     * Graph error code for an expired or revoked access token.
     */
    private const int INVALID_TOKEN = 190;

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(string $path, ?string $token, array $query = []): Response
    {
        return $this->send($token, fn (PendingRequest $http) => $http->get($path, $query));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function post(string $path, ?string $token, array $data = []): Response
    {
        return $this->send($token, fn (PendingRequest $http) => $http->post($path, $data));
    }

    public function version(): string
    {
        return (string) config('services.social.meta.graph_version');
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     */
    private function send(?string $token, callable $request): Response
    {
        $http = Http::baseUrl(rtrim((string) config('services.social.meta.graph_url'), '/').'/'.$this->version())
            ->acceptJson()
            ->timeout(30)
            ->connectTimeout(5)
            ->when(filled($token), fn (PendingRequest $http) => $http->withToken((string) $token));

        try {
            $response = $request($http);
        } catch (ConnectionException $exception) {
            throw new SocialException('Could not reach Meta: '.$exception->getMessage(), previous: $exception);
        }

        if ($response->failed()) {
            $message = $response->json('error.error_user_msg')
                ?? $response->json('error.message')
                ?? 'Meta request failed with status '.$response->status().'.';

            throw new SocialException(trim((string) $message), needsReconnect: $response->json('error.code') === self::INVALID_TOKEN);
        }

        return $response;
    }
}
