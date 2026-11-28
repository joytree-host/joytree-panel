import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useHistory, useRouteMatch } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faAdjust,
    faCogs,
    faHistory,
    faKey,
    faLayerGroup,
    faRobot,
    faSearch,
    faServer,
    faSignOutAlt,
    faTerminal,
    faUser,
    faUsers,
} from '@fortawesome/free-solid-svg-icons';
import useSWR from 'swr';
import { useStoreState } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import getServers from '@/api/getServers';
import http from '@/api/http';
import { ip } from '@/lib/formatters';
import useEventListener from '@/plugins/useEventListener';
import Tooltip from '@/components/elements/tooltip/Tooltip';
import ServerCommandSource from '@/components/palette/ServerCommandSource';
import { fuzzyMatch } from '@/components/palette/fuzzy';
import { Command } from '@/components/palette/types';

interface Ranked {
    command: Command;
    indices: number[];
}

const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);
const MOD = isMac ? '⌘' : 'Ctrl';

const theme = () => (window as unknown as { JTTheme?: { get: () => string; toggle: () => void } }).JTTheme;

const Highlighted = ({ text, indices }: { text: string; indices: number[] }) => {
    if (indices.length === 0) return <>{text}</>;
    const hit = new Set(indices);
    return (
        <>
            {Array.from(text).map((ch, i) =>
                hit.has(i) ? (
                    <span key={i} className={'text-primary-400 font-semibold'}>
                        {ch}
                    </span>
                ) : (
                    <React.Fragment key={i}>{ch}</React.Fragment>
                )
            )}
        </>
    );
};

