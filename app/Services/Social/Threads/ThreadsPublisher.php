<?php

namespace App\Services\Social\Threads;

use App\Models\SocialMedia;
use App\Models\SocialPostTarget;
use App\Services\Social\MediaNotReady;
use App\Services\Social\PublishedPost;
use App\Services\Social\SocialException;
use App\Services\Social\SocialPublisher;

/**
 * Publishes to a Threads profile in two steps, like Instagram: Threads downloads the media into a
 * container, then the container is published. The container is remembered on the target so a
 * video still processing is checked again instead of being uploaded twice.
 */
class ThreadsPublisher implements SocialPublisher
{
    public function __construct(private ThreadsClient $threads) {}

    public function publish(SocialPostTarget $target): PublishedPost
    {
        $account = $target->account;
        $token = $account->access_token;

        if ($account->token_expires_at?->isPast()) {
            throw new SocialException('The Threads login has expired. Connect the account again.', needsReconnect: true);
        }

        $containerId = $target->provider_state['container_id'] ?? null;

        if ($containerId === null) {
            $containerId = $this->createContainer($target, $account->external_id, $token);
            $target->update(['provider_state' => ['container_id' => $containerId]]);
        }

        $container = $this->threads->get($containerId, $token, ['fields' => 'status,error_message']);

        if ($container->json('status') === 'IN_PROGRESS') {
            throw new MediaNotReady('Threads is still processing the media.');
        }

        if (in_array($container->json('status'), ['ERROR', 'EXPIRED'], true)) {
            $target->update(['provider_state' => null]);

            throw new SocialException('Threads could not process the media'.($container->json('error_message') ? ' ('.$container->json('error_message').')' : '').'. Check the format and size, then retry.');
        }

        $id = $this->threads->post("{$account->external_id}/threads_publish", $token, ['creation_id' => $containerId])->json('id');

        if (! is_string($id) || $id === '') {
            throw new SocialException('Threads did not return a post id.');
        }

        try {
            $permalink = $this->threads->get($id, $token, ['fields' => 'permalink'])->json('permalink');
        } catch (SocialException) {
            $permalink = null;
        }

        return new PublishedPost($id, is_string($permalink) ? $permalink : null);
    }

    /**
     * A text post carries the link as a preview card; a post with media gets the link in its text.
     */
    private function createContainer(SocialPostTarget $target, string $user, ?string $token): string
    {
        $media = $target->post->media;
        $link = $target->post->link_url;

        if ($media->isEmpty()) {
            $data = array_filter([
                'media_type' => 'TEXT',
                'text' => $target->text(),
                'link_attachment' => $link,
            ], filled(...));
        } else {
            $text = filled($link) ? trim($target->text()."\n\n".$link) : $target->text();

            if ($media->count() === 1) {
                $data = [...$this->item($media->first()), 'text' => $text];
            } else {
                $children = $media->map(fn (SocialMedia $item): string => $this->id(
                    $this->threads->post("{$user}/threads", $token, [...$this->item($item), 'is_carousel_item' => 'true'])->json('id'),
                ))->implode(',');

                $data = ['media_type' => 'CAROUSEL', 'children' => $children, 'text' => $text];
            }
        }

        return $this->id($this->threads->post("{$user}/threads", $token, $data)->json('id'));
    }

    /**
     * @return array<string, string>
     */
    private function item(SocialMedia $media): array
    {
        return $media->isVideo()
            ? ['media_type' => 'VIDEO', 'video_url' => $media->publicUrl()]
            : ['media_type' => 'IMAGE', 'image_url' => $media->publicUrl()];
    }

    private function id(mixed $id): string
    {
        if (! is_string($id) || $id === '') {
            throw new SocialException('Threads did not accept the post.');
        }

        return $id;
    }
}
