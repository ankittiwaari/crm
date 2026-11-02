<?php

namespace App\Actions\Social;

use App\Enums\SocialPostStatus;
use App\Enums\SocialTargetStatus;
use App\Models\SocialMedia;
use App\Models\SocialPost;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SaveSocialPost
{
    /**
     * Create or update a draft or scheduled post: its text, the accounts it goes to (each with an
     * optional own wording) and its media, stored privately.
     *
     * @param  array{body: ?string, link_url: ?string, campaign: ?string, status: SocialPostStatus, scheduled_at: ?string}  $attributes
     * @param  array<int, ?string>  $targets  Account id => its own wording, or null to use the post's text.
     * @param  list<UploadedFile>  $uploads
     * @param  list<int>  $removeMedia
     */
    public function handle(
        array $attributes,
        array $targets,
        array $uploads = [],
        array $removeMedia = [],
        ?SocialPost $post = null,
        ?User $user = null,
    ): SocialPost {
        if ($post !== null && ! $post->status->isEditable()) {
            throw new RuntimeException('Posts that have been sent cannot be changed.');
        }

        $stored = [];

        try {
            return DB::transaction(function () use ($attributes, $targets, $uploads, $removeMedia, $post, $user, &$stored): SocialPost {
                $post ??= new SocialPost(['user_id' => $user?->id]);
                $post->fill($attributes)->save();

                $post->targets()->whereNotIn('social_account_id', array_keys($targets))->delete();

                foreach ($targets as $accountId => $override) {
                    $post->targets()->updateOrCreate(
                        ['social_account_id' => $accountId],
                        ['body_override' => filled($override) ? $override : null, 'status' => SocialTargetStatus::Pending],
                    );
                }

                $post->media()->whereKey($removeMedia)->get()->each(fn (SocialMedia $media) => $this->deleteMedia($media));

                $sort = (int) $post->media()->max('sort');

                foreach ($uploads as $upload) {
                    $path = $upload->store('social', 'local');

                    if ($path === false) {
                        throw new RuntimeException('Could not store the upload.');
                    }

                    $stored[] = $path;

                    $post->media()->create([
                        'path' => $path,
                        'original_name' => $upload->getClientOriginalName(),
                        'mime_type' => (string) $upload->getMimeType(),
                        'size' => (int) $upload->getSize(),
                        'sort' => ++$sort,
                    ]);
                }

                return $post;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($stored);

            throw $exception;
        }
    }

    public function delete(SocialPost $post): void
    {
        $post->media->each(fn (SocialMedia $media) => $this->deleteMedia($media));
        $post->delete();
    }

    private function deleteMedia(SocialMedia $media): void
    {
        Storage::disk('local')->delete($media->path);
        $media->delete();
    }
}
