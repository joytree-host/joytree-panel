const trim = (n: number): string => (n >= 10 ? Math.round(n) : Math.round(n * 10) / 10).toString();

const plural = (n: number, unit: string): string => `${n} ${unit}${n === 1 ? '' : 's'} ago`;

/** 1234 -> "1.2K", 3400000 -> "3.4M" */
export const compactNumber = (n: number): string => {
    if (n >= 1_000_000_000) return `${trim(n / 1_000_000_000)}B`;
    if (n >= 1_000_000) return `${trim(n / 1_000_000)}M`;
    if (n >= 1_000) return `${trim(n / 1_000)}K`;
    return String(n);
};

export const formatBytes = (bytes: number): string => {
    if (!bytes || bytes < 0) return '';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / 1024 / 1024).toFixed(bytes < 10 * 1024 * 1024 ? 1 : 0)} MB`;
};

export const timeAgo = (iso: string | null, now: number = Date.now()): string => {
    if (!iso) return '';
    const seconds = Math.max(0, Math.round((now - new Date(iso).getTime()) / 1000));
    if (Number.isNaN(seconds)) return '';
    const steps: [number, string][] = [
        [60, 'second'],
        [60, 'minute'],
        [24, 'hour'],
        [30, 'day'],
        [12, 'month'],
    ];
    let value = seconds;
    for (const [size, unit] of steps) {
        if (value < size) return unit === 'second' && value < 30 ? 'just now' : plural(value, unit);
        value = Math.floor(value / size);
    }
    return plural(value, 'year');
};

/** Spigot-style "1.21.4" / year style "26.1": true when the text can be sent as a game version filter. */
export const isGameVersion = (value: string): boolean => /^\d{1,2}\.\d{1,2}(\.\d{1,2})?$/.test(value);

export const FAMILY_LABELS: Record<string, string> = {
    paper: 'Paper / Spigot',
    velocity: 'Velocity',
    bungeecord: 'BungeeCord',
    fabric: 'Fabric',
    quilt: 'Quilt',
    forge: 'Forge',
    neoforge: 'NeoForge',
    vanilla: 'Vanilla',
    unknown: 'Unknown server type',
};
