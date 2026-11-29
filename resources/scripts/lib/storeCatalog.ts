import {
    faBullseye,
    faCube,
    faDragon,
    faFlag,
    faHammer,
    faShieldAlt,
    faGamepad,
    faHeadset,
    faRobot,
    faSkull,
    faTree,
    faDatabase,
    faGlobe,
    faCrosshairs,
} from '@fortawesome/free-solid-svg-icons';
import type { IconDefinition } from '@fortawesome/fontawesome-svg-core';
import type { DeployEgg, DeployPlan } from '@/api/deploy';

export type StoreKind = 'game' | 'app';

export interface StoreCategory {
    id: string;
    label: string;
    kind: StoreKind;
    icon: IconDefinition;
    /** the two colours of the icon tile and of the banner */
    from: string;
    to: string;
    /** matched against "<egg name> <nest name>" */
    match: RegExp;
    tags: string[];
}

/**
 * The order matters: the first category that matches wins, so the specific ones come before the generic ones.
 * Anything that matches nothing ends up in "Other games" and still gets a tile.
 */
export const CATEGORIES: StoreCategory[] = [
    {
        id: 'minecraft',
        label: 'Minecraft',
        kind: 'game',
        icon: faCube,
        from: '#3fae49',
        to: '#1f6b2c',
        match: /minecraft|paper|spigot|purpur|folia|bukkit|forge|fabric|neoforge|quilt|bungee|velocity|waterfall|bedrock|nukkit|pocketmine/i,
        tags: ['Sandbox', 'Multiplayer', 'Plugins & mods'],
    },
    {
        id: 'survival',
        label: 'Survival',
        kind: 'game',
        icon: faTree,
        from: '#e0803a',
        to: '#8a3b12',
        match: /\brust\b|\bark\b|valheim|7 days|terraria|palworld|zomboid|dayz|conan|satisfactory|factorio|v rising|enshrouded|\bsurvival|sons of the forest|the forest|unturned|subnautica|vintage story/i,
        tags: ['Survival', 'Co-op', 'Open world'],
    },
    {
        id: 'shooter',
        label: 'Shooters',
        kind: 'game',
        icon: faCrosshairs,
        from: '#e5484d',
        to: '#7d1d20',
        match: /counter.?strike|\bcs2\b|\bcsgo\b|team fortress|\btf2\b|left 4 dead|\bl4d|garry|insurgency|squad|call of duty|\bcod\b|battlefield|\bsource\b|half.?life|\bfps\b|killing floor|\bsamp\b|mta/i,
        tags: ['Shooter', 'Competitive', 'Multiplayer'],
    },
    {
        id: 'racing',
        label: 'Racing',
        kind: 'game',
        icon: faFlag,
        from: '#7c5cff',
        to: '#3a1f9c',
        match: /assetto|beamng|racing|\bfivem\b|\bredm\b|trackmania|forza/i,
        tags: ['Racing', 'Multiplayer'],
    },
    {
        id: 'voice',
        label: 'Voice & chat',
        kind: 'app',
        icon: faHeadset,
        from: '#2f9bd6',
        to: '#124a75',
        match: /teamspeak|mumble|voice|murmur|mattermost|rocket\.?chat|matrix|revolt/i,
        tags: ['Voice', 'Community'],
    },
    {
        id: 'bots',
        label: 'Bot runtimes',
        kind: 'app',
        icon: faRobot,
        from: '#229ed9',
        to: '#0f4f78',
        match: /bot|node\.?js|python|golang|\bgo\b|deno|\bbun\b|\bjava\b|\.net|ruby|\bphp\b|generic|\bcode\b|runtime/i,
        tags: ['Developer', 'Runs anything', 'Git deploy'],
    },
    {
        id: 'data',
        label: 'Databases',
        kind: 'app',
        icon: faDatabase,
        from: '#d9a21b',
        to: '#7a5605',
        match: /redis|mongo|postgres|mysql|maria|database|sqlite|influx|clickhouse/i,
        tags: ['Database', 'Developer'],
    },
    {
        id: 'web',
        label: 'Web & tools',
        kind: 'app',
        icon: faGlobe,
        from: '#14b8a6',
        to: '#0b5c53',
        match: /nginx|caddy|apache|wordpress|ghost|web|http|proxy|grafana|uptime|vaultwarden|nextcloud/i,
        tags: ['Web', 'Self-hosted'],
    },
];

