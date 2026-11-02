import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import {
    CalendarClock,
    ImagePlus,
    Save,
    Send,
    Settings2,
    Video,
    X,
} from 'lucide-react';
import type { ChangeEvent, FormEvent } from 'react';
import { useMemo } from 'react';
import { Field } from '@/components/crm/field';
import { ProviderIcon } from '@/components/crm/social';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { index as socialAccounts } from '@/routes/social-accounts';
import { create, edit, index, store, update } from '@/routes/social/posts';
import type { SocialAccount, SocialPost } from '@/types';

type Props = {
    post: SocialPost | null;
    accounts: SocialAccount[];
};

type Intent = 'draft' | 'schedule' | 'publish';

/**
 * An ISO timestamp as the value of a datetime-local input, in the viewer's timezone.
 */
function toLocalInput(value: string | null): string {
    if (!value) {
        return '';
    }

    const date = new Date(value);
    const offset = date.getTimezoneOffset() * 60_000;

    return new Date(date.getTime() - offset).toISOString().slice(0, 16);
}

function CharacterCount({ length, max }: { length: number; max: number }) {
    return (
        <span
            className={cn(
                'tabular-nums',
                length > max ? 'font-semibold text-destructive' : '',
            )}
        >
            {length.toLocaleString('en-IN')}/{max.toLocaleString('en-IN')}
        </span>
    );
}