export default () => {
    const history = useHistory();
    const inServer = !!useRouteMatch('/server/:id');
    const rootAdmin = useStoreState((state: ApplicationStore) => state.user.data?.rootAdmin);

    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const [serverCommands, setServerCommands] = useState<Command[]>([]);
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLDivElement>(null);

    const { data: servers } = useSWR(open ? 'command-palette-servers' : null, () => getServers({}), {
        revalidateOnFocus: false,
    });

    useEventListener('keydown', (e: KeyboardEvent) => {
        if ((e.metaKey || e.ctrlKey) && !e.altKey && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            setOpen((value) => !value);
        }
    });

    useEffect(() => {
        if (open) {
            setQuery('');
            setActive(0);
        } else {
            setServerCommands([]);
        }
    }, [open]);

    const close = useCallback(() => setOpen(false), []);

    const baseCommands = useMemo<Command[]>(() => {
        const go = (path: string) => () => history.push(path);
        const list: Command[] = [];

        (servers?.items ?? []).forEach((server) => {
            const allocation = server.allocations.find((a) => a.isDefault);
            list.push({
                id: `server-${server.uuid}`,
                group: 'Servers',
                title: server.name,
                subtitle: [server.node, allocation && `${allocation.alias || ip(allocation.ip)}:${allocation.port}`]
                    .filter(Boolean)
                    .join('  ·  '),
                keywords: `${server.description ?? ''} ${server.node}`,
                icon: faServer,
                run: go(`/server/${server.id}`),
            });
        });

        list.push(
            {
                id: 'go-dashboard',
                group: 'Go to',
                title: 'Dashboard',
                keywords: 'home servers list',
                icon: faLayerGroup,
                run: go('/'),
            },
            {
                id: 'go-bots',
                group: 'Go to',
                title: 'Bot Hub',
                keywords: 'deploy bot telegram whatsapp discord github',
                icon: faRobot,
                run: go('/bots'),
            },
            {
                id: 'go-account',
                group: 'Go to',
                title: 'Account settings',
                keywords: 'profile email password two factor 2fa',
                icon: faUser,
                run: go('/account'),
            },
            {
                id: 'go-api',
                group: 'Go to',
                title: 'API credentials',
                keywords: 'key token',
                icon: faKey,
                run: go('/account/api'),
            },
            {
                id: 'go-ssh',
                group: 'Go to',
                title: 'SSH keys',
                keywords: 'sftp public key',
                icon: faKey,
                run: go('/account/ssh'),
            },
            {
                id: 'go-activity',
                group: 'Go to',
                title: 'Account activity',
                keywords: 'log history audit',
                icon: faHistory,
                run: go('/account/activity'),
            }
        );

        if (rootAdmin) {
            const admin = (path: string) => () => {
                // the admin area is a normal server-rendered page, not part of the React app
                window.location.href = path;
            };
            list.push(
                {
                    id: 'admin-home',
                    group: 'Admin',
                    title: 'Admin overview',
                    keywords: 'administration',
                    icon: faCogs,
                    run: admin('/admin'),
                },
                {
                    id: 'admin-servers',
                    group: 'Admin',
                    title: 'Admin: Servers',
                    icon: faServer,
                    run: admin('/admin/servers'),
                },
                {
                    id: 'admin-nodes',
                    group: 'Admin',
                    title: 'Admin: Nodes',
                    keywords: 'wings',
                    icon: faServer,
                    run: admin('/admin/nodes'),
                },
                { id: 'admin-users', group: 'Admin', title: 'Admin: Users', icon: faUsers, run: admin('/admin/users') },
                {
                    id: 'admin-settings',
                    group: 'Admin',
                    title: 'Admin: Panel settings',
                    keywords: 'mail email',
                    icon: faCogs,
                    run: admin('/admin/settings'),
                }
            );
        }

        list.push(
            {
                id: 'act-theme',
                group: 'Actions',
                title: theme()?.get() === 'light' ? 'Switch to dark theme' : 'Switch to light theme',
                keywords: 'appearance mode colors',
                icon: faAdjust,
                run: () => theme()?.toggle(),
            },
            {
                id: 'act-signout',
                group: 'Actions',
                title: 'Sign out',
                keywords: 'logout log out',
                icon: faSignOutAlt,
                run: () => {
                    http.post('/auth/logout').finally(() => {
                        // @ts-expect-error this is valid
                        window.location = '/';
                    });
                },
            }
        );

        return list;
    }, [servers, rootAdmin, history, open]);

    const results = useMemo<Ranked[]>(() => {
        const all = [...serverCommands, ...baseCommands];

        // "> something" is a console command, nothing else is searched
        if (query.startsWith('>')) {
            return all.filter((c) => c.id === 'srv-console-command').map((command) => ({ command, indices: [] }));
        }

        const fileQuery = query.slice(query.lastIndexOf('/') + 1);
        const perGroup = new Map<string, number>();
        const scored: { command: Command; indices: number[]; score: number; order: number }[] = [];

        all.forEach((command, order) => {
            const q = command.scope === 'file' ? fileQuery : query;
            const match = fuzzyMatch(q, command.title, `${command.keywords ?? ''} ${command.subtitle ?? ''}`);
            if (match) scored.push({ command, indices: match.indices, score: match.score, order });
        });

        const searching = query.trim().length > 0;
        const groupBest = new Map<string, number>();
        const groupOrder: string[] = [];
        scored.forEach((s) => {
            if (!groupOrder.includes(s.command.group)) groupOrder.push(s.command.group);
            groupBest.set(s.command.group, Math.max(groupBest.get(s.command.group) ?? -1, s.score));
        });
        const orderedGroups = searching
            ? [...groupOrder].sort((a, b) => (groupBest.get(b) ?? 0) - (groupBest.get(a) ?? 0))
            : groupOrder;

        const limit = (group: string) =>
            group === 'Files'
                ? 12
                : group.startsWith('This server')
                ? 16
                : searching
                ? 8
                : group === 'Servers'
                ? 6
                : 10;

        return orderedGroups.flatMap((group) =>
            scored
                .filter((s) => s.command.group === group)
                .sort((a, b) => (searching ? b.score - a.score : 0) || a.order - b.order)
                .filter(() => {
                    const n = (perGroup.get(group) ?? 0) + 1;
                    perGroup.set(group, n);
                    return n <= limit(group);
                })
                .map(({ command, indices }) => ({ command, indices }))
        );
    }, [serverCommands, baseCommands, query]);

    useEffect(() => setActive(0), [query]);

    useEffect(() => {
        listRef.current?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' });
    }, [active, results]);

    const choose = (ranked?: Ranked) => {
        if (!ranked) return;
        close();
        ranked.command.run();
    };

    const onKeyDown = (e: React.KeyboardEvent) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            close();
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive((i) => (results.length ? (i + 1) % results.length : 0));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((i) => (results.length ? (i - 1 + results.length) % results.length : 0));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            choose(results[active]);
        }
    };

    let lastGroup = '';

    return (
        <>
            {open && inServer && <ServerCommandSource open={open} query={query} onCommands={setServerCommands} />}
            <Tooltip placement={'bottom'} content={`Search and commands (${MOD} K)`}>
                <button type={'button'} aria-label={'Open command palette'} onClick={() => setOpen(true)}>
                    <FontAwesomeIcon icon={faSearch} />
                </button>
            </Tooltip>
            {open &&
                createPortal(
                    <div
                        className={'fixed inset-0 z-[9999] flex items-start justify-center px-3 pt-[10vh] sm:pt-[14vh]'}
                        style={{ backgroundColor: 'rgba(1, 4, 9, 0.6)' }}
                        onMouseDown={(e) => e.target === e.currentTarget && close()}
                    >
                        <div
                            role={'dialog'}
                            aria-modal={'true'}
                            aria-label={'Command palette'}
                            className={
                                'w-full max-w-xl overflow-hidden rounded-xl border border-gray-500 bg-gray-700 text-gray-100 shadow-2xl'
                            }
                            onKeyDown={onKeyDown}
                        >
                            <div className={'flex items-center border-b border-gray-500 px-4'}>
                                <FontAwesomeIcon icon={faSearch} className={'text-gray-300'} />
                                <input
                                    ref={inputRef}
                                    autoFocus
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                    placeholder={
                                        inServer
                                            ? 'Search, jump to files, or type > to run a command'
                                            : 'Search servers, pages and actions'
                                    }
                                    role={'combobox'}
                                    aria-expanded={true}
                                    aria-controls={'jt-palette-list'}
                                    aria-activedescendant={results[active] ? `jt-palette-${active}` : undefined}
                                    autoComplete={'off'}
                                    spellCheck={false}
                                    className={
                                        'h-14 w-full border-0 bg-transparent px-3 text-base text-gray-50 placeholder-gray-300 outline-none ring-0 focus:ring-0'
                                    }
                                />
                                <kbd className={'rounded border border-gray-500 px-1.5 py-0.5 text-2xs text-gray-300'}>
                                    esc
                                </kbd>
                            </div>

                            <div
                                ref={listRef}
                                id={'jt-palette-list'}
                                role={'listbox'}
                                className={'max-h-[50vh] overflow-y-auto py-2'}
                            >
                                {results.length === 0 && (
                                    <p className={'px-4 py-8 text-center text-sm text-gray-300'}>
                                        {query.startsWith('>')
                                            ? 'Console commands can be sent while you are on a running server.'
                                            : `Nothing found for "${query}"`}
                                    </p>
                                )}
                                {results.map((r, i) => {
                                    const header = r.command.group !== lastGroup ? r.command.group : null;
                                    lastGroup = r.command.group;
                                    return (
                                        <React.Fragment key={r.command.id}>
                                            {header && (
                                                <div
                                                    className={
                                                        'px-4 pb-1 pt-3 text-2xs font-semibold uppercase tracking-wider text-gray-300'
                                                    }
                                                >
                                                    {header}
                                                </div>
                                            )}
                                            <div
                                                id={`jt-palette-${i}`}
                                                role={'option'}
                                                aria-selected={i === active}
                                                data-active={i === active}
                                                onMouseMove={() => i !== active && setActive(i)}
                                                onClick={() => choose(r)}
                                                className={`mx-2 flex cursor-pointer items-center rounded-lg border-l-2 px-3 py-2 ${
                                                    i === active
                                                        ? 'border-primary-500 bg-gray-600'
                                                        : 'border-transparent'
                                                }`}
                                            >
                                                <span
                                                    className={
                                                        'flex h-8 w-8 flex-none items-center justify-center rounded-md bg-gray-800 text-gray-200'
                                                    }
                                                >
                                                    <FontAwesomeIcon icon={r.command.icon} fixedWidth />
                                                </span>
                                                <span className={'ml-3 min-w-0 flex-1'}>
                                                    <span className={'block truncate text-sm text-gray-50'}>
                                                        <Highlighted text={r.command.title} indices={r.indices} />
                                                    </span>
                                                    {r.command.subtitle && (
                                                        <span className={'block truncate text-xs text-gray-300'}>
                                                            {r.command.subtitle}
                                                        </span>
                                                    )}
                                                </span>
                                                {i === active && (
                                                    <span className={'ml-3 text-2xs text-gray-300'}>↵</span>
                                                )}
                                            </div>
                                        </React.Fragment>
                                    );
                                })}
                            </div>

                            <div
                                className={
                                    'flex items-center justify-between border-t border-gray-500 px-4 py-2 text-2xs text-gray-300'
                                }
                            >
                                <span>
                                    <kbd>↑</kbd> <kbd>↓</kbd> navigate &nbsp; <kbd>↵</kbd> select
                                </span>
                                <span>
                                    {inServer && (
                                        <>
                                            <FontAwesomeIcon icon={faTerminal} /> type <kbd>&gt;</kbd> for console
                                            &nbsp;
                                        </>
                                    )}
                                    {MOD} K to toggle
                                </span>
                            </div>
                        </div>
                    </div>,
                    document.body
                )}
        </>
    );
};
