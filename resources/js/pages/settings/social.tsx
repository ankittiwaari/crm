import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Copy, Plug, Unplug } from 'lucide-react';
import { ConfirmDialog } from '@/components/crm/confirm-dialog';
import { ProviderIcon } from '@/components/crm/social';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { destroy, index } from '@/routes/social-accounts';
import type { SocialAccount, SocialNetworkValue } from '@/types';

type Network = {
    value: SocialNetworkValue;
    label: string;
    configured: boolean;
    connect_url: string;
    callback_url: string;
};

type Props = {
    accounts: SocialAccount[];
    networks: Network[];
};

const SETUP: Record<SocialNetworkValue, { env: string; help: string }> = {
    meta: {
        env: 'META_APP_ID and META_APP_SECRET',
        help: 'In your Meta app, add the Facebook Login for Business and Instagram use cases and paste the redirect URL under Valid OAuth Redirect URIs. While you only connect Pages you manage, the app can stay in development mode.',
    },
    linkedin: {
        env: 'LINKEDIN_CLIENT_ID and LINKEDIN_CLIENT_SECRET',
        help: 'In your LinkedIn app, add the "Sign In with LinkedIn using OpenID Connect" and "Share on LinkedIn" products and paste the redirect URL under Auth. Logins last 60 days.',
    },
    threads: {
        env: 'THREADS_APP_ID and THREADS_APP_SECRET',
        help: 'In your Meta app, add the "Access the Threads API" use case with the threads_basic and threads_content_publish permissions. Copy the Threads app ID and secret from its settings, and paste the redirect URL under Redirect Callback URLs. Add your Threads profile as a tester while the app is in development mode. Logins last 60 days.',
    },
};

function RedirectUrl({ value }: { value: string }) {
    const [copiedText, copy] = useClipboard();

    return (
        <div className="flex gap-2">
            <Input
                value={value}
                readOnly
                aria-label="Redirect URL"
                className="font-mono text-xs"
            />
            <Button
                type="button"
                variant="outline"
                size="icon"
                aria-label="Copy redirect URL"
                onClick={() => copy(value)}
            >
                {copiedText === value ? <CheckCircle2 /> : <Copy />}
            </Button>
        </div>
    );
}

function AccountRow({ account }: { account: SocialAccount }) {
    const needsReconnect = account.status === 'needs_reconnect';

    return (
        <li className="flex items-start gap-3 p-4">
            {account.avatar_url ? (
                <img
                    src={account.avatar_url}
                    alt=""
                    className="size-9 shrink-0 rounded-full object-cover"
                />
            ) : (
                <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted">
                    <ProviderIcon provider={account.provider} />
                </span>
            )}
            <div className="min-w-0 flex-1 space-y-0.5">
                <p className="flex items-center gap-1.5 font-medium">
                    <ProviderIcon provider={account.provider} />
                    <span className="truncate">{account.name}</span>
                </p>
                <p className="text-xs text-muted-foreground">
                    {account.provider_label} {account.kind_label.toLowerCase()}
                    {account.handle && ` · @${account.handle}`}
                    {account.token_expires_at &&
                        ` · login valid until ${formatDate(account.token_expires_at)}`}
                </p>
                {needsReconnect && (
                    <p className="flex items-start gap-1 text-xs text-amber-700 dark:text-amber-300">
                        <AlertTriangle className="mt-0.5 size-3 shrink-0" />
                        {account.last_error ?? 'Connect this account again.'}
                    </p>
                )}
            </div>
            <span
                className={cn(
                    'shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold',
                    needsReconnect
                        ? 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200'
                        : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
                )}
            >
                {account.status_label}
            </span>
            <ConfirmDialog
                trigger={
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={`Disconnect ${account.name}`}
                    >
                        <Unplug />
                    </Button>
                }
                title={`Disconnect ${account.name}?`}
                description="The CRM forgets its login and stops posting to it. Past posts stay in your history, and you can connect it again any time."
                confirmLabel="Disconnect"
                onConfirm={() =>
                    router.delete(destroy.url(account.id), {
                        preserveScroll: true,
                    })
                }
            />
        </li>
    );
}

export default function SocialAccounts({ accounts, networks }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };

    return (
        <>
            <Head title="Social accounts" />

            <h1 className="sr-only">Social accounts</h1>

            <div className="space-y-10">
                <div className="space-y-4">
                    <Heading
                        variant="small"
                        title="Social accounts"
                        description="Connect your own Facebook Pages, Instagram business accounts, LinkedIn and Threads profiles to publish promotions from the CRM."
                    />
                    <InputError message={errors.connect} />

                    {accounts.length === 0 ? (
                        <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            No accounts connected yet.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border bg-card">
                            {accounts.map((account) => (
                                <AccountRow
                                    key={account.id}
                                    account={account}
                                />
                            ))}
                        </ul>
                    )}
                </div>

                {networks.map((network) => (
                    <section key={network.value} className="space-y-3">
                        <Heading
                            variant="small"
                            title={network.label}
                            description={SETUP[network.value].help}
                        />
                        <RedirectUrl value={network.callback_url} />
                        {network.configured ? (
                            <Button asChild>
                                {/* A full page visit: the network's login page is not an Inertia page. */}
                                <a href={network.connect_url}>
                                    <Plug />
                                    Connect {network.label}
                                </a>
                            </Button>
                        ) : (
                            <p className="rounded-lg bg-muted p-3 text-sm">
                                Add {SETUP[network.value].env} to the server's
                                .env file to connect.
                            </p>
                        )}
                    </section>
                ))}
            </div>
        </>
    );
}

SocialAccounts.layout = {
    breadcrumbs: [{ title: 'Social accounts', href: index() }],
};
