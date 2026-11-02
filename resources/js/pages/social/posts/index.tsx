import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Megaphone,
    Plus,
    Settings2,
} from 'lucide-react';
import { ProviderIcon, SocialStatusBadge } from '@/components/crm/social';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index as socialAccounts } from '@/routes/social-accounts';
import { create, index, show } from '@/routes/social/posts';
import type { SocialPost } from '@/types';

type View = 'queue' | 'drafts' | 'published' | 'attention' | 'calendar';

type Props = {
    posts: SocialPost[];
    view: View;
    month: string;
    counts: Record<Exclude<View, 'calendar'>, number>;
    hasAccounts: boolean;
};

const EMPTY: Record<View, string> = {
    queue: 'Nothing scheduled',
    drafts: 'No drafts',
    published: 'Nothing published yet',
    attention: 'No failed posts',
    calendar: '',
};

function postTime(post: SocialPost): string | null {
    return post.published_at ?? post.scheduled_at;
}

function Providers({ post }: { post: SocialPost }) {
    return (
        <span className="flex items-center gap-1">
            {[...new Set(post.targets.map((target) => target.provider))].map(
                (provider) => (
                    <ProviderIcon key={provider} provider={provider} />
                ),
            )}
        </span>
    );
}

function PostRow({ post }: { post: SocialPost }) {
    const thumbnail = post.media.find((media) => !media.is_video);

    return (
        <li>
            <Link
                href={show(post.id)}
                className="flex items-start gap-3 p-4 transition-colors hover:bg-muted/50"
            >
                {thumbnail ? (
                    <img
                        src={thumbnail.url}
                        alt=""
                        className="size-12 shrink-0 rounded-md object-cover"
                    />
                ) : (
                    <span className="flex size-12 shrink-0 items-center justify-center rounded-md bg-muted">
                        <Megaphone className="size-5 text-muted-foreground" />
                    </span>
                )}
                <div className="min-w-0 flex-1 space-y-1">
                    <p className="line-clamp-2 text-sm">
                        {post.body || (
                            <span className="text-muted-foreground">
                                (no text)
                            </span>
                        )}
                    </p>
                    <p className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        <Providers post={post} />
                        {postTime(post) && (
                            <span>{formatDateTime(postTime(post))}</span>
                        )}
                        {post.campaign && <span>· {post.campaign}</span>}
                    </p>
                </div>
                <SocialStatusBadge
                    status={post.status}
                    label={post.status_label}
                />
            </Link>
        </li>
    );
}

