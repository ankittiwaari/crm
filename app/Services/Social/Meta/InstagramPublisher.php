<?php

namespace App\Services\Social\Meta;

use App\Models\SocialMedia;
use App\Models\SocialPostTarget;
use App\Services\Social\MediaNotReady;
use App\Services\Social\PublishedPost;
use App\Services\Social\SocialException;
use App\Services\Social\SocialPublisher;

/**
 * Publishes to an Instagram business account in two steps: Instagram downloads the media into a
 * container, then the container is published. Videos take a while to process, so the container
 * is remembered on the target and publishing is retried until it is ready.
 */
class InstagramPublisher implements SocialPublisher
{
    public function __construct(private GraphClient $graph) {}

    public function publish(SocialPostTarget $target): PublishedPost
    {
        $account = $target->account->external_id;
        $token = $target->account->access_token;
        $containerId = $target->provider_state['container_id'] ?? null;

        if ($containerId === null) {
            $containerId = $this->createContainer($target, $account, $token);
            $target->update(['provider_state' => ['container_id' => $containerId]]);
        }

        $status = $this->graph->get($containerId, $token, ['fields' => 'status_code'])->json('status_code');

        if ($status === 'IN_PROGRESS') {
            throw new MediaNotReady('Instagram is still processing the media.');
        }

        if ($status === 'ERROR' || $status === 'EXPIRED') {
            $target->update(['provider_state' => null]);

            throw new SocialException('Instagram could not process the media. Check the format and size, then retry.');
        }

        $id = $this->graph->post("{$account}/media_publish", $token, ['creation_id' => $containerId])->json('id');

        if (! is_string($id) || $id === '') {
            throw new SocialException('Instagram did not return a post id.');
        }

        try {
            $permalink = $this->graph->get($id, $token, ['fields' => 'permalink'])->json('permalink');
        } catch (SocialException) {
            $permalink = null;
        }

        return new PublishedPost($id, is_string($permalink) ? $permalink : null);
    }

    private function createContainer(SocialPostTarget $target, string $account, ?string $token): string
    {
        $media = $target->post->media;

        if ($media->isEmpty()) {
            throw new SocialException('Instagram posts need at least one image or video.');
        }

        if ($media->count() === 1) {
            $data = [...$this->item($media->first(), carousel: false), 'caption' => $target->text()];
        } else {
            $children = $media->map(fn (SocialMedia $item): string => (string) $this->graph
                ->post("{$account}/media", $token, $this->item($item, carousel: true))
                ->json('id'))->implode(',');

            $data = ['media_type' => 'CAROUSEL', 'children' => $children, 'caption' => $target->text()];
        }

        $id = $this->graph->post("{$account}/media", $token, $data)->json('id');

        if (! is_string($id) || $id === '') {
            throw new SocialException('Instagram did not accept the media.');
        }

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function item(SocialMedia $media, bool $carousel): array
    {
        $item = $media->isVideo()
            ? ['media_type' => $carousel ? 'VIDEO' : 'REELS', 'video_url' => $media->publicUrl()]
            : ['image_url' => $media->publicUrl()];

        return $carousel ? [...$item, 'is_carousel_item' => true] : $item;
    }
}
