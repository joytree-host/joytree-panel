import React, { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import useSWR from 'swr';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faSearch } from '@fortawesome/free-solid-svg-icons';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import Select from '@/components/elements/Select';
import { Button } from '@/components/elements/button/index';
import { httpErrorToHuman } from '@/api/http';
import { BotPlatformId, BotRepo, BotSort, getBotHub, searchBots } from '@/api/bots';
import BotCard from '@/components/bots/BotCard';
import DeployModal from '@/components/bots/DeployModal';
import { looksLikeRepoUrl, PLATFORM_COLORS } from '@/lib/botFormat';
import { compactNumber } from '@/lib/storeFormat';

const useDebounced = <T,>(value: T, ms: number): T => {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const t = setTimeout(() => setDebounced(value), ms);
        return () => clearTimeout(t);
    }, [value, ms]);

    return debounced;
};

const pill = (active: boolean) =>
    `rounded-full border px-3 py-1 text-sm transition-colors ${
        active
            ? 'border-primary-500 bg-primary-500 text-primary-50'
            : 'border-gray-500 bg-gray-700 text-gray-200 hover:border-gray-400'
    }`;

export default () => {
    const location = useLocation();
    const initial = new URLSearchParams(location.search).get('q') || '';

    const [query, setQuery] = useState(initial);
    const initialPlatform = new URLSearchParams(location.search).get('platform');
    const [platform, setPlatform] = useState<'all' | BotPlatformId>(
        initialPlatform === 'telegram' || initialPlatform === 'whatsapp' || initialPlatform === 'discord'
            ? initialPlatform
            : 'all'
    );
    const [language, setLanguage] = useState('');
    const [sort, setSort] = useState<'auto' | BotSort>('auto');
    const [page, setPage] = useState(1);
    const [deploying, setDeploying] = useState<BotRepo | null>(null);

    // a pasted GitHub address becomes a plain search for that repository's name
    const pasted = looksLikeRepoUrl(query);
    const text = useDebounced((pasted ? pasted.split('/')[1] : query).trim(), 400);
    const effectiveSort: BotSort = sort === 'auto' ? (text ? 'best' : 'stars') : sort;

    const { data: info, error: infoError } = useSWR('bots:info', getBotHub, { revalidateOnFocus: false });
    const { data, error } = useSWR(
        info ? ['bots:search', text, platform, language, effectiveSort, page] : null,
        () => searchBots({ q: text, platform, language, sort: effectiveSort, page }),
        { revalidateOnFocus: false, shouldRetryOnError: false }
    );

    useEffect(() => {
        const q = text ? `?q=${encodeURIComponent(text)}` : '';
        window.history.replaceState(null, document.title, `/bots${q}`);
    }, [text]);

    const reset = (fn: () => void) => () => {
        fn();
        setPage(1);
    };

    const failure = infoError || error;
    const loading = !data && !failure;

    return (
        <PageContentBlock title={'Bot Hub'}>
            <div className={'mb-4'}>
                <h1 className={'font-header text-2xl font-medium text-gray-50'}>Bot Hub</h1>
                <p className={'text-sm text-gray-300'}>
                    Find Telegram, WhatsApp and Discord bots on GitHub and deploy one to your own server.
                </p>
            </div>

            <div className={'relative mb-3'}>
                <FontAwesomeIcon
                    icon={faSearch}
                    className={'pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-300'}
                />
                <input
                    type={'search'}
                    value={query}
                    onChange={(e) => {
                        setQuery(e.target.value);
                        setPage(1);
                    }}
                    placeholder={'Search bots, e.g. music, moderation, downloader…'}
                    aria-label={'Search bots on GitHub'}
                    autoFocus
                    className={
                        'w-full rounded border-2 border-gray-500 bg-gray-600 py-3 pl-10 pr-3 text-sm text-gray-200 outline-none hover:border-gray-400 focus:border-primary-500'
                    }
                />
            </div>

            <div className={'mb-4 flex flex-wrap items-center gap-2'}>
                <button type={'button'} className={pill(platform === 'all')} onClick={reset(() => setPlatform('all'))}>
                    All
                </button>
                {(info?.platforms ?? []).map((p) => (
                    <button
                        key={p.id}
                        type={'button'}
                        className={pill(platform === p.id)}
                        onClick={reset(() => setPlatform(p.id))}
                    >
                        <span
                            className={'mr-1.5 inline-block h-2 w-2 rounded-full align-middle'}
                            style={{ background: PLATFORM_COLORS[p.id] }}
                        />
                        {p.label}
                    </button>
                ))}
                <div className={'ml-auto flex gap-2'}>
                    <Select
                        aria-label={'Language'}
                        value={language}
                        onChange={(e) => reset(() => setLanguage(e.target.value))()}
                    >
                        <option value={''}>Any language</option>
                        {(info?.languages ?? []).map((l) => (
                            <option key={l} value={l}>
                                {l}
                            </option>
                        ))}
                    </Select>
                    <Select
                        aria-label={'Sort by'}
                        value={sort}
                        onChange={(e) => reset(() => setSort(e.target.value as 'auto' | BotSort))()}
                    >
                        <option value={'auto'}>{text ? 'Best match' : 'Most stars'}</option>
                        <option value={'stars'}>Most stars</option>
                        <option value={'updated'}>Recently updated</option>
                    </Select>
                </div>
            </div>

            {info && !info.deploy.enabled && (
                <p className={'mb-4 rounded border border-gray-500 bg-gray-700 p-3 text-sm text-gray-200'}>
                    You can browse bots here, but deploying is not switched on for this panel yet.
                </p>
            )}
            {info?.deploy.enabled && (
                <p className={'mb-4 text-xs text-gray-300'}>
                    You have used {info.deploy.used} of {info.deploy.maxPerUser} bot slots.
                </p>
            )}

            {failure && (
                <p role={'alert'} className={'rounded border border-red-500 bg-gray-700 p-4 text-sm text-red-400'}>
                    {httpErrorToHuman(failure)}
                </p>
            )}

            {loading && <Spinner size={'large'} centered />}

            {data && data.results.length === 0 && (
                <p className={'py-10 text-center text-sm text-gray-300'}>
                    No bots found{text ? ` for “${text}”` : ''}. Try fewer words, or a different platform or language.
                </p>
            )}

            {data && data.results.length > 0 && (
                <>
                    <p className={'mb-3 text-xs text-gray-300'}>
                        {compactNumber(data.total)} bots on GitHub
                        {data.partial && ' (one platform did not answer, so this list may be incomplete)'}
                    </p>
                    <div className={'grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3'}>
                        {data.results.map((repo) => (
                            <BotCard key={repo.fullName} repo={repo} info={info} onDeploy={() => setDeploying(repo)} />
                        ))}
                    </div>
                    <div className={'mt-5 flex items-center justify-center gap-3'}>
                        <Button.Text type={'button'} disabled={data.page <= 1} onClick={() => setPage(data.page - 1)}>
                            Previous
                        </Button.Text>
                        <span className={'text-sm text-gray-300'}>
                            Page {data.page} of {data.pages}
                        </span>
                        <Button.Text
                            type={'button'}
                            disabled={data.page >= data.pages}
                            onClick={() => setPage(data.page + 1)}
                        >
                            Next
                        </Button.Text>
                    </div>
                </>
            )}

            <p className={'mt-8 text-center text-2xs text-gray-400'}>
                Results come from GitHub repositories tagged <code>telegram-bot</code>, <code>whatsapp-bot</code> or{' '}
                <code>discord-bot</code>. Joytree does not review them: read a bot&apos;s code before you run it.
            </p>

            {deploying && info && <DeployModal repo={deploying} info={info} onClose={() => setDeploying(null)} />}
        </PageContentBlock>
    );
};