function Calendar({ posts, month }: { posts: SocialPost[]; month: string }) {
    const [year, monthNumber] = month.split('-').map(Number);
    const first = new Date(year, monthNumber - 1, 1);
    const daysInMonth = new Date(year, monthNumber, 0).getDate();
    // Weeks start on Monday.
    const leading = (first.getDay() + 6) % 7;
    const cells = [
        ...Array.from({ length: leading }, () => null),
        ...Array.from({ length: daysInMonth }, (_, day) => day + 1),
    ];
    const byDay = new Map<number, SocialPost[]>();

    posts.forEach((post) => {
        const time = postTime(post);

        if (!time) {
            return;
        }

        const date = new Date(time);

        if (
            date.getFullYear() === year &&
            date.getMonth() === monthNumber - 1
        ) {
            byDay.set(date.getDate(), [
                ...(byDay.get(date.getDate()) ?? []),
                post,
            ]);
        }
    });

    const shift = (months: number) => {
        const target = new Date(year, monthNumber - 1 + months, 1);

        router.get(
            index.url(),
            {
                view: 'calendar',
                month: `${target.getFullYear()}-${String(target.getMonth() + 1).padStart(2, '0')}`,
            },
            { preserveScroll: true },
        );
    };

    const today = new Date();

    return (
        <div className="space-y-3">
            <div className="flex items-center gap-2">
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Previous month"
                    onClick={() => shift(-1)}
                >
                    <ChevronLeft />
                </Button>
                <p className="min-w-36 text-center font-medium">
                    {first.toLocaleDateString('en-IN', {
                        month: 'long',
                        year: 'numeric',
                    })}
                </p>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Next month"
                    onClick={() => shift(1)}
                >
                    <ChevronRight />
                </Button>
            </div>
            <div className="overflow-x-auto">
                <div className="grid min-w-[42rem] grid-cols-7 overflow-hidden rounded-xl border bg-card text-sm">
                    {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(
                        (day) => (
                            <div
                                key={day}
                                className="border-b bg-muted/50 px-2 py-1.5 text-xs font-medium text-muted-foreground"
                            >
                                {day}
                            </div>
                        ),
                    )}
                    {cells.map((day, position) => {
                        const isToday =
                            day !== null &&
                            today.getFullYear() === year &&
                            today.getMonth() === monthNumber - 1 &&
                            today.getDate() === day;

                        return (
                            <div
                                key={position}
                                className="min-h-24 space-y-1 border-b border-l p-1.5 [&:nth-child(7n+1)]:border-l-0"
                            >
                                {day !== null && (
                                    <span
                                        className={cn(
                                            'inline-flex size-6 items-center justify-center rounded-full text-xs',
                                            isToday &&
                                                'bg-primary font-semibold text-primary-foreground',
                                        )}
                                    >
                                        {day}
                                    </span>
                                )}
                                {day !== null &&
                                    (byDay.get(day) ?? []).map((post) => (
                                        <Link
                                            key={post.id}
                                            href={show(post.id)}
                                            className={cn(
                                                'flex items-center gap-1 truncate rounded px-1 py-0.5 text-xs hover:bg-muted',
                                                post.status === 'failed' ||
                                                    post.status ===
                                                        'partially_failed'
                                                    ? 'text-destructive'
                                                    : '',
                                            )}
                                        >
                                            <Providers post={post} />
                                            <span className="truncate">
                                                {new Date(
                                                    postTime(post) ?? '',
                                                ).toLocaleTimeString('en-IN', {
                                                    hour: 'numeric',
                                                    minute: '2-digit',
                                                })}{' '}
                                                {post.body}
                                            </span>
                                        </Link>
                                    ))}
                            </div>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}

export default function SocialPostsIndex({
    posts,
    view,
    month,
    counts,
    hasAccounts,
}: Props) {
    const tabs: { value: View; label: string; count?: number }[] = [
        { value: 'queue', label: 'Scheduled', count: counts.queue },
        { value: 'drafts', label: 'Drafts', count: counts.drafts },
        { value: 'published', label: 'Published' },
        { value: 'attention', label: 'Failed', count: counts.attention },
        { value: 'calendar', label: 'Calendar' },
    ];

    return (
        <>
            <Head title="Social" />

            <div className="mx-auto flex w-full max-w-5xl flex-col gap-5 p-4 sm:p-8">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Social
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Write a promotion once and publish it to Facebook,
                            Instagram, LinkedIn and Threads, now or on a
                            schedule.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild variant="outline" size="icon">
                            <Link
                                href={socialAccounts()}
                                aria-label="Social accounts"
                            >
                                <Settings2 />
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                New post
                            </Link>
                        </Button>
                    </div>
                </div>

                {!hasAccounts && (
                    <div className="rounded-lg bg-muted p-4 text-sm">
                        No social accounts connected yet.{' '}
                        <Link
                            href={socialAccounts()}
                            className="font-medium text-primary hover:underline"
                        >
                            Connect one in settings
                        </Link>{' '}
                        to start publishing.
                    </div>
                )}

                <div
                    role="tablist"
                    aria-label="Posts"
                    className="flex w-fit max-w-full gap-1 overflow-x-auto rounded-lg bg-muted p-1"
                >
                    {tabs.map((tab) => (
                        <button
                            key={tab.value}
                            type="button"
                            role="tab"
                            aria-selected={view === tab.value}
                            onClick={() =>
                                router.get(
                                    index.url(),
                                    tab.value === 'queue'
                                        ? {}
                                        : { view: tab.value },
                                    { preserveScroll: true },
                                )
                            }
                            className={cn(
                                'h-8 shrink-0 rounded-md px-3 text-sm transition-colors',
                                view === tab.value
                                    ? 'bg-card font-medium text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tab.label}
                            {tab.count !== undefined && tab.count > 0 && (
                                <span className="ml-1 text-xs text-muted-foreground">
                                    {tab.count}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                {view === 'calendar' ? (
                    <Calendar posts={posts} month={month} />
                ) : posts.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed bg-card px-6 py-14 text-center">
                        <Megaphone className="size-8 text-muted-foreground" />
                        <p className="font-medium">{EMPTY[view]}</p>
                    </div>
                ) : (
                    <ul className="divide-y overflow-hidden rounded-xl border bg-card shadow-xs">
                        {posts.map((post) => (
                            <PostRow key={post.id} post={post} />
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

SocialPostsIndex.layout = {
    breadcrumbs: [{ title: 'Social', href: index() }],
};
