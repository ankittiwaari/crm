<?php

namespace App\Jobs;

use App\Enums\SocialAccountStatus;
use App\Enums\SocialTargetStatus;
use App\Models\SocialPostTarget;
use App\Services\Social\MediaNotReady;
use App\Services\Social\SocialDrivers;
use App\Services\Social\SocialException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Publishes a post on one account. A network rejecting the post fails it straight away (retrying
 * would not help); a video still processing is checked again every 30 seconds for up to 15 minutes.
 */
class PublishSocialPostTarget implements ShouldQueue
{
    use Queueable;

    public int $tries = 30;

    public int $timeout = 60;

    public int $backoff = 30;

    public function __construct(public SocialPostTarget $target) {}

    public function handle(SocialDrivers $drivers): void
    {
        if ($this->target->status !== SocialTargetStatus::Queued) {
            return;
        }

        $account = $this->target->account;

        if ($account->status !== SocialAccountStatus::Connected) {
            $this->markFailed("{$account->name} needs to be connected again in Settings → Social accounts.");

            return;
        }

        try {
            $published = $drivers->publisher($account->provider)->publish($this->target);
        } catch (MediaNotReady) {
            $this->release(30);

            return;
        } catch (SocialException $exception) {
            if ($exception->needsReconnect) {
                $account->markNeedsReconnect($exception->getMessage());
            }

            $this->markFailed($exception->getMessage());

            return;
        }

        $this->target->update([
            'status' => SocialTargetStatus::Published,
            'provider_post_id' => $published->id,
            'permalink' => $published->permalink,
            'provider_state' => null,
            'error' => null,
            'published_at' => now(),
        ]);

        $this->target->post->refreshStatus();
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed($exception?->getMessage() ?? 'Publishing failed.');
    }

    private function markFailed(string $error): void
    {
        $this->target->update(['status' => SocialTargetStatus::Failed, 'error' => $error]);
        $this->target->post->refreshStatus();
    }
}
