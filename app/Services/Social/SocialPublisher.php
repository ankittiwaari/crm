<?php

namespace App\Services\Social;

use App\Models\SocialPostTarget;

/**
 * Publishes a post to one account on one network.
 */
interface SocialPublisher
{
    /**
     * @throws SocialException when the network rejects the post.
     * @throws MediaNotReady when an upload is still processing and publishing should be retried.
     */
    public function publish(SocialPostTarget $target): PublishedPost;
}
