<?php

namespace App\Services\Social\LinkedIn;

use App\Enums\SocialAccountKind;
use App\Models\SocialMedia;
use App\Models\SocialPostTarget;
use App\Services\Social\PublishedPost;
use App\Services\Social\SocialException;
use App\Services\Social\SocialPublisher;
use Illuminate\Support\Facades\Storage;

/**
 * Publishes text and image posts through LinkedIn's Posts API. Images are uploaded first and
 * referenced by their URN.
 */
class LinkedInPublisher implements SocialPublisher
{
    public function __construct(private LinkedInClient $linkedIn) {}

    public function publish(SocialPostTarget $target): PublishedPost
    {
        $account = $target->account;
        $token = (string) $account->access_token;

        if ($account->token_expires_at?->isPast()) {
            throw new SocialException('The LinkedIn login has expired. Connect the account again.', needsReconnect: true);
        }

        $author = $account->kind === SocialAccountKind::Organization
            ? "urn:li:organization:{$account->external_id}"
            : "urn:li:person:{$account->external_id}";

        $text = $target->text();

        if (filled($target->post->link_url)) {
            $text = trim($text."\n\n".$target->post->link_url);
        }

        $images = $target->post->media->map(fn (SocialMedia $media): string => $this->upload($media, $author, $token))->values();

        $response = $this->linkedIn->send(fn () => $this->linkedIn->rest($token)->post('posts', array_filter([
            'author' => $author,
            'commentary' => self::escape($text),
            'visibility' => 'PUBLIC',
            'distribution' => [
                'feedDistribution' => 'MAIN_FEED',
                'targetEntities' => [],
                'thirdPartyDistributionChannels' => [],
            ],
            'content' => match ($images->count()) {
                0 => null,
                1 => ['media' => ['id' => $images->first()]],
                default => ['multiImage' => ['images' => $images->map(fn (string $id): array => ['id' => $id])->all()]],
            },
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ], fn (mixed $value): bool => $value !== null)));

        $urn = $response->header('x-restli-id');

        if ($urn === '') {
            throw new SocialException('LinkedIn did not return a post id.');
        }

        return new PublishedPost($urn, "https://www.linkedin.com/feed/update/{$urn}/");
    }

    /**
     * LinkedIn's "little text" format treats these characters as markup unless escaped.
     */
    public static function escape(string $text): string
    {
        return (string) preg_replace('/([\\\\|{}@\[\]()<>#*_~])/', '\\\\$1', $text);
    }

    private function upload(SocialMedia $media, string $author, string $token): string
    {
        $upload = $this->linkedIn->send(fn () => $this->linkedIn->rest($token)->post('images?action=initializeUpload', [
            'initializeUploadRequest' => ['owner' => $author],
        ]));

        $url = $upload->json('value.uploadUrl');
        $image = $upload->json('value.image');

        if (! is_string($url) || ! is_string($image)) {
            throw new SocialException('LinkedIn did not accept the image upload.');
        }

        $this->linkedIn->send(fn () => $this->linkedIn->http($token)
            ->withBody((string) Storage::disk('local')->get($media->path), $media->mime_type)
            ->put($url));

        return $image;
    }
}
