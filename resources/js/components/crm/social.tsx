import { AtSign, Facebook, Instagram, Linkedin } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import type {
    SocialPostStatusValue,
    SocialProviderValue,
    SocialTargetStatusValue,
} from '@/types';

const PROVIDER_ICONS: Record<SocialProviderValue, LucideIcon> = {
    facebook: Facebook,
    instagram: Instagram,
    linkedin: Linkedin,
    threads: AtSign,
};

const PROVIDER_COLOURS: Record<SocialProviderValue, string> = {
    facebook: 'text-[#1877F2]',
    instagram: 'text-[#E4405F]',
    linkedin: 'text-[#0A66C2]',
    threads: 'text-foreground',
};

export function ProviderIcon({
    provider,
    className,
}: {
    provider: SocialProviderValue;
    className?: string;
}) {
    const Icon = PROVIDER_ICONS[provider];

    return (
        <Icon
            aria-hidden
            className={cn(
                'size-4 shrink-0',
                PROVIDER_COLOURS[provider],
                className,
            )}
        />
    );
}

const STATUS_STYLES: Record<
    SocialPostStatusValue | SocialTargetStatusValue,
    string
> = {
    draft: 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
    pending: 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
    scheduled:
        'bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300',
    publishing:
        'bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300',
    queued: 'bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300',
    published:
        'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
    partially_failed:
        'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200',
    failed: 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300',
};

export function SocialStatusBadge({
    status,
    label,
    className,
}: {
    status: SocialPostStatusValue | SocialTargetStatusValue;
    label: string;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold',
                STATUS_STYLES[status],
                className,
            )}
        >
            {label}
        </span>
    );
}
