import React, { useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCheckCircle, faExclamationTriangle, faSpinner, faTrashAlt } from '@fortawesome/free-solid-svg-icons';
import { StoreInstall } from '@/api/server/store';
import { timeAgo } from '@/lib/storeFormat';
import { Button } from '@/components/elements/button/index';
import Can from '@/components/elements/Can';
import ConfirmationModal from '@/components/elements/ConfirmationModal';
import { ItemIcon } from '@/components/server/store/ItemCard';

export const isDownloading = (i: StoreInstall, now: number = Date.now()): boolean =>
    i.status === 'pending' ||
    i.status === 'running' ||
    (i.type !== 'modpack' &&
        i.present === false &&
        !!i.installedAt &&
        now - new Date(i.installedAt).getTime() < 180_000);

export const needsPolling = (installs?: StoreInstall[]): boolean =>
    !!installs && installs.some((i) => isDownloading(i));

const Status = ({ install }: { install: StoreInstall }) => {
    if (install.status === 'failed') {
        return (
            <span className={'text-red-400'}>
                <FontAwesomeIcon icon={faExclamationTriangle} /> Failed
            </span>
        );
    }
    if (isDownloading(install)) {
        return (
            <span className={'text-yellow-500'}>
                <FontAwesomeIcon icon={faSpinner} spin />{' '}
                {install.type === 'modpack' ? `Installing… ${install.progress}%` : 'Downloading…'}
            </span>
        );
    }
    if (install.type !== 'modpack' && install.present === false) {
        return (
            <span className={'text-red-400'}>
                <FontAwesomeIcon icon={faExclamationTriangle} /> File is missing from the server
            </span>
        );
    }
    return (
        <span className={'text-green-500'}>
            <FontAwesomeIcon icon={faCheckCircle} /> Installed
        </span>
    );
};

export default ({
    installs,
    onRemove,
}: {
    installs: StoreInstall[];
    onRemove: (install: StoreInstall) => Promise<void>;
}) => {
    const [removing, setRemoving] = useState<StoreInstall | null>(null);

    if (installs.length === 0) {
        return (
            <p className={'py-10 text-center text-sm text-gray-300'}>
                Nothing has been installed from the store yet. Items you install appear here so you can update or remove
                them.
            </p>
        );
    }

    return (
        <>
            {removing && (
                <ConfirmationModal
                    visible
                    title={`Remove ${removing.title}?`}
                    buttonText={'Remove'}
                    onModalDismissed={() => setRemoving(null)}
                    onConfirmed={() => {
                        const target = removing;
                        setRemoving(null);
                        onRemove(target);
                    }}
                >
                    {removing.type === 'modpack'
                        ? `This deletes the ${removing.fileCount} mod files the pack added. Its config files and your world are kept.`
                        : `This deletes ${
                              removing.filename ?? 'the file'
                          } from your server. Restart the server afterwards.`}
                </ConfirmationModal>
            )}

            <div className={'space-y-2'}>
                {installs.map((i) => (
                    <div key={i.id} className={'rounded-lg border border-gray-500 bg-gray-700 p-3 sm:p-4'}>
                        <div className={'flex items-center gap-3'}>
                            <ItemIcon url={i.iconUrl} size={'h-11 w-11'} />
                            <div className={'min-w-0 flex-1'}>
                                <p className={'truncate font-semibold text-gray-50'}>
                                    {i.projectUrl ? (
                                        <a
                                            href={i.projectUrl}
                                            target={'_blank'}
                                            rel={'noopener noreferrer'}
                                            className={'hover:underline'}
                                        >
                                            {i.title}
                                        </a>
                                    ) : (
                                        i.title
                                    )}
                                    {i.versionName && (
                                        <span className={'ml-2 text-xs font-normal text-gray-300'}>
                                            {i.versionName}
                                        </span>
                                    )}
                                </p>
                                <p className={'text-xs text-gray-300'}>
                                    <span className={'capitalize'}>{i.type}</span>
                                    {i.type === 'modpack'
                                        ? ` · ${i.fileCount} files`
                                        : i.filename
                                        ? ` · ${i.filename}`
                                        : ''}
                                    {i.installedAt ? ` · ${timeAgo(i.installedAt)}` : ''}
                                </p>
                                <p className={'mt-1 text-xs'}>
                                    <Status install={i} />
                                </p>
                            </div>
                            <Can action={'file.delete'}>
                                <Button.Danger
                                    type={'button'}
                                    variant={Button.Variants.Secondary}
                                    size={Button.Sizes.Small}
                                    disabled={i.status === 'pending' || i.status === 'running'}
                                    onClick={() => setRemoving(i)}
                                    aria-label={`Remove ${i.title}`}
                                >
                                    <FontAwesomeIcon icon={faTrashAlt} />
                                </Button.Danger>
                            </Can>
                        </div>
                        {i.type === 'modpack' && (i.status === 'running' || i.status === 'pending') && (
                            <div className={'mt-3 h-1.5 overflow-hidden rounded bg-gray-500'}>
                                <div
                                    className={'h-full bg-blue-500 transition-all duration-500'}
                                    style={{ width: `${Math.max(3, i.progress)}%` }}
                                />
                            </div>
                        )}
                        {i.message && i.status !== 'pending' && (
                            <p className={`mt-2 text-xs ${i.status === 'failed' ? 'text-red-400' : 'text-gray-300'}`}>
                                {i.message}
                            </p>
                        )}
                    </div>
                ))}
            </div>
        </>
    );
};
