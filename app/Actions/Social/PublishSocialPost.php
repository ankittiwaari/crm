<?php

namespace App\Actions\Social;

use App\Enums\SocialPostStatus;
use App\Enums\SocialTargetStatus;
use App\Jobs\PublishSocialPostTarget;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use Illuminate\Support\Facades\DB;

class PublishSocialPost
{
    /**
     * Send a post to every account it has not reached yet. Used for "publish now", for scheduled
     * posts whose time has come, and to retry the accounts that failed.
     *
     * @return int How many accounts were queued.
     */
    public function handle(SocialPost $post): int
    {
        return DB::transaction(function () use ($post): int {
            $targets = $post->targets()
                ->whereIn('status', [SocialTargetStatus::Pending, SocialTargetStatus::Failed])
                ->get();

            if ($targets->isEmpty()) {
                return 0;
            }

            $post->update(['status' => SocialPostStatus::Publishing]);

            $targets->each(function (SocialPostTarget $target): void {
                $target->update(['status' => SocialTargetStatus::Queued, 'error' => null]);

                PublishSocialPostTarget::dispatch($target)->afterCommit();
            });

            return $targets->count();
        });
    }
}
