import type { CommunityLinkType, Listing, ListingType } from '@/api/listings';
import { PLATFORM_COLORS } from '@/lib/botFormat';
import { categoryById } from '@/lib/storeCatalog';

const LABELS: Record<string, string> = {
    telegram: 'Telegram',
    whatsapp: 'WhatsApp',
    discord: 'Discord',
    minecraft: 'Minecraft',
    survival: 'Survival',
    shooter: 'Shooters',
    racing: 'Racing',
};

export const categoryLabel = (type: ListingType, category: string): string =>
    LABELS[category] ?? (type === 'bot' ? 'Other bots' : 'Other games');

/** Colours for the fallback icon tile (when no picture was uploaded) and for the badge. */
export const listingTint = (l: Pick<Listing, 'type' | 'category'>): { from: string; to: string } => {
    if (l.type === 'bot') {
        const c = PLATFORM_COLORS[l.category] ?? '#6e7681';

        return { from: c, to: `${c}99` };
    }
    const cat = categoryById(l.category === 'other' ? 'other-games' : l.category);

    return { from: cat?.from ?? '#8b5cf6', to: cat?.to ?? '#3b1f8c' };
};

export const statusLabel = (s: Listing['status']): string =>
    s === 'approved' ? 'Live' : s === 'pending' ? 'Waiting for review' : 'Rejected';

export const MAX_ICON_MB = 2;
export const MAX_SHOT_MB = 4;
const OK_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

/** Catches the obvious problems before the upload; the server checks again and is the authority. */
export const imageProblem = (file: { type: string; size: number; name: string }, maxMb: number): string | null => {
    if (!OK_TYPES.includes(file.type)) return `${file.name} is not a PNG, JPG or WebP picture.`;
    if (file.size > maxMb * 1024 * 1024) return `${file.name} is larger than ${maxMb} MB.`;

    return null;
};

/** A quick guess for the live preview in the form. The server decides what is accepted. */
export const videoPreview = (
    value: string
): { provider: 'youtube' | 'vimeo'; id: string; thumbnail: string | null } | null => {
    const v = value.trim();
    const yt =
        v.match(/^(?:https?:\/\/)?(?:www\.|m\.)?youtube\.com\/watch\?(?:[^#]*&)?v=([A-Za-z0-9_-]{11})(?:[&#]|$)/) ||
        v.match(/^(?:https?:\/\/)?youtu\.be\/([A-Za-z0-9_-]{11})(?:[?#/]|$)/) ||
        v.match(/^(?:https?:\/\/)?(?:www\.|m\.)?youtube\.com\/(?:shorts|embed|live)\/([A-Za-z0-9_-]{11})(?:[?#/]|$)/);
    if (yt) return { provider: 'youtube', id: yt[1], thumbnail: `https://i.ytimg.com/vi/${yt[1]}/hqdefault.jpg` };

    const vm = v.match(/^(?:https?:\/\/)?(?:www\.)?vimeo\.com\/(?:video\/)?(\d{5,12})(?:[?#/]|$)/);

    return vm ? { provider: 'vimeo', id: vm[1], thumbnail: null } : null;
};

export const COMMUNITY_TYPES: {
    id: CommunityLinkType;
    label: string;
    color: string;
    hosts: string[];
    placeholder: string;
}[] = [
    {
        id: 'discord',
        label: 'Discord',
        color: '#5865f2',
        hosts: ['discord.gg', 'discord.com', 'discordapp.com'],
        placeholder: 'https://discord.gg/yourinvite',
    },
    {
        id: 'telegram',
        label: 'Telegram',
        color: '#229ed9',
        hosts: ['t.me', 'telegram.me', 'telegram.dog'],
        placeholder: 'https://t.me/yourgroup',
    },
    {
        id: 'whatsapp',
        label: 'WhatsApp',
        color: '#25d366',
        hosts: ['chat.whatsapp.com', 'whatsapp.com', 'wa.me'],
        placeholder: 'https://chat.whatsapp.com/…',
    },
    {
        id: 'youtube',
        label: 'YouTube',
        color: '#ff3b30',
        hosts: ['youtube.com', 'youtu.be'],
        placeholder: 'https://youtube.com/@yourchannel',
    },
    {
        id: 'x',
        label: 'X (Twitter)',
        color: '#9ca3af',
        hosts: ['x.com', 'twitter.com'],
        placeholder: 'https://x.com/you',
    },
    {
        id: 'instagram',
        label: 'Instagram',
        color: '#e4405f',
        hosts: ['instagram.com'],
        placeholder: 'https://instagram.com/you',
    },
    { id: 'tiktok', label: 'TikTok', color: '#9ca3af', hosts: ['tiktok.com'], placeholder: 'https://tiktok.com/@you' },
    {
        id: 'facebook',
        label: 'Facebook',
        color: '#1877f2',
        hosts: ['facebook.com', 'fb.com', 'fb.me'],
        placeholder: 'https://facebook.com/yourpage',
    },
    {
        id: 'reddit',
        label: 'Reddit',
        color: '#ff4500',
        hosts: ['reddit.com'],
        placeholder: 'https://reddit.com/r/yourcommunity',
    },
    { id: 'github', label: 'GitHub', color: '#9ca3af', hosts: ['github.com'], placeholder: 'https://github.com/you' },
    { id: 'website', label: 'Website', color: '#34d399', hosts: [], placeholder: 'https://…' },
];

export const communityType = (id: string) =>
    COMMUNITY_TYPES.find((t) => t.id === id) ?? COMMUNITY_TYPES[COMMUNITY_TYPES.length - 1];

/** Tells the person, before sending, when a link does not belong to the site its type names. The server checks again. */
export const communityProblem = (type: CommunityLinkType, value: string): string | null => {
    const v = value.trim();
    if (v === '') return null;

    let host = '';
    try {
        host = new URL(/^https?:\/\//i.test(v) ? v : `https://${v}`).hostname.toLowerCase().replace(/^(www|m)\./, '');
    } catch {
        return 'That is not a web address.';
    }
    if (!host.includes('.')) return 'That is not a web address.';

    const t = communityType(type);
    if (t.hosts.length > 0 && !t.hosts.includes(host)) return `That does not look like a ${t.label} link.`;

    return null;
};
