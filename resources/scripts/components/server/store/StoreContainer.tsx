import React, { useEffect, useMemo, useRef, useState } from 'react';
import useSWR from 'swr';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faSearch } from '@fortawesome/free-solid-svg-icons';
import { ServerContext } from '@/state/server';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import FlashMessageRender from '@/components/FlashMessageRender';
import Spinner from '@/components/elements/Spinner';
import Select from '@/components/elements/Select';
import { Button } from '@/components/elements/button/index';
import useFlash from '@/plugins/useFlash';
import { httpErrorToHuman } from '@/api/http';
import {
    getInstalled,
    getStoreProfile,
    getStoreVersions,
    installItem,
    InstallResult,
    searchStore,
    StoreItem,
    StoreResults,
    StoreSort,
    StoreSource,
    StoreType,
    uninstallItem,
    StoreInstall,
} from '@/api/server/store';
import { FAMILY_LABELS, isGameVersion } from '@/lib/storeFormat';
import ItemCard from '@/components/server/store/ItemCard';
import InstallModal from '@/components/server/store/InstallModal';
import InstalledList, { needsPolling } from '@/components/server/store/InstalledList';

const TYPE_LABELS: Record<StoreType, string> = {
    plugin: 'Plugins',
    mod: 'Mods',
    modpack: 'Modpacks',
    datapack: 'Datapacks',
};
const VERSION_HINTS = ['1.21.4', '1.21.1', '1.20.6', '1.20.4', '1.20.1', '1.19.4', '1.18.2', '1.16.5'];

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
            ? 'border-blue-500 bg-blue-500 text-white'
            : 'border-gray-500 bg-gray-700 text-gray-200 hover:border-gray-400'
    }`;

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { addFlash, clearFlashes } = useFlash();

    const { data: profile, error: profileError } = useSWR(['store:profile', uuid], () => getStoreProfile(uuid), {
        revalidateOnFocus: false,
    });
    const { data: installed, mutate: refreshInstalled } = useSWR(['store:installed', uuid], () => getInstalled(uuid));

    const [tab, setTab] = useState<'browse' | 'installed'>('browse');
    const [typeChoice, setTypeChoice] = useState<StoreType | null>(null);
    const [source, setSource] = useState<StoreSource>('modrinth');
    const [query, setQuery] = useState('');
    const [sort, setSort] = useState<StoreSort | 'auto'>('auto');
    const [versionChoice, setVersionChoice] = useState<string | null>(null);
    const [page, setPage] = useState(1);
    const [busy, setBusy] = useState<string[]>([]);
    const [details, setDetails] = useState<StoreItem | null>(null);

    const type: StoreType = typeChoice ?? profile?.supports[0] ?? 'plugin';
    const gameVersion = versionChoice ?? profile?.version ?? '';
    const debouncedQuery = useDebounced(query.trim(), 350);
    const debouncedVersion = useDebounced(gameVersion.trim(), 500);
    const versionForApi = isGameVersion(debouncedVersion) ? debouncedVersion : '';
    const effectiveSort: StoreSort = sort === 'auto' ? (debouncedQuery ? 'relevance' : 'downloads') : sort;
    const effectiveSource: StoreSource = type === 'plugin' ? source : 'modrinth';

    const { data: results, error } = useSWR<StoreResults>(
        profile
            ? ['store:search', uuid, effectiveSource, type, debouncedQuery, effectiveSort, versionForApi, page]
            : null,
        () =>
            searchStore(uuid, {
                source: effectiveSource,
                type,
                q: debouncedQuery,
                sort: effectiveSort,
                version: versionForApi,
                page,
            }),
        { revalidateOnFocus: false }
    );

    // keep showing the previous page of results while the next one loads, so the list does not flash empty
    const lastResults = useRef<StoreResults | undefined>();
    if (results) lastResults.current = results;
    const shown = results ?? lastResults.current;
    const loading = !results && !error;

    // while something is still downloading, check on it every few seconds
    useEffect(() => {
        if (!needsPolling(installed)) return;
        const timer = setInterval(() => refreshInstalled(), 3000);
        return () => clearInterval(timer);
    }, [installed]);

    const installedMap = useMemo(() => {
        const map = new Map<string, StoreInstall>();
        (installed ?? []).forEach((i) => map.set(`${i.source}:${i.projectId}`, i));
        return map;
    }, [installed]);

    const resetPage =
        <A extends unknown[]>(fn: (...args: A) => void) =>
        (...args: A) => {
            setPage(1);
            fn(...args);
        };

    const announce = (item: Pick<StoreItem, 'title'>, result: InstallResult, versionName?: string) => {
        clearFlashes('store');
        const extra = result.dependencies.length
            ? ` Also installing what it needs: ${result.dependencies.join(', ')}.`
            : '';
        const restart =
            result.install.type === 'modpack'
                ? ' The pack is installing in the background; follow it under "Installed".'
                : ' Restart your server to load it.';
        addFlash({
            key: 'store',
            type: 'success',
            title: result.replaced ? 'Updated' : 'Installing',
            message: `${item.title}${
                versionName ? ` ${versionName}` : ''
            } is on its way to your server.${extra}${restart}`,
        });
        (result.warnings ?? []).forEach((message) =>
            addFlash({ key: 'store', type: 'warning', title: 'Heads up', message })
        );
        refreshInstalled();
    };

    const quickInstall = async (item: StoreItem) => {
        const key = `${item.source}:${item.id}`;
        setBusy((b) => [...b, key]);
        clearFlashes('store');
        try {
            const { versions } = await getStoreVersions(uuid, item, versionForApi);
            const pick =
                versions.find((v) => v.installable && v.channel === 'release') ?? versions.find((v) => v.installable);
            if (!pick) {
                addFlash({
                    key: 'store',
                    type: 'warning',
                    title: 'No matching version',
                    message: `${item.title} has no version for this server${
                        versionForApi ? ` on Minecraft ${versionForApi}` : ''
                    }. Try another game version, or open Versions to see what exists.`,
                });
                return;
            }
            announce(item, await installItem(uuid, item, pick.id), pick.versionNumber);
        } catch (e) {
            addFlash({ key: 'store', type: 'error', title: 'Could not install', message: httpErrorToHuman(e) });
        } finally {
            setBusy((b) => b.filter((k) => k !== key));
        }
    };

    const remove = async (install: StoreInstall) => {
        clearFlashes('store');
        try {
            await uninstallItem(uuid, install.id);
            addFlash({
                key: 'store',
                type: 'success',
                title: 'Removed',
                message: `${install.title} was removed. Restart your server to unload it.`,
            });
            refreshInstalled();
        } catch (e) {
            addFlash({ key: 'store', type: 'error', title: 'Could not remove', message: httpErrorToHuman(e) });
        }
    };

    const activeCount = (installed ?? []).filter((i) => i.status === 'pending' || i.status === 'running').length;

    return (
        <ServerContentBlock title={'Store'}>
            <FlashMessageRender byKey={'store'} className={'mb-4'} />

            <div className={'mb-4'}>
                <h1 className={'font-header text-2xl font-medium text-gray-50'}>Plugin &amp; mod store</h1>
                <p className={'text-sm text-gray-300'}>
                    {profile
                        ? `${FAMILY_LABELS[profile.family] ?? profile.family}${
                              profile.version ? ` · Minecraft ${profile.version}` : ''
                          } — results are filtered to what works on this server.`
                        : 'Browse Modrinth and SpigotMC and install with one click.'}
                </p>
            </div>

            {profileError && <p className={'text-sm text-red-400'}>{httpErrorToHuman(profileError)}</p>}
            {!profile && !profileError && <Spinner size={'large'} centered />}

            {profile && (
                <>
                    <div className={'mb-4 flex gap-2 border-b border-gray-500'}>
                        {(['browse', 'installed'] as const).map((t) => (
                            <button
                                key={t}
                                type={'button'}
                                onClick={() => setTab(t)}
                                className={`-mb-px border-b-2 px-3 py-2 text-sm font-medium ${
                                    tab === t
                                        ? 'border-blue-500 text-gray-50'
                                        : 'border-transparent text-gray-300 hover:text-gray-50'
                                }`}
                            >
                                {t === 'browse' ? 'Browse' : 'Installed'}
                                {t === 'installed' && !!installed?.length && (
                                    <span className={'ml-2 rounded-full bg-gray-500 px-2 text-xs'}>
                                        {activeCount > 0 ? `${activeCount} installing` : installed.length}
                                    </span>
                                )}
                            </button>
                        ))}
                    </div>

                    {tab === 'installed' && (
                        <>
                            {!installed ? (
                                <Spinner size={'large'} centered />
                            ) : (
                                <InstalledList installs={installed} onRemove={remove} />
                            )}
                        </>
                    )}

                    {tab === 'browse' && (
                        <>
                            <div className={'mb-3 flex flex-wrap gap-2'}>
                                {profile.supports.map((t) => (
                                    <button
                                        key={t}
                                        type={'button'}
                                        className={pill(type === t)}
                                        onClick={resetPage(() => setTypeChoice(t))}
                                    >
                                        {TYPE_LABELS[t]}
                                    </button>
                                ))}
                            </div>

                            <div className={'relative mb-3'}>
                                <FontAwesomeIcon
                                    icon={faSearch}
                                    className={
                                        'pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-300'
                                    }
                                />
                                <input
                                    type={'search'}
                                    value={query}
                                    onChange={(e) => resetPage(setQuery)(e.target.value)}
                                    placeholder={`Search ${TYPE_LABELS[type].toLowerCase()}…`}
                                    aria-label={'Search'}
                                    className={
                                        'w-full rounded border-2 border-gray-500 bg-gray-600 py-3 pl-10 pr-3 text-sm text-gray-200 outline-none hover:border-gray-400 focus:border-blue-400'
                                    }
                                />
                            </div>

                            <div className={'mb-4 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center'}>
                                {type === 'plugin' && (
                                    <div className={'col-span-2 flex gap-2'}>
                                        <button
                                            type={'button'}
                                            className={pill(source === 'modrinth')}
                                            onClick={resetPage(() => setSource('modrinth'))}
                                        >
                                            Modrinth
                                        </button>
                                        <button
                                            type={'button'}
                                            className={pill(source === 'spigot')}
                                            onClick={resetPage(() => setSource('spigot'))}
                                        >
                                            SpigotMC
                                        </button>
                                    </div>
                                )}
                                <Select
                                    aria-label={'Sort by'}
                                    value={sort}
                                    onChange={(e) => resetPage(setSort)(e.target.value as StoreSort | 'auto')}
                                    className={'sm:w-44'}
                                >
                                    <option value={'auto'}>{debouncedQuery ? 'Best match' : 'Most downloaded'}</option>
                                    <option value={'downloads'}>Most downloaded</option>
                                    <option value={'follows'}>
                                        {effectiveSource === 'spigot' ? 'Most liked' : 'Most followed'}
                                    </option>
                                    <option value={'newest'}>Newest</option>
                                    <option value={'updated'}>Recently updated</option>
                                </Select>
                                {effectiveSource === 'modrinth' && (
                                    <>
                                        <input
                                            list={'store-versions'}
                                            value={gameVersion}
                                            onChange={(e) => resetPage(setVersionChoice)(e.target.value)}
                                            placeholder={'Any Minecraft version'}
                                            aria-label={'Minecraft version'}
                                            className={
                                                'w-full rounded border border-gray-500 bg-gray-600 p-3 text-sm text-gray-200 outline-none hover:border-gray-400 focus:border-blue-400 sm:w-48'
                                            }
                                        />
                                        <datalist id={'store-versions'}>
                                            {(profile.version && !VERSION_HINTS.includes(profile.version)
                                                ? [profile.version, ...VERSION_HINTS]
                                                : VERSION_HINTS
                                            ).map((v) => (
                                                <option key={v} value={v} />
                                            ))}
                                        </datalist>
                                    </>
                                )}
                            </div>
                            {effectiveSource === 'spigot' && (
                                <p className={'-mt-2 mb-4 text-xs text-gray-300'}>
                                    SpigotMC plugins install their latest version. Paid and externally hosted plugins
                                    link to their SpigotMC page.
                                </p>
                            )}

                            {error && <p className={'mb-4 text-sm text-red-400'}>{httpErrorToHuman(error)}</p>}

                            <div className={`space-y-2 transition-opacity ${loading ? 'opacity-50' : ''}`}>
                                {shown?.results.map((item) => (
                                    <ItemCard
                                        key={`${item.source}:${item.id}`}
                                        item={item}
                                        installed={installedMap.get(`${item.source}:${item.id}`)}
                                        busy={busy.includes(`${item.source}:${item.id}`)}
                                        onInstall={() => quickInstall(item)}
                                        onDetails={() => setDetails(item)}
                                    />
                                ))}
                                {shown && shown.results.length === 0 && !loading && (
                                    <p className={'py-10 text-center text-sm text-gray-300'}>
                                        Nothing found{debouncedQuery ? ` for “${debouncedQuery}”` : ''}. Try a different
                                        search
                                        {versionForApi ? ' or clear the Minecraft version filter' : ''}.
                                    </p>
                                )}
                                {!shown && loading && <Spinner size={'large'} centered />}
                            </div>

                            {shown && shown.pages > 1 && (
                                <div className={'mt-4 flex items-center justify-between'}>
                                    <Button.Text
                                        type={'button'}
                                        disabled={page <= 1}
                                        onClick={() => setPage((p) => Math.max(1, p - 1))}
                                    >
                                        ← Previous
                                    </Button.Text>
                                    <span className={'text-xs text-gray-300'}>
                                        Page {shown.page} of {shown.pages}
                                    </span>
                                    <Button.Text
                                        type={'button'}
                                        disabled={page >= shown.pages}
                                        onClick={() => setPage((p) => p + 1)}
                                    >
                                        Next →
                                    </Button.Text>
                                </div>
                            )}
                        </>
                    )}
                </>
            )}

            {details && (
                <InstallModal
                    item={details}
                    gameVersion={versionForApi}
                    onClose={() => setDetails(null)}
                    onInstalled={(result) => announce(details, result)}
                />
            )}
        </ServerContentBlock>
    );
};
