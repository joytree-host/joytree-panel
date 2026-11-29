import {
    cheapestPlan,
    categoryOf,
    cpuLabel,
    featuredEntry,
    groupByCategory,
    memoryLabel,
    priceLabel,
    searchEntries,
    toEntries,
} from '@/lib/storeCatalog';
import type { DeployEgg, DeployPlan } from '@/api/deploy';

const egg = (id: number, name: string, nest = '', description = ''): DeployEgg => ({
    id,
    name,
    nest,
    description,
    variables: [],
});

const plan = (id: number, price: number, memory = 1024): DeployPlan => ({
    id,
    name: `Plan ${id}`,
    description: null,
    memory,
    cpu: 100,
    disk: 5120,
    databases: 0,
    backups: 1,
    price,
});

describe('categoryOf', () => {
    it.each([
        ['Paper', 'Minecraft', 'minecraft'],
        ['Forge Minecraft', 'Minecraft', 'minecraft'],
        ['Rust', 'Rust', 'survival'],
        ['Valheim', 'Valheim', 'survival'],
        ['Counter-Strike 2', 'Source Engine', 'shooter'],
        ['TeamSpeak 3', 'Voice Servers', 'voice'],
        ['Node.js Generic', 'Generic', 'bots'],
        ['Redis', 'Databases', 'data'],
    ])('puts %s (%s) in %s', (name, nest, expected) => {
        expect(categoryOf(egg(1, name, nest)).id).toBe(expected);
    });

    it('does not mistake the Rust game for the Rust language', () => {
        expect(categoryOf(egg(1, 'Rust', 'Rust')).kind).toBe('game');
    });

    it('files unknown games under Other games', () => {
        const c = categoryOf(egg(1, 'Some New Game', 'Mystery'));
        expect(c.id).toBe('other-games');
        expect(c.kind).toBe('game');
    });
});

describe('searchEntries', () => {
    const entries = toEntries([
        egg(1, 'Paper', 'Minecraft', 'Fast Minecraft server'),
        egg(2, 'Valheim', 'Valheim', 'Viking survival'),
        egg(3, 'Redis', 'Databases', 'In-memory store'),
    ]);

    it('returns everything for an empty query', () => {
        expect(searchEntries(entries, '  ')).toHaveLength(3);
    });

    it('matches on name, category and description, all words required', () => {
        expect(searchEntries(entries, 'minecraft').map((e) => e.egg.id)).toEqual([1]);
        expect(searchEntries(entries, 'survival').map((e) => e.egg.id)).toEqual([2]);
        expect(searchEntries(entries, 'viking survival').map((e) => e.egg.id)).toEqual([2]);
        expect(searchEntries(entries, 'minecraft viking')).toHaveLength(0);
    });
});

describe('shelves', () => {
    const entries = toEntries([
        egg(1, 'Valheim', 'Valheim'),
        egg(2, 'Paper', 'Minecraft'),
        egg(3, 'Redis', 'Databases'),
    ]);

    it('features Minecraft first, else the first game, else anything', () => {
        expect(featuredEntry(entries)?.egg.name).toBe('Paper');
        expect(featuredEntry(entries.filter((e) => e.egg.name !== 'Paper'))?.egg.name).toBe('Valheim');
        expect(featuredEntry(entries.filter((e) => e.egg.name === 'Redis'))?.egg.name).toBe('Redis');
        expect(featuredEntry([])).toBeUndefined();
    });

    it('groups by category', () => {
        expect(
            groupByCategory(entries)
                .map((g) => g.category.id)
                .sort()
        ).toEqual(['data', 'minecraft', 'survival']);
    });
});

describe('labels', () => {
    it('formats memory, cpu and price', () => {
        expect(memoryLabel(512)).toBe('512 MB');
        expect(memoryLabel(2048)).toBe('2 GB');
        expect(memoryLabel(1536)).toBe('1.5 GB');
        expect(cpuLabel(200)).toBe('2 vCPU');
        expect(cpuLabel(50)).toBe('50% CPU');
        expect(priceLabel(0)).toBe('Free');
        expect(priceLabel(25)).toBe('25 coins');
    });

    it('finds the cheapest plan', () => {
        expect(cheapestPlan([plan(1, 30), plan(2, 10), plan(3, 20)])?.id).toBe(2);
        expect(cheapestPlan([])).toBeUndefined();
    });
});