export default function SocialPostForm({ post, accounts }: Props) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Social', href: index() },
            post
                ? { title: 'Edit post', href: edit(post.id) }
                : { title: 'New post', href: create() },
        ],
    });

    const form = useForm({
        intent: 'draft' as Intent,
        body: post?.body ?? '',
        link_url: post?.link_url ?? '',
        campaign: post?.campaign ?? '',
        scheduled_at: toLocalInput(post?.scheduled_at ?? null),
        account_ids: post?.targets.map((target) => target.account_id) ?? [],
        overrides: Object.fromEntries(
            (post?.targets ?? [])
                .filter((target) => target.body_override)
                .map((target) => [target.account_id, target.body_override]),
        ) as Record<number, string>,
        media: [] as File[],
        remove_media: [] as number[],
    });
    const { data, setData, errors, processing } = form;
    const fieldErrors = errors as Record<string, string | undefined>;
    const mediaError =
        fieldErrors.media ??
        Object.entries(fieldErrors).find(([key]) =>
            key.startsWith('media.'),
        )?.[1];

    const selected = accounts.filter((account) =>
        data.account_ids.includes(account.id),
    );
    const existingMedia = (post?.media ?? []).filter(
        (media) => !data.remove_media.includes(media.id),
    );
    const newPreviews = useMemo(
        () =>
            data.media.map((file) => ({
                url: URL.createObjectURL(file),
                isVideo: file.type.startsWith('video/'),
                name: file.name,
            })),
        [data.media],
    );

    const toggleAccount = (id: number) =>
        setData(
            'account_ids',
            data.account_ids.includes(id)
                ? data.account_ids.filter((accountId) => accountId !== id)
                : [...data.account_ids, id],
        );

    const toggleOverride = (account: SocialAccount) => {
        const overrides = { ...data.overrides };

        if (account.id in overrides) {
            delete overrides[account.id];
        } else {
            overrides[account.id] = data.body;
        }

        setData('overrides', overrides);
    };

    const addFiles = (event: ChangeEvent<HTMLInputElement>) => {
        setData('media', [
            ...data.media,
            ...Array.from(event.target.files ?? []),
        ]);
        event.target.value = '';
    };

    const submit = (intent: Intent) => (event?: FormEvent) => {
        event?.preventDefault();
        form.transform((values) => ({
            ...values,
            intent,
            overrides: Object.fromEntries(
                Object.entries(values.overrides).filter(([id]) =>
                    values.account_ids.includes(Number(id)),
                ),
            ),
            ...(post ? { _method: 'put' } : {}),
        }));
        form.post(post ? update.url(post.id) : store.url(), {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const title = post ? 'Edit post' : 'New post';

    if (accounts.length === 0) {
        return (
            <>
                <Head title={title} />
                <div className="mx-auto flex w-full max-w-2xl flex-col items-center gap-3 p-8 text-center">
                    <Settings2 className="size-8 text-muted-foreground" />
                    <p className="font-medium">Connect an account first</p>
                    <p className="text-sm text-muted-foreground">
                        Link your Facebook Page, Instagram, LinkedIn or
                        Threads in settings, then come back to write your
                        post.
                    </p>
                    <Button asChild>
                        <Link href={socialAccounts()}>Social accounts</Link>
                    </Button>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={title} />

            <form
                onSubmit={submit('draft')}
                className="mx-auto grid w-full max-w-6xl gap-6 p-4 sm:p-8 lg:grid-cols-[minmax(0,1fr)_20rem]"
            >
                <div className="space-y-6">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {title}
                    </h1>

                    <fieldset className="space-y-2">
                        <legend className="text-sm font-medium">Post to</legend>
                        <div className="flex flex-wrap gap-2">
                            {accounts.map((account) => {
                                const active = data.account_ids.includes(
                                    account.id,
                                );

                                return (
                                    <button
                                        key={account.id}
                                        type="button"
                                        aria-pressed={active}
                                        onClick={() =>
                                            toggleAccount(account.id)
                                        }
                                        className={cn(
                                            'inline-flex h-9 items-center gap-2 rounded-full border px-3 text-sm transition-colors',
                                            active
                                                ? 'border-primary bg-primary/5 font-medium'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        <ProviderIcon
                                            provider={account.provider}
                                        />
                                        {account.name}
                                    </button>
                                );
                            })}
                        </div>
                        <InputError
                            message={
                                fieldErrors.account_ids ??
                                fieldErrors['account_ids.0']
                            }
                        />
                    </fieldset>

                    <Field
                        id="post_body"
                        label="Post"
                        error={errors.body}
                        hint={
                            selected.length > 0 && (
                                <span className="flex flex-wrap gap-x-3 gap-y-1">
                                    {selected
                                        .filter(
                                            (account) =>
                                                !(account.id in data.overrides),
                                        )
                                        .map((account) => (
                                            <span
                                                key={account.id}
                                                className="inline-flex items-center gap-1"
                                            >
                                                <ProviderIcon
                                                    provider={account.provider}
                                                    className="size-3"
                                                />
                                                <CharacterCount
                                                    length={data.body.length}
                                                    max={account.max_length}
                                                />
                                            </span>
                                        ))}
                                </span>
                            )
                        }
                    >
                        <Textarea
                            id="post_body"
                            rows={7}
                            value={data.body}
                            onChange={(e) => setData('body', e.target.value)}
                            placeholder="What are you promoting?"
                        />
                    </Field>

                    {selected.length > 0 && (
                        <div className="space-y-3">
                            {selected.map((account) => {
                                const customised = account.id in data.overrides;

                                return (
                                    <div
                                        key={account.id}
                                        className="space-y-2 rounded-lg border p-3"
                                    >
                                        <div className="flex items-center justify-between gap-2 text-sm">
                                            <span className="flex items-center gap-2 font-medium">
                                                <ProviderIcon
                                                    provider={account.provider}
                                                />
                                                {account.name}
                                            </span>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    toggleOverride(account)
                                                }
                                            >
                                                {customised
                                                    ? 'Use main text'
                                                    : 'Customise'}
                                            </Button>
                                        </div>
                                        {customised && (
                                            <>
                                                <Textarea
                                                    aria-label={`Text for ${account.name}`}
                                                    rows={4}
                                                    value={
                                                        data.overrides[
                                                            account.id
                                                        ] ?? ''
                                                    }
                                                    onChange={(e) =>
                                                        setData('overrides', {
                                                            ...data.overrides,
                                                            [account.id]:
                                                                e.target.value,
                                                        })
                                                    }
                                                />
                                                <p className="text-xs text-muted-foreground">
                                                    <CharacterCount
                                                        length={
                                                            (
                                                                data.overrides[
                                                                    account.id
                                                                ] ?? ''
                                                            ).length
                                                        }
                                                        max={account.max_length}
                                                    />
                                                </p>
                                                <InputError
                                                    message={
                                                        fieldErrors[
                                                            `overrides.${account.id}`
                                                        ]
                                                    }
                                                />
                                            </>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    )}

                    <div className="space-y-2">
                        <p className="text-sm font-medium">Images or video</p>
                        <div className="flex flex-wrap gap-3">
                            {existingMedia.map((media) => (
                                <div
                                    key={media.id}
                                    className="relative size-24 overflow-hidden rounded-lg border bg-muted"
                                >
                                    {media.is_video ? (
                                        <Video className="m-auto mt-8 size-8 text-muted-foreground" />
                                    ) : (
                                        <img
                                            src={media.url}
                                            alt={media.name}
                                            className="size-full object-cover"
                                        />
                                    )}
                                    <button
                                        type="button"
                                        aria-label={`Remove ${media.name}`}
                                        onClick={() =>
                                            setData('remove_media', [
                                                ...data.remove_media,
                                                media.id,
                                            ])
                                        }
                                        className="absolute top-1 right-1 rounded-full bg-background/90 p-0.5 shadow"
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                </div>
                            ))}
                            {newPreviews.map((preview, position) => (
                                <div
                                    key={preview.url}
                                    className="relative size-24 overflow-hidden rounded-lg border bg-muted"
                                >
                                    {preview.isVideo ? (
                                        <video
                                            src={preview.url}
                                            className="size-full object-cover"
                                            muted
                                        />
                                    ) : (
                                        <img
                                            src={preview.url}
                                            alt={preview.name}
                                            className="size-full object-cover"
                                        />
                                    )}
                                    <button
                                        type="button"
                                        aria-label={`Remove ${preview.name}`}
                                        onClick={() =>
                                            setData(
                                                'media',
                                                data.media.filter(
                                                    (_, i) => i !== position,
                                                ),
                                            )
                                        }
                                        className="absolute top-1 right-1 rounded-full bg-background/90 p-0.5 shadow"
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                </div>
                            ))}
                            <label className="flex size-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed text-xs text-muted-foreground hover:text-foreground">
                                <ImagePlus className="size-5" />
                                Add
                                <input
                                    type="file"
                                    multiple
                                    accept="image/jpeg,image/png,video/mp4,video/quicktime"
                                    onChange={addFiles}
                                    className="sr-only"
                                />
                            </label>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            JPEG for Instagram. Up to 10 images (8 MB each), or
                            one video up to 100 MB.
                        </p>
                        <InputError message={mediaError} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="post_link"
                            label="Link (optional)"
                            error={errors.link_url}
                        >
                            <Input
                                id="post_link"
                                type="url"
                                value={data.link_url}
                                onChange={(e) =>
                                    setData('link_url', e.target.value)
                                }
                                placeholder="https://"
                            />
                        </Field>
                        <Field
                            id="post_campaign"
                            label="Campaign (optional)"
                            error={errors.campaign}
                            hint="Group related posts, e.g. Diwali offer."
                        >
                            <Input
                                id="post_campaign"
                                value={data.campaign}
                                onChange={(e) =>
                                    setData('campaign', e.target.value)
                                }
                            />
                        </Field>
                    </div>
                </div>

                <aside className="space-y-4 lg:sticky lg:top-4 lg:max-h-[calc(100dvh-2rem)] lg:self-start lg:overflow-y-auto">
                    <div className="space-y-4 rounded-xl border bg-card p-4 shadow-xs">
                        <Field
                            id="post_scheduled_at"
                            label="Publish at"
                            error={errors.scheduled_at}
                        >
                            <Input
                                id="post_scheduled_at"
                                type="datetime-local"
                                value={data.scheduled_at}
                                onChange={(e) =>
                                    setData('scheduled_at', e.target.value)
                                }
                            />
                        </Field>
                        <Button
                            type="button"
                            className="w-full"
                            disabled={processing || !data.scheduled_at}
                            onClick={submit('schedule')}
                        >
                            <CalendarClock />
                            Schedule
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            className="w-full"
                            disabled={processing}
                            onClick={submit('publish')}
                        >
                            <Send />
                            Publish now
                        </Button>
                        <Button
                            type="submit"
                            variant="outline"
                            className="w-full"
                            disabled={processing}
                        >
                            <Save />
                            Save draft
                        </Button>
                        {form.progress && (
                            <progress
                                value={form.progress.percentage}
                                max="100"
                                className="w-full"
                            />
                        )}
                    </div>
                    <Button asChild variant="link" className="px-0">
                        <Link href={index()}>Back to posts</Link>
                    </Button>
                </aside>
            </form>
        </>
    );
}
