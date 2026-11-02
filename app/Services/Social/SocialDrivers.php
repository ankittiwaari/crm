<?php

namespace App\Services\Social;

use App\Enums\SocialNetwork;
use App\Enums\SocialProvider;
use App\Services\Social\LinkedIn\LinkedInConnector;
use App\Services\Social\LinkedIn\LinkedInPublisher;
use App\Services\Social\Meta\FacebookPublisher;
use App\Services\Social\Meta\InstagramPublisher;
use App\Services\Social\Meta\MetaConnector;
use Illuminate\Contracts\Container\Container;

/**
 * Picks the connector or publisher for a network.
 */
class SocialDrivers
{
    public function __construct(private Container $container) {}

    public function connector(SocialNetwork $network): SocialConnector
    {
        return $this->container->make(match ($network) {
            SocialNetwork::Meta => MetaConnector::class,
            SocialNetwork::LinkedIn => LinkedInConnector::class,
        });
    }

    public function publisher(SocialProvider $provider): SocialPublisher
    {
        return $this->container->make(match ($provider) {
            SocialProvider::Facebook => FacebookPublisher::class,
            SocialProvider::Instagram => InstagramPublisher::class,
            SocialProvider::LinkedIn => LinkedInPublisher::class,
        });
    }
}
