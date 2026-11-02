<?php

namespace App\Services\Social\Meta;

use App\Models\SocialMedia;
use App\Models\SocialPostTarget;
use App\Services\Social\PublishedPost;
use App\Services\Social\SocialException;
use App\Services\Social\SocialPublisher;

/**
 * Publishes to a Facebook Page: text and link posts, photos (one or several) or a single video.
 */
class FacebookPublisher implements SocialPublisher
{
    public function __construct(private GraphClient $graph) {}

    public function publish(SocialPostTarget $target): PublishedPost
    {
        $page = $target->account->external_id;
        $token = $target->account->access_token;
        $media = $target->post->media;
        $link = $target->post->link_url;
        $message = $media->isNotEmpty() && filled($link) ? trim($target->text()."\n\n".$link) : $target->text();

        $video = $media->first(fn (SocialMedia $item): bool => $item->isVideo());

        if ($video !== null) {
            $id = $this->graph->post("{$page}/videos", $token, [
                'file_url' => $video->publicUrl(),
                'description' => $message,
            ])->json('id');
        } elseif ($media->count() === 1) {
            $id = $this->graph->post("{$page}/photos", $token, [
                'url' => $media->first()->publicUrl(),
                'message' => $message,
            ])->json('post_id');
        } else {
            $attached = $media->map(fn (SocialMedia $image): array => ['media_fbid' => $this->graph->post("{$page}/photos", $token, [
                'url' => $image->publicUrl(),
                'published' => false,
            ])->json('id')])->values()->all();

            $id = $this->graph->post("{$page}/feed", $token, array_filter([
                'message' => $message,
                'link' => $attached === [] ? $link : null,
                'attached_media' => $attached ?: null,
            ]))->json('id');
        }

        if (! is_string($id) || $id === '') {
            throw new SocialException('Facebook did not return a post id.');
        }

        return new PublishedPost($id, $this->permalink($id, $token));
    }

    private function permalink(string $id, ?string $token): ?string
    {
        try {
            $url = $this->graph->get($id, $token, ['fields' => 'permalink_url'])->json('permalink_url');
        } catch (SocialException) {
            return null;
        }

        if (! is_string($url)) {
            return null;
        }

        return str_starts_with($url, 'http') ? $url : 'https://www.facebook.com'.$url;
    }
}
