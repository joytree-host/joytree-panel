import type { Listing, ListingType } from '@/api/listings';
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
