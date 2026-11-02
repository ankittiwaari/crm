<?php

namespace App\Console\Commands;

use App\Actions\Social\PublishSocialPost;
use App\Models\SocialPost;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('crm:social-publish-due')]
#[Description('Publish scheduled social posts whose time has come')]
class PublishDueSocialPosts extends Command
{
    public function handle(PublishSocialPost $publish): int
    {
        $posts = SocialPost::query()->due()->get();

        $posts->each(fn (SocialPost $post) => $publish->handle($post));

        $this->components->twoColumnDetail('Posts sent', (string) $posts->count());

        return self::SUCCESS;
    }
}
