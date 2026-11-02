import { Head, Link, router, setLayoutProps, usePoll } from '@inertiajs/react';
import { ExternalLink, RotateCcw, Trash2, Video } from 'lucide-react';
import { ConfirmDialog } from '@/components/crm/confirm-dialog';
import { ProviderIcon, SocialStatusBadge } from '@/components/crm/social';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { destroy, index, publish, show } from '@/routes/social/posts';
import type { SocialPost } from '@/types';

type Props = {
    post: SocialPost;
};

export default function SocialPostShow({ post }: Props) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Social', href: index() },
            { title: 'Post', href: show(post.id) },
        ],
    });

    const sending = post.status === 'publishing';
    const failed = post.targets.some((target) => target.status === 'failed');

    // Refresh while the queue is still sending to some accounts.
    usePoll(5000, { only: ['post'] }, { autoStart: sending });

    return (
        <>
            <Head title="Social post" />

            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 sm:p-8">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <h1 className="flex items-center gap-2 text-2xl font-semibold tracking-tight">
                            Social post
                            <SocialStatusBadge
                                status={post.status}
                                label={post.status_label}
                            />
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {post.published_at
                                ? `Published ${formatDateTime(post.published_at)}`
                                : sending
                                  ? 'Sending now…'
                                  : `Created ${formatDateTime(post.created_at)}`}
                            {post.campaign && ` · ${post.campaign}`}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {failed && !sending && (
                            <Button
                                onClick={() =>
                                    router.post(
                                        publish.url(post.id),
                                        {},
                                        {
                                            preserveScroll: true,
                                        },
                                    )
                                }
                            >
                                <RotateCcw />
                                Retry failed
                            </Button>
                        )}
                        <ConfirmDialog
                            trigger={
                                <Button
                                    variant="outline"
                                    size="icon"
                                    aria-label="Delete post"
                                >
                                    <Trash2 />
                                </Button>
                            }
                            title="Delete this post from the CRM?"
                            description="It stays on the social networks; only the CRM's copy and its media are removed."
                            confirmLabel="Delete"
                            onConfirm={() =>
                                router.delete(destroy.url(post.id))
                            }
                        />
                    </div>
                </div>

                <section className="space-y-3 rounded-xl border bg-card p-4 shadow-xs">
                    {post.body && (
                        <p className="text-sm whitespace-pre-wrap">
                            {post.body}
                        </p>
                    )}
                    {post.link_url && (
                        <a
                            href={post.link_url}
                            target="_blank"
                            rel="noreferrer"
                            className="block truncate text-sm text-primary hover:underline"
                        >
                            {post.link_url}
                        </a>
                    )}
                    {post.media.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {post.media.map((media) =>
                                media.is_video ? (
                                    <span
                                        key={media.id}
                                        className="flex size-20 items-center justify-center rounded-lg bg-muted"
                                    >
                                        <Video className="size-6 text-muted-foreground" />
                                    </span>
                                ) : (
                                    <img
                                        key={media.id}
                                        src={media.url}
                                        alt={media.name}
                                        className="size-20 rounded-lg object-cover"
                                    />
                                ),
                            )}
                        </div>
                    )}
                </section>

                <ul className="divide-y overflow-hidden rounded-xl border bg-card shadow-xs">
                    {post.targets.map((target) => (
                        <li key={target.id} className="space-y-1 p-4">
                            <div className="flex items-center gap-2">
                                <ProviderIcon provider={target.provider} />
                                <span className="flex-1 truncate font-medium">
                                    {target.account_name}
                                </span>
                                <SocialStatusBadge
                                    status={target.status}
                                    label={target.status_label}
                                />
                                {target.permalink && (
                                    <a
                                        href={target.permalink}
                                        target="_blank"
                                        rel="noreferrer"
                                        aria-label={`View on ${target.provider_label}`}
                                        className="text-muted-foreground hover:text-foreground"
                                    >
                                        <ExternalLink className="size-4" />
                                    </a>
                                )}
                            </div>
                            {target.body_override && (
                                <p className="text-sm whitespace-pre-wrap text-muted-foreground">
                                    {target.body_override}
                                </p>
                            )}
                            {target.error && (
                                <p className="text-sm text-destructive">
                                    {target.error}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>

                <Button asChild variant="link" className="self-start px-0">
                    <Link href={index()}>Back to posts</Link>
                </Button>
            </div>
        </>
    );
}