export const OTHER_GAMES: StoreCategory = {
    id: 'other-games',
    label: 'Other games',
    kind: 'game',
    icon: faGamepad,
    from: '#8b5cf6',
    to: '#3b1f8c',
    match: /.^/,
    tags: ['Multiplayer'],
};

export const categoryOf = (egg: Pick<DeployEgg, 'name' | 'nest'>): StoreCategory => {
    const haystack = `${egg.name} ${egg.nest}`;

    return CATEGORIES.find((c) => c.match.test(haystack)) ?? OTHER_GAMES;
};

export const categoryById = (id: string): StoreCategory | undefined =>
    [...CATEGORIES, OTHER_GAMES].find((c) => c.id === id);

/** the little glyph on an icon tile, a few well-known games get a more fitting one than their category's */
export const iconOf = (egg: Pick<DeployEgg, 'name' | 'nest'>): IconDefinition => {
    const name = egg.name.toLowerCase();
    if (/^ark\b|dragon/.test(name)) return faDragon;
    if (/\brust\b/.test(name) && categoryOf(egg).id === 'survival') return faHammer;
    if (/valheim|vintage|enshrouded/.test(name)) return faShieldAlt;
    if (/zomboid|dayz|7 days|unturned/.test(name)) return faSkull;
    if (/counter|cs2|csgo/.test(name)) return faBullseye;
    if (/minecraft|paper|spigot|purpur|fabric|forge|vanilla/.test(name)) return faCube;
    if (/redis|mongo|postgres|mysql|maria/.test(name)) return faDatabase;

    return categoryOf(egg).icon;
};

export const tagsOf = (egg: Pick<DeployEgg, 'name' | 'nest'>): string[] => {
    const c = categoryOf(egg);

    return [c.label, ...c.tags.filter((t) => t !== c.label)].slice(0, 5);
};

export const kindOf = (egg: Pick<DeployEgg, 'name' | 'nest'>): StoreKind => categoryOf(egg).kind;

/** "2 GB", "512 MB" */
export const memoryLabel = (mb: number): string =>
    mb >= 1024 ? `${Math.round((mb / 1024) * 10) / 10} GB` : `${mb} MB`;

export const diskLabel = (mb: number): string => memoryLabel(mb);

export const cpuLabel = (cpu: number): string => (cpu % 100 === 0 ? `${cpu / 100} vCPU` : `${cpu}% CPU`);

export const priceLabel = (coins: number): string => (coins <= 0 ? 'Free' : `${coins.toLocaleString()} coins`);

/** the cheapest plan that is not sold out everywhere, or the cheapest plan, or undefined when there are none */
export const cheapestPlan = (plans: DeployPlan[]): DeployPlan | undefined =>
    [...plans].sort((a, b) => a.price - b.price || a.memory - b.memory)[0];

export interface StoreEntry {
    egg: DeployEgg;
    category: StoreCategory;
}

export const toEntries = (eggs: DeployEgg[]): StoreEntry[] =>
    eggs.map((egg) => ({ egg, category: categoryOf(egg) })).sort((a, b) => a.egg.name.localeCompare(b.egg.name));

/** Search: every word has to appear in the name, the category, the nest or the description. */
export const searchEntries = (entries: StoreEntry[], query: string): StoreEntry[] => {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    if (words.length === 0) return entries;

    return entries.filter((e) => {
        const hay = `${e.egg.name} ${e.category.label} ${e.egg.nest} ${e.egg.description}`.toLowerCase();

        return words.every((w) => hay.includes(w));
    });
};

/** The banner game: the first Minecraft egg when there is one (it is what most people come for), else the first game. */
export const featuredEntry = (entries: StoreEntry[]): StoreEntry | undefined =>
    entries.find((e) => e.category.id === 'minecraft' && /^(paper|vanilla|minecraft)/i.test(e.egg.name)) ??
    entries.find((e) => e.category.id === 'minecraft') ??
    entries.find((e) => e.category.kind === 'game') ??
    entries[0];

export const groupByCategory = (entries: StoreEntry[]): { category: StoreCategory; entries: StoreEntry[] }[] => {
    const map = new Map<string, { category: StoreCategory; entries: StoreEntry[] }>();
    entries.forEach((e) => {
        const g = map.get(e.category.id) ?? { category: e.category, entries: [] };
        g.entries.push(e);
        map.set(e.category.id, g);
    });

    return [...map.values()];
};

export const countLabel = (n: number, noun: string): string => `${n} ${noun}${n === 1 ? '' : 's'}`;
