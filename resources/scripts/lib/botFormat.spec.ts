import { deployBlocker, looksLikeRepoUrl } from '@/lib/botFormat';
import { BotHubInfo, BotRepo } from '@/api/bots';

const repo = (over: Partial<BotRepo> = {}): BotRepo => ({
    fullName: 'o/r',
    name: 'r',
    owner: 'o',
    ownerAvatar: null,
    description: '',
    stars: 1,
    forks: 0,
    language: 'Python',
    topics: [],
    platforms: [],
    updatedAt: null,
    url: 'https://github.com/o/r',
    defaultBranch: 'main',
    license: null,
    sizeKb: 10,
    runtime: 'python',
    ...over,
});

const info = (over: Partial<BotHubInfo['deploy']> = {}): BotHubInfo => ({
    platforms: [],
    languages: [],
    deploy: {
        enabled: true,
        runtimes: ['node', 'python'],
        envRuntimes: [],
        limits: null,
        maxPerUser: 2,
        used: 0,
        price: 0,
        ...over,
    },
});

describe('@/lib/botFormat.ts', function () {
    describe('deployBlocker()', function () {
        it('allows a supported bot when everything is set up', function () {
            expect(deployBlocker(repo(), info())).toBeNull();
        });

        it('explains each reason in plain words', function () {
            expect(deployBlocker(repo(), undefined)).toMatch(/Loading/);
            expect(deployBlocker(repo(), info({ enabled: false }))).toMatch(/not switched on/);
            expect(deployBlocker(repo({ runtime: null, language: 'Go' }), info())).toMatch(
                /JavaScript, TypeScript and Python/
            );
            expect(deployBlocker(repo(), info({ runtimes: ['node'] }))).toMatch(/Python bots are not set up/);
            expect(deployBlocker(repo(), info({ used: 2 }))).toMatch(/all 2 of your bot slots/);
        });
    });

    describe('looksLikeRepoUrl()', function () {
        it('extracts owner/name from a pasted GitHub address', function () {
            expect(looksLikeRepoUrl('https://github.com/Cog-Creators/Red-DiscordBot')).toBe(
                'Cog-Creators/Red-DiscordBot'
            );
            expect(looksLikeRepoUrl('github.com/o/r.git')).toBe('o/r');
            expect(looksLikeRepoUrl(' https://www.github.com/o/my.bot/ ')).toBe('o/my.bot');
        });

        it('ignores anything else', function () {
            expect(looksLikeRepoUrl('music bot')).toBeNull();
            expect(looksLikeRepoUrl('https://gitlab.com/o/r')).toBeNull();
            expect(looksLikeRepoUrl('https://github.com/o')).toBeNull();
            expect(looksLikeRepoUrl('https://github.com/o/r/issues')).toBeNull();
        });
    });
});
