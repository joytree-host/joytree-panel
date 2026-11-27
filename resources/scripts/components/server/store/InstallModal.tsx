import React, { useEffect, useState } from 'react';
import useSWR from 'swr';
import { ServerContext } from '@/state/server';
import Modal from '@/components/elements/Modal';
import Spinner from '@/components/elements/Spinner';
import Select from '@/components/elements/Select';
import { Button } from '@/components/elements/button/index';
import { httpErrorToHuman } from '@/api/http';
import { getStoreVersions, installItem, InstallResult, StoreItem, StoreVersion } from '@/api/server/store';
import { compactNumber, formatBytes, timeAgo } from '@/lib/storeFormat';
import { ItemIcon } from '@/components/server/store/ItemCard';

interface Props {
    item: StoreItem;
    gameVersion: string;
    onClose: () => void;
    onInstalled: (result: InstallResult) => void;
}

const label = (v: StoreVersion) =>
    [v.versionNumber || v.name, v.channel !== 'release' ? v.channel : null, v.gameVersions.slice(0, 3).join(', ')]
        .filter(Boolean)
        .join(' · ');

export default ({ item, gameVersion, onClose, onInstalled }: Props) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { data, error } = useSWR(['store:versions', uuid, item.source, item.type, item.id, gameVersion], () =>
        getStoreVersions(uuid, item, gameVersion)
    );
    const [versionId, setVersionId] = useState<string>('');
    const [installing, setInstalling] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    useEffect(() => {
        if (!data || versionId) return;
        const first =
            data.versions.find((v) => v.installable && v.channel === 'release') ??
            data.versions.find((v) => v.installable);
        if (first) setVersionId(first.id);
    }, [data]);

    const selected = data?.versions.find((v) => v.id === versionId);
    const isPack = item.type === 'modpack';
    const blocked = isPack && !!data?.modpack && !data.modpack.ok;

    const install = () => {
        if (!selected) return;
        setInstalling(true);
        setProblem(null);
        installItem(uuid, item, selected.id)
            .then((result) => {
                onInstalled(result);
                onClose();
            })
            .catch((e) => {
                setProblem(httpErrorToHuman(e));
                setInstalling(false);
            });
    };

    return (
        <Modal visible onDismissed={onClose} showSpinnerOverlay={installing}>
            <div className={'flex items-start gap-3'}>
                <ItemIcon url={item.iconUrl} />
                <div className={'min-w-0'}>
                    <h2 className={'truncate text-xl font-semibold text-gray-50'}>{item.title}</h2>
                    <p className={'text-xs text-gray-300'}>
                        {item.author ? `by ${item.author} · ` : ''}
                        {compactNumber(item.downloads)} downloads
                    </p>
                </div>
            </div>
            <p className={'mt-3 text-sm text-gray-200'}>{item.description}</p>

            {!data && !error && <Spinner size={'small'} centered />}
            {error && <p className={'mt-4 text-sm text-red-400'}>{httpErrorToHuman(error)}</p>}

            {data && data.versions.length === 0 && (
                <p className={'mt-4 text-sm text-yellow-500'}>
                    No version of this fits your server{gameVersion ? ` (Minecraft ${gameVersion})` : ''}. Try another
                    game version in the filter, or pick a different
                    {` ${item.type}`}.
                </p>
            )}

            {data && data.versions.length > 0 && (
                <div className={'mt-4'}>
                    <label className={'mb-1 block text-xs uppercase text-gray-300'} htmlFor={'store-version'}>
                        Version
                    </label>
                    <Select id={'store-version'} value={versionId} onChange={(e) => setVersionId(e.target.value)}>
                        {data.versions.map((v) => (
                            <option key={v.id} value={v.id} disabled={!v.installable}>
                                {label(v)}
                            </option>
                        ))}
                    </Select>
                    {selected && (
                        <p className={'mt-2 text-xs text-gray-300'}>
                            {[
                                selected.publishedAt ? `Released ${timeAgo(selected.publishedAt)}` : null,
                                selected.size ? formatBytes(selected.size) : null,
                                selected.filename,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    )}
                    {selected && selected.dependencies > 0 && !isPack && (
                        <p className={'mt-1 text-xs text-gray-300'}>
                            Needs {selected.dependencies} other {selected.dependencies === 1 ? 'item' : 'items'} — they
                            are installed automatically.
                        </p>
                    )}
                </div>
            )}

            {isPack && data?.modpack && (
                <div className={'mt-4 space-y-2 text-sm'}>
                    <p className={'text-gray-200'}>
                        Needs {data.modpack.requirements.loader ? data.modpack.requirements.loader : 'a mod loader'}
                        {data.modpack.requirements.minecraft
                            ? ` on Minecraft ${data.modpack.requirements.minecraft}`
                            : ''}
                        .
                    </p>
                    {data.modpack.errors.map((m) => (
                        <p key={m} className={'rounded border border-red-500 p-2 text-red-400'}>
                            {m}
                        </p>
                    ))}
                    {data.modpack.warnings.map((m) => (
                        <p key={m} className={'rounded border border-yellow-500 p-2 text-yellow-500'}>
                            {m}
                        </p>
                    ))}
                    <p className={'text-xs text-gray-300'}>
                        Installing downloads every mod in the pack in the background and adds its config files. Create a
                        backup first if this server already has a world you care about.
                    </p>
                </div>
            )}

            {problem && <p className={'mt-4 text-sm text-red-400'}>{problem}</p>}

            <div className={'mt-6 flex flex-wrap items-center justify-end gap-2'}>
                <Button.Text type={'button'} onClick={onClose}>
                    Cancel
                </Button.Text>
                <Button
                    type={'button'}
                    disabled={!selected || !selected.installable || blocked || installing}
                    onClick={install}
                >
                    {installing ? 'Starting…' : isPack ? 'Install modpack' : 'Install'}
                </Button>
            </div>
        </Modal>
    );
};
