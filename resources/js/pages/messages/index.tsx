import { Head, Link, router } from '@inertiajs/react';
import { Mail, MessageCircle, Search } from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';
import { show as showClient } from '@/actions/App/Http/Controllers/ClientController';
import { show as showInvoice } from '@/actions/App/Http/Controllers/InvoiceController';
import { index } from '@/actions/App/Http/Controllers/MessageController';
import { Pagination } from '@/components/crm/pagination';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatPhone } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

type Filter = 'all' | 'whatsapp' | 'email' | 'failed';

type SentMessage = {
    id: number;
    channel: 'whatsapp_api' | 'whatsapp_link' | 'email';
    channel_label: string;
    template: string;
    template_label: string;
    recipient: string;
    body: string | null;
    status: string | null;
    error: string | null;
    client_id: number;
    client_name: string | null;
    contact_name: string | null;
    invoice_id: number | null;
    subject_label: string | null;
    sent_at: string | null;
};

type Props = {
    messages: Paginated<SentMessage>;
    filters: { filter: Filter; search: string };
    counts: { failed: number };
};

const TABS: { value: Filter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'whatsapp', label: 'WhatsApp' },
    { value: 'email', label: 'Email' },
    { value: 'failed', label: 'Failed' },
];

function StatusBadge({ message }: { message: SentMessage }) {
    const status =
        message.channel === 'whatsapp_link'
            ? 'link opened'
            : (message.status ?? (message.channel === 'email' ? 'sent' : null));

    if (!status) {
        return null;
    }

    return (
        <span
            title={message.error ?? undefined}
            className={cn(
                'rounded-full px-2 py-0.5 text-[11px] font-semibold capitalize',
                status === 'failed'
                    ? 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300'
                    : status === 'read'
                      ? 'bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300'
                      : status === 'delivered'
                        ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300'
                        : 'bg-muted text-muted-foreground',
            )}
        >
            {status}
        </span>
    );
}

export default function MessagesIndex({ messages, filters, counts }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [expanded, setExpanded] = useState<number | null>(null);
    const firstRender = useRef(true);

    const apply = (changes: Partial<Props['filters']>) => {
        const next = { ...filters, search, ...changes };

        router.get(
            index.url(),
            {
                filter: next.filter === 'all' ? undefined : next.filter,
                search: next.search || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        const timeout = setTimeout(() => apply({ search }), 300);

        return () => clearTimeout(timeout);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    return (
        <>
            <Head title="Messages" />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-5 p-4 sm:p-8">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Messages
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Every WhatsApp message and email sent to clients, with
                        the number or address it went to.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <div
                        role="tablist"
                        aria-label="Message channel"
                        className="flex gap-1 overflow-x-auto rounded-lg bg-muted p-1"
                    >
                        {TABS.map((tab) => (
                            <button
                                key={tab.value}
                                type="button"
                                role="tab"
                                aria-selected={filters.filter === tab.value}
                                onClick={() => apply({ filter: tab.value })}
                                className={cn(
                                    'h-8 shrink-0 rounded-md px-3 text-sm transition-colors',
                                    filters.filter === tab.value
                                        ? 'bg-card font-medium text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {tab.label}
                                {tab.value === 'failed' &&
                                    counts.failed > 0 && (
                                        <span className="ml-1.5 rounded-full bg-red-100 px-1.5 text-[11px] font-semibold text-red-700 dark:bg-red-950/60 dark:text-red-300">
                                            {counts.failed}
                                        </span>
                                    )}
                            </button>
                        ))}
                    </div>
                    <div className="relative min-w-56 flex-1 sm:max-w-xs">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            aria-label="Search messages"
                            placeholder="Number, email, client or contact"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            className="bg-card pl-9"
                        />
                    </div>
                </div>

                {messages.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed bg-card px-6 py-16 text-center">
                        <MessageCircle className="size-8 text-muted-foreground" />
                        <p className="font-medium">No messages here</p>
                    </div>
                ) : (
                    <div className="overflow-hidden rounded-xl border bg-card shadow-xs">
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[860px] text-sm">
                                <thead>
                                    <tr className="border-b text-left text-xs text-muted-foreground">
                                        <th className="px-4 py-3 font-medium">
                                            Sent
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            To
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            Client
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            Message
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            For
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Status
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {messages.data.map((message) => (
                                        <Fragment key={message.id}>
                                            <tr
                                                onClick={() =>
                                                    setExpanded(
                                                        expanded === message.id
                                                            ? null
                                                            : message.id,
                                                    )
                                                }
                                                className={cn(
                                                    'transition-colors hover:bg-muted/50',
                                                    message.body &&
                                                        'cursor-pointer',
                                                )}
                                            >
                                                <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                                    {formatDateTime(
                                                        message.sent_at,
                                                    )}
                                                </td>
                                                <td className="px-3 py-3">
                                                    <div className="flex items-center gap-2">
                                                        {message.channel ===
                                                        'email' ? (
                                                            <Mail className="size-4 shrink-0 text-muted-foreground" />
                                                        ) : (
                                                            <MessageCircle className="size-4 shrink-0 text-emerald-600" />
                                                        )}
                                                        <div className="min-w-0">
                                                            <p className="truncate font-medium">
                                                                {message.channel ===
                                                                'email'
                                                                    ? message.recipient
                                                                    : formatPhone(
                                                                          message.recipient,
                                                                      )}
                                                            </p>
                                                            <p className="truncate text-xs text-muted-foreground">
                                                                {[
                                                                    message.contact_name,
                                                                    message.channel_label,
                                                                ]
                                                                    .filter(
                                                                        Boolean,
                                                                    )
                                                                    .join(
                                                                        ' · ',
                                                                    )}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="px-3 py-3">
                                                    <Link
                                                        href={showClient(
                                                            message.client_id,
                                                        )}
                                                        onClick={(event) =>
                                                            event.stopPropagation()
                                                        }
                                                        className="hover:underline"
                                                    >
                                                        {message.client_name}
                                                    </Link>
                                                </td>
                                                <td className="px-3 py-3">
                                                    {message.template_label}
                                                </td>
                                                <td className="px-3 py-3 text-muted-foreground">
                                                    {message.invoice_id ? (
                                                        <Link
                                                            href={showInvoice(
                                                                message.invoice_id,
                                                            )}
                                                            onClick={(event) =>
                                                                event.stopPropagation()
                                                            }
                                                            className="font-mono text-[13px] hover:underline"
                                                        >
                                                            {
                                                                message.subject_label
                                                            }
                                                        </Link>
                                                    ) : (
                                                        (message.subject_label ??
                                                        '—')
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <StatusBadge
                                                        message={message}
                                                    />
                                                </td>
                                            </tr>
                                            {expanded === message.id &&
                                                (message.body ||
                                                    message.error) && (
                                                    <tr className="bg-muted/30">
                                                        <td
                                                            colSpan={6}
                                                            className="px-4 py-3"
                                                        >
                                                            {message.body && (
                                                                <p className="max-w-2xl text-sm leading-relaxed whitespace-pre-line">
                                                                    {
                                                                        message.body
                                                                    }
                                                                </p>
                                                            )}
                                                            {message.error && (
                                                                <p className="mt-2 text-sm text-red-700 dark:text-red-400">
                                                                    {
                                                                        message.error
                                                                    }
                                                                </p>
                                                            )}
                                                        </td>
                                                    </tr>
                                                )}
                                        </Fragment>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="border-t px-4 py-3">
                            <Pagination page={messages} />
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

MessagesIndex.layout = {
    breadcrumbs: [{ title: 'Messages', href: index() }],
};
