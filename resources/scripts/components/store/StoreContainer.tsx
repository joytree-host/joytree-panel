import React, { useEffect, useMemo, useState } from 'react';
import { useHistory, useLocation } from 'react-router-dom';
import useSWR from 'swr';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faGamepad, faPlus, faRobot, faSearch, faStar, faTimes } from '@fortawesome/free-solid-svg-icons';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import { httpErrorToHuman } from '@/api/http';
import { getDeployOptions } from '@/api/deploy';
import { Listing, getListings } from '@/api/listings';
import { BotPlatformId, BotRepo, getBotHub, searchBots } from '@/api/bots';
import { deployBlocker } from '@/lib/botFormat';
import {
    CATEGORIES,
    OTHER_GAMES,
    StoreEntry,
    cheapestPlan,
    featuredEntry,
    groupByCategory,
    searchEntries,
    toEntries,
} from '@/lib/storeCatalog';
import Carousel from '@/components/store/Carousel';
import Hero from '@/components/store/Hero';
import CategoryTiles from '@/components/store/CategoryTiles';
import { ListRow, ShelfCard } from '@/components/store/StoreCard';
import BotShelfCard from '@/components/store/BotShelfCard';
import { ListingListRow, ListingShelfCard } from '@/components/store/ListingCard';
import DeployModal from '@/components/bots/DeployModal';

type Tab = 'home' | 'games' | 'bots';

const TABS: { id: Tab; label: string; icon: typeof faStar }[] = [
    { id: 'home', label: 'For you', icon: faStar },
    { id: 'games', label: 'Games', icon: faGamepad },
    { id: 'bots', label: 'Bots', icon: faRobot },
];

const useDebounced = <T,>(value: T, ms: number): T => {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const t = setTimeout(() => setDebounced(value), ms);
        return () => clearTimeout(t);
    }, [value, ms]);

    return debounced;
};

const chip = (active: boolean) =>
    `flex-none rounded-full border px-4 py-1.5 text-sm transition-colors ${
        active
            ? 'border-primary-500 bg-primary-500 text-primary-50'
            : 'border-gray-500 bg-gray-700 text-gray-200 hover:border-gray-400'
    }`;

const PLATFORM_LABELS: Record<BotPlatformId, string> = {
    telegram: 'Telegram bots',
    whatsapp: 'WhatsApp bots',
    discord: 'Discord bots',
};

/** One shelf of bots for one platform, loaded on its own so a slow GitHub answer never blocks the games. */
const BotShelf = ({
    platform,
    onOpen,
    onSeeAll,
}: {
    platform: BotPlatformId;
    onOpen: (repo: BotRepo) => void;
    onSeeAll: () => void;
}) => {
    const { data } = useSWR(
        ['store:bots', platform],
        () => searchBots({ q: '', platform, language: '', sort: 'stars', page: 1 }),
        { revalidateOnFocus: false, shouldRetryOnError: false }
    );

    if (!data || data.results.length === 0) return null;

    return (
        <Carousel title={PLATFORM_LABELS[platform]} subtitle={'Open source, straight from GitHub'} onSeeAll={onSeeAll}>
            {data.results.slice(0, 12).map((repo) => (
                <BotShelfCard key={repo.fullName} repo={repo} onOpen={() => onOpen(repo)} />
            ))}
        </Carousel>
    );
};

