import { useEffect, useMemo, useRef, useState } from 'react';
import { useHistory, useRouteMatch } from 'react-router-dom';
import {
    faClock,
    faCloudUploadAlt,
    faCopy,
    faDatabase,
    faFile,
    faFolder,
    faHistory,
    faNetworkWired,
    faPlay,
    faRedoAlt,
    faStop,
    faTerminal,
    faUsers,
    faCogs,
    faPlayCircle,
    faPuzzlePiece,
} from '@fortawesome/free-solid-svg-icons';
import { IconDefinition } from '@fortawesome/fontawesome-svg-core';
import { join } from 'pathe';
import { ServerContext } from '@/state/server';
import loadDirectory, { FileObject } from '@/api/server/files/loadDirectory';
import routes from '@/routers/routes';
import { encodePathSegments } from '@/helpers';
import { ip } from '@/lib/formatters';
import { Command } from '@/components/palette/types';

interface Props {
    open: boolean;
    query: string;
    onCommands: (commands: Command[]) => void;
}

const SECTION_ICONS: Record<string, IconDefinition> = {
    Console: faTerminal,
    Files: faFolder,
    Store: faStore,
    Databases: faDatabase,
    Schedules: faClock,
    Users: faUsers,
    Backups: faCloudUploadAlt,
    Store: faPuzzlePiece,
    Network: faNetworkWired,
    Startup: faPlayCircle,
    Settings: faCogs,
    Activity: faHistory,
};

/** The folder whose listing is needed for what was typed: "plugins/Ess" -> "/plugins/". */
export const directoryForQuery = (query: string): string => {
    if (!query.includes('/')) return '/';
    const dir = query.slice(0, query.lastIndexOf('/') + 1);
    return dir.startsWith('/') ? dir : `/${dir}`;
};

/**
 * Commands that only make sense inside a server (jump to one of its pages, power actions, files, console commands).
 * It renders nothing; it reports its commands to the palette. It must only be mounted under a /server/:id route,
 * because that is where the server state exists.
 */
export default ({ open, query, onCommands }: Props) => {
    const history = useHistory();
    const match = useRouteMatch<{ id: string }>('/server/:id');
    const base = match?.url.replace(/\/+$/, '') ?? '';

    const server = ServerContext.useStoreState((state) => state.server.data);
    const permissions = ServerContext.useStoreState((state) => state.server.permissions);
    const status = ServerContext.useStoreState((state) => state.status.value);
    const instance = ServerContext.useStoreState((state) => state.socket.instance);

    const [files, setFiles] = useState<{ dir: string; items: FileObject[] }>({ dir: '/', items: [] });
    const cache = useRef(new Map<string, FileObject[]>());

    const can = (needed: string | string[] | null): boolean => {
        if (!needed) return true;
        if (permissions[0] === '*') return true;
        return (Array.isArray(needed) ? needed : [needed]).some((p) =>
            p.endsWith('.*') ? permissions.some((x) => x.startsWith(p.slice(0, -1))) : permissions.includes(p)
        );
    };

    // load the folder that the typed path points at (cached per folder)
    const dir = directoryForQuery(query);
    const wantsFiles = open && !!server && can('file.*') && (query.length > 0 || dir !== '/');
    useEffect(() => {
        if (!wantsFiles || !server) return;
        const cached = cache.current.get(dir);
        if (cached) {
            setFiles({ dir, items: cached });
            return;
        }
        let cancelled = false;
        loadDirectory(server.uuid, dir)
            .then((items) => {
                cache.current.set(dir, items);
                if (!cancelled) setFiles({ dir, items });
            })
            .catch(() => !cancelled && setFiles({ dir, items: [] }));
        return () => {
            cancelled = true;
        };
    }, [wantsFiles, dir, server?.uuid]);

    // forget cached listings when the palette is closed so they never go stale for long
    useEffect(() => {
        if (!open) cache.current.clear();
    }, [open]);

    const commands = useMemo<Command[]>(() => {
        if (!server) return [];
        const group = `This server: ${server.name}`;
        const list: Command[] = [];

        const send = (action: 'start' | 'stop' | 'restart') => () => instance?.send('set state', action);
        const connected = !!instance && !!status;
        if (connected && can('control.start') && status === 'offline') {
            list.push({
                id: 'srv-start',
                group,
                title: 'Start server',
                keywords: 'power boot run',
                icon: faPlay,
                run: send('start'),
            });
        }
        if (connected && can('control.restart') && status !== 'offline') {
            list.push({
                id: 'srv-restart',
                group,
                title: 'Restart server',
                keywords: 'power reboot',
                icon: faRedoAlt,
                run: send('restart'),
            });
        }
        if (connected && can('control.stop') && (status === 'running' || status === 'starting')) {
            list.push({
                id: 'srv-stop',
                group,
                title: 'Stop server',
                keywords: 'power shutdown halt',
                icon: faStop,
                run: send('stop'),
            });
        }

        const allocation = server.allocations.find((a) => a.isDefault);
        if (allocation) {
            const address = `${allocation.alias || ip(allocation.ip)}:${allocation.port}`;
            list.push({
                id: 'srv-copy-address',
                group,
                title: 'Copy server address',
                subtitle: address,
                keywords: 'ip port connect',
                icon: faCopy,
                run: () => void navigator.clipboard?.writeText(address),
            });
        }

        routes.server
            .filter((r) => !!r.name && can(r.permission))
            .forEach((r) =>
                list.push({
                    id: `srv-page-${r.path}`,
                    group,
                    title: r.name as string,
                    subtitle: `Open ${(r.name as string).toLowerCase()}`,
                    keywords:
                        r.name === 'Store'
                            ? 'go open page plugins mods modpacks modrinth spigot install'
                            : 'go open page',
                    icon: SECTION_ICONS[r.name as string] ?? faFile,
                    run: () => history.push(`${base}${r.path === '/' ? '' : r.path}`),
                })
            );

        // console input: "> say hello" sends "say hello" to the server console
        const trimmed = query.replace(/^>\s*/, '');
        if (query.startsWith('>') && trimmed && connected && status === 'running' && can('control.console')) {
            list.unshift({
                id: 'srv-console-command',
                group: 'Console',
                title: `Run: ${trimmed}`,
                subtitle: 'Sends this command to the server console',
                icon: faTerminal,
                run: () => {
                    instance?.send('send command', trimmed);
                    history.push(base);
                },
            });
        }

        if (wantsFiles && !query.startsWith('>')) {
            files.items.slice(0, 200).forEach((file) => {
                const path = join(files.dir, file.name);
                const editable = file.isFile && file.isEditable();
                list.push({
                    id: `srv-file-${path}`,
                    group: 'Files',
                    title: file.name,
                    subtitle: path,
                    scope: 'file',
                    icon: file.isFile ? faFile : faFolder,
                    run: () =>
                        history.push(
                            editable
                                ? `${base}/files/edit#${encodePathSegments(path)}`
                                : `${base}/files#${encodePathSegments(file.isFile ? files.dir : path)}`
                        ),
                });
            });
        }

        return list;
    }, [server, permissions, status, instance, base, query, wantsFiles, files]);

    useEffect(() => {
        onCommands(commands);
    }, [commands]);

    useEffect(() => () => onCommands([]), []);

    return null;
};