export default () => {
    const history = useHistory();
    const location = useLocation();
    const params = new URLSearchParams(location.search);

    const [tab, setTab] = useState<Tab>(
        (['home', 'games', 'bots'] as Tab[]).find((t) => t === params.get('tab')) ?? 'home'
    );
    const [query, setQuery] = useState(params.get('q') || '');
    const [category, setCategory] = useState<string | null>(params.get('category'));
    const [deploying, setDeploying] = useState<BotRepo | null>(null);

    const text = useDebounced(query.trim(), 350);

    const { data: options, error } = useSWR('store:options', getDeployOptions, { revalidateOnFocus: false });
    const { data: community } = useSWR('store:community', () => getListings(), {
        revalidateOnFocus: false,
        shouldRetryOnError: false,
    });
    const { data: botInfo } = useSWR('bots:info', getBotHub, { revalidateOnFocus: false, shouldRetryOnError: false });
    const { data: botSearch } = useSWR(
        text && botInfo ? ['store:bot-search', text] : null,
        () => searchBots({ q: text, platform: 'all', language: '', sort: 'best', page: 1 }),
        { revalidateOnFocus: false, shouldRetryOnError: false }
    );

    useEffect(() => {
        const q = new URLSearchParams();
        if (tab !== 'home') q.set('tab', tab);
        if (category) q.set('category', category);
        if (text) q.set('q', text);
        const qs = q.toString();
        window.history.replaceState(null, document.title, `/store${qs ? `?${qs}` : ''}`);
    }, [tab, category, text]);

    const entries = useMemo(() => toEntries(options?.eggs ?? []), [options]);
    const cheapest = useMemo(() => cheapestPlan(options?.plans ?? []), [options]);
    const games = entries.filter((e) => e.category.kind === 'game');
    const apps = entries.filter((e) => e.category.kind === 'app');
    const featured = featuredEntry(entries);
    const found = searchEntries(entries, text);

    const open = (e: StoreEntry) => history.push(`/store/${e.egg.id}`);
    const openBot = (repo: BotRepo) => {
        if (deployBlocker(repo, botInfo) === null) setDeploying(repo);
        else window.open(repo.url, '_blank', 'noopener,noreferrer');
    };
    const goTab = (t: Tab, cat: string | null = null) => {
        setTab(t);
        setCategory(cat);
        setQuery('');
        window.scrollTo({ top: 0 });
    };

    const gameCategories = [...CATEGORIES.filter((c) => c.kind === 'game'), OTHER_GAMES]
        .map((category) => ({ category, count: games.filter((g) => g.category.id === category.id).length }))
        .filter((c) => c.count > 0);

    const shelf = (title: string, list: StoreEntry[], subtitle?: string, onSeeAll?: () => void) =>
        list.length > 0 && (
            <Carousel title={title} subtitle={subtitle} onSeeAll={onSeeAll}>
                {list.map((e) => (
                    <ShelfCard key={e.egg.id} egg={e.egg} cheapest={cheapest} onOpen={() => open(e)} />
                ))}
            </Carousel>
        );

    const listings: Listing[] = community ?? [];
    const communityGames = listings.filter((l) => l.type === 'game');
    const communityBots = listings.filter((l) => l.type === 'bot');
    const foundListings = text
        ? listings.filter((l) => {
              const hay = `${l.name} ${l.tagline} ${l.description} ${l.author ?? ''}`.toLowerCase();

              return text
                  .toLowerCase()
                  .split(/\s+/)
                  .every((w) => hay.includes(w));
          })
        : [];
    const openListing = (l: Listing) => history.push(`/store/community/${l.id}`);
    const listingShelf = (title: string, list: Listing[], subtitle?: string) =>
        list.length > 0 && (
            <Carousel title={title} subtitle={subtitle}>
                {list.map((l) => (
                    <ListingShelfCard key={l.id} listing={l} onOpen={() => openListing(l)} />
                ))}
            </Carousel>
        );

    const platforms = (botInfo?.platforms ?? []).map((p) => p.id);

    return (
        <PageContentBlock title={'Store'}>
            {/* search pill */}
            <div className={'flex items-center gap-3'}>
                <div className={'relative min-w-0 flex-1'}>
                    <FontAwesomeIcon
                        icon={faSearch}
                        className={'pointer-events-none absolute left-5 top-1/2 -translate-y-1/2 text-gray-300'}
                    />
                    <input
                        type={'search'}
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder={'Search games, bots & apps'}
                        aria-label={'Search the store'}
                        className={
                            'w-full rounded-full border-2 border-transparent bg-gray-600 py-3 pl-12 pr-10 text-sm text-gray-100 outline-none placeholder:text-gray-300 hover:border-gray-500 focus:border-primary-500'
                        }
                    />
                    {query && (
                        <button
                            type={'button'}
                            aria-label={'Clear search'}
                            onClick={() => setQuery('')}
                            className={'absolute right-4 top-1/2 -translate-y-1/2 text-gray-300 hover:text-gray-100'}
                        >
                            <FontAwesomeIcon icon={faTimes} />
                        </button>
                    )}
                </div>
                <button
                    type={'button'}
                    onClick={() => history.push('/store/publish')}
                    className={
                        'flex flex-none items-center gap-2 rounded-full bg-primary-500 px-4 py-3 text-sm font-medium text-primary-50 shadow transition-colors hover:bg-primary-400'
                    }
                    aria-label={'Publish your bot or game'}
                >
                    <FontAwesomeIcon icon={faPlus} />
                    <span className={'hidden sm:inline'}>Publish</span>
                </button>
            </div>

            {/* tabs */}
            <div className={'mt-4 flex gap-2 overflow-x-auto'} role={'tablist'} style={{ scrollbarWidth: 'none' }}>
                {TABS.map((t) => (
                    <button
                        key={t.id}
                        type={'button'}
                        role={'tab'}
                        aria-selected={tab === t.id && !text}
                        onClick={() => goTab(t.id)}
                        className={`flex flex-none items-center gap-2 rounded-full px-5 py-2 text-sm font-medium transition-colors ${
                            tab === t.id && !text
                                ? 'bg-primary-500 text-primary-50'
                                : 'bg-gray-700 text-gray-200 hover:bg-gray-600'
                        }`}
                    >
                        <FontAwesomeIcon icon={t.icon} />
                        {t.label}
                    </button>
                ))}
            </div>

            {error && (
                <p role={'alert'} className={'mt-6 rounded border border-red-500 bg-gray-700 p-4 text-sm text-red-400'}>
                    {httpErrorToHuman(error)}
                </p>
            )}
            {!options && !error && <Spinner size={'large'} centered />}

            {/* search results */}
            {options && text && (
                <div className={'mt-6'}>
                    <h2 className={'mb-2 px-1 font-header text-lg font-medium text-gray-50'}>
                        Games &amp; apps for “{text}”
                    </h2>
                    {found.length === 0 ? (
                        <p className={'px-1 py-4 text-sm text-gray-300'}>Nothing matches in games and apps.</p>
                    ) : (
                        found.map((e) => (
                            <ListRow key={e.egg.id} egg={e.egg} cheapest={cheapest} onOpen={() => open(e)} />
                        ))
                    )}
                    {foundListings.length > 0 && (
                        <section className={'mt-4'}>
                            <h2 className={'mb-2 px-1 font-header text-lg font-medium text-gray-50'}>
                                From the community
                            </h2>
                            {foundListings.map((l) => (
                                <ListingListRow key={l.id} listing={l} onOpen={() => openListing(l)} />
                            ))}
                        </section>
                    )}
                    {botSearch && botSearch.results.length > 0 && (
                        <Carousel
                            title={'Bots'}
                            subtitle={`${botSearch.total.toLocaleString()} found on GitHub`}
                            onSeeAll={() => history.push(`/bots?q=${encodeURIComponent(text)}`)}
                        >
                            {botSearch.results.slice(0, 12).map((repo) => (
                                <BotShelfCard key={repo.fullName} repo={repo} onOpen={() => openBot(repo)} />
                            ))}
                        </Carousel>
                    )}
                </div>
            )}

            {/* nothing enabled yet */}
            {options && !text && entries.length === 0 && listings.length === 0 && tab !== 'bots' && (
                <div className={'mt-8 rounded-2xl border border-gray-500 bg-gray-700 p-6 text-center'}>
                    <p className={'font-header text-lg text-gray-50'}>No games in the store yet</p>
                    <p className={'mt-1 text-sm text-gray-300'}>
                        An administrator picks which games and apps appear here under Admin → Server plans.
                    </p>
                </div>
            )}

            {options && !text && tab === 'home' && (
                <>
                    {featured && <Hero entry={featured} cheapest={cheapest} onOpen={() => open(featured)} />}
                    {shelf('Popular game servers', games.slice(0, 12), 'Start one in a tap', () => goTab('games'))}
                    {listingShelf(
                        'Made by the community',
                        listings.slice(0, 12),
                        'Bots and games published by members'
                    )}
                    {gameCategories.length > 1 && (
                        <section className={'mt-8'}>
                            <h2 className={'mb-3 px-1 font-header text-lg font-medium text-gray-50 sm:text-xl'}>
                                Explore games
                            </h2>
                            <CategoryTiles categories={gameCategories} onPick={(id) => goTab('games', id)} />
                        </section>
                    )}
                    {platforms.map((p) => (
                        <BotShelf
                            key={p}
                            platform={p}
                            onOpen={openBot}
                            onSeeAll={() => history.push(`/bots?platform=${p}`)}
                        />
                    ))}
                    {shelf('Apps & tools', apps, 'Voice servers, databases and runtimes')}
                    <div className={'mt-8 flex flex-col gap-3 rounded-2xl bg-gray-700 p-5 sm:flex-row sm:items-center'}>
                        <div className={'flex-1'}>
                            <p className={'font-header text-lg font-medium text-gray-50'}>Made a bot or a game?</p>
                            <p className={'text-sm text-gray-300'}>
                                Add your icon, pictures and a video and show it to everyone here.
                            </p>
                        </div>
                        <div className={'flex gap-2'}>
                            <button
                                type={'button'}
                                onClick={() => history.push('/store/publish')}
                                className={
                                    'rounded-full bg-primary-500 px-5 py-2 text-sm font-medium text-primary-50 hover:bg-primary-400'
                                }
                            >
                                Publish
                            </button>
                            <button
                                type={'button'}
                                onClick={() => history.push('/store/mine')}
                                className={
                                    'rounded-full border border-gray-400 px-5 py-2 text-sm text-gray-100 hover:bg-gray-600'
                                }
                            >
                                My listings
                            </button>
                        </div>
                    </div>
                    {entries.length > 0 && (
                        <section className={'mt-8'}>
                            <h2 className={'mb-2 px-1 font-header text-lg font-medium text-gray-50 sm:text-xl'}>
                                Suggested for you
                            </h2>
                            {entries.slice(0, 5).map((e) => (
                                <ListRow key={e.egg.id} egg={e.egg} cheapest={cheapest} onOpen={() => open(e)} />
                            ))}
                        </section>
                    )}
                </>
            )}

            {options && !text && tab === 'games' && (games.length > 0 || communityGames.length > 0) && (
                <>
                    <div className={'mt-5 flex gap-2 overflow-x-auto pb-1'} style={{ scrollbarWidth: 'none' }}>
                        <button type={'button'} className={chip(category === null)} onClick={() => setCategory(null)}>
                            All
                        </button>
                        {gameCategories.map(({ category: c }) => (
                            <button
                                key={c.id}
                                type={'button'}
                                className={chip(category === c.id)}
                                onClick={() => setCategory(c.id)}
                            >
                                {c.label}
                            </button>
                        ))}
                    </div>
                    {category === null ? (
                        <>
                            <section className={'mt-6'}>
                                <h2 className={'mb-3 px-1 font-header text-lg font-medium text-gray-50 sm:text-xl'}>
                                    Explore games
                                </h2>
                                <CategoryTiles categories={gameCategories} onPick={setCategory} />
                            </section>
                            {listingShelf('Community games', communityGames, 'Published by members')}
                            {groupByCategory(games).map((g) => (
                                <React.Fragment key={g.category.id}>
                                    {shelf(g.category.label, g.entries, undefined, () => setCategory(g.category.id))}
                                </React.Fragment>
                            ))}
                        </>
                    ) : (
                        <div className={'mt-4'}>
                            {communityGames
                                .filter((l) => (l.category === 'other' ? 'other-games' : l.category) === category)
                                .map((l) => (
                                    <ListingListRow key={`c${l.id}`} listing={l} onOpen={() => openListing(l)} />
                                ))}
                            {games
                                .filter((g) => g.category.id === category)
                                .map((e) => (
                                    <ListRow key={e.egg.id} egg={e.egg} cheapest={cheapest} onOpen={() => open(e)} />
                                ))}
                        </div>
                    )}
                </>
            )}

            {tab === 'bots' && !text && (
                <>
                    <div className={'mt-5 rounded-2xl border border-gray-500 bg-gray-700 p-4 text-sm text-gray-200'}>
                        Bots are open-source projects found on GitHub. Tap one to run it on your own server.{' '}
                        <button
                            type={'button'}
                            className={'text-primary-400 hover:underline'}
                            onClick={() => history.push('/bots')}
                        >
                            Open the full Bot Hub
                        </button>
                    </div>
                    {listingShelf('Community bots', communityBots, 'Published by members, deploy in one tap')}
                    {platforms.map((p) => (
                        <BotShelf
                            key={p}
                            platform={p}
                            onOpen={openBot}
                            onSeeAll={() => history.push(`/bots?platform=${p}`)}
                        />
                    ))}
                </>
            )}

            <p className={'mt-10 text-center text-2xs text-gray-400'}>
                Bots come from GitHub and are not reviewed by Joytree. Read a bot&apos;s code before you run it.
            </p>

            {deploying && botInfo && <DeployModal repo={deploying} info={botInfo} onClose={() => setDeploying(null)} />}
        </PageContentBlock>
    );
};
