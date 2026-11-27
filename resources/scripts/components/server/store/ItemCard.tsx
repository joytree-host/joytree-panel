import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faCheckCircle,
    faDownload,
    faExternalLinkAlt,
    faHeart,
    faPuzzlePiece,
    faSyncAlt,
} from '@fortawesome/free-solid-svg-icons';
import { StoreInstall, StoreItem } from '@/api/server/store';
import { compactNumber, timeAgo } from '@/lib/storeFormat';
import { Button } from '@/components/elements/button/index';
import Can from '@/components/elements/Can';

interface Props {
    item: StoreItem;
    installed?: StoreInstall;
    busy: boolean;
    onInstall: () => void;
    onDetails: () => void;
}

export const ItemIcon = ({ url, size = 'h-14 w-14' }: { url: string | null; size?: string }) => {
    const [failed, setFailed] = React.useState(false);

    return url && !failed ? (
        <img
            src={url}
            alt={''}
            loading={'lazy'}
            onError={() => setFailed(true)}
            className={`${size} flex-none rounded-lg border border-gray-500 bg-gray-600 object-cover`}
        />
    ) : (
        <div
            className={`${size} flex flex-none items-center justify-center rounded-lg border border-gray-500 bg-gray-600 text-gray-300`}
        >
            <FontAwesomeIcon icon={faPuzzlePiece} />
        </div>
    );
};

export default ({ item, installed, busy, onInstall, onDetails }: Props) => {
    const isPack = item.type === 'modpack';
    const label = busy ? 'Working…' : installed ? 'Update' : isPack ? 'Choose version' : 'Install';

    return (
        <div className={'flex gap-3 rounded-lg border border-gray-500 bg-gray-700 p-3 sm:p-4'}>
            <button
                type={'button'}
                onClick={onDetails}
                className={'flex-none self-start'}
                aria-label={`Details of ${item.title}`}
            >
                <ItemIcon url={item.iconUrl} />
            </button>

            <div className={'min-w-0 flex-1'}>
                <div className={'flex flex-wrap items-baseline gap-x-2'}>
                    <button
                        type={'button'}
                        onClick={onDetails}
                        className={'truncate text-left text-base font-semibold text-gray-50 hover:underline'}
                    >
                        {item.title}
                    </button>
                    {item.author && <span className={'truncate text-xs text-gray-300'}>by {item.author}</span>}
                    {installed && (
                        <span className={'inline-flex items-center gap-1 text-xs text-green-500'}>
                            <FontAwesomeIcon icon={faCheckCircle} /> Installed
                        </span>
                    )}
                </div>

                <p className={'mt-0.5 line-clamp-2 text-sm text-gray-200'}>{item.description}</p>

                <div className={'mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-300'}>
                    <span title={'Downloads'}>
                        <FontAwesomeIcon icon={faDownload} className={'mr-1'} />
                        {compactNumber(item.downloads)}
                    </span>
                    {item.likes > 0 && (
                        <span title={'Followers / likes'}>
                            <FontAwesomeIcon icon={faHeart} className={'mr-1'} />
                            {compactNumber(item.likes)}
                        </span>
                    )}
                    {item.updatedAt && (
                        <span title={'Last updated'}>
                            <FontAwesomeIcon icon={faSyncAlt} className={'mr-1'} />
                            {timeAgo(item.updatedAt)}
                        </span>
                    )}
                    {item.gameVersions.length > 0 && <span>{item.gameVersions.join(' · ')}</span>}
                </div>

                <div className={'mt-3 flex flex-wrap items-center gap-2'}>
                    {item.installable ? (
                        <Can action={'file.create'}>
                            <Button
                                type={'button'}
                                size={Button.Sizes.Small}
                                disabled={busy}
                                onClick={isPack ? onDetails : onInstall}
                            >
                                {label}
                            </Button>
                            {!isPack && (
                                <Button.Text
                                    type={'button'}
                                    size={Button.Sizes.Small}
                                    disabled={busy}
                                    onClick={onDetails}
                                >
                                    Versions
                                </Button.Text>
                            )}
                        </Can>
                    ) : (
                        <span className={'text-xs text-gray-300'}>{item.reason}</span>
                    )}
                    <a
                        href={item.url}
                        target={'_blank'}
                        rel={'noopener noreferrer'}
                        className={'ml-auto text-xs text-gray-300 hover:text-gray-50'}
                    >
                        {item.source === 'spigot' ? 'SpigotMC' : 'Modrinth'}{' '}
                        <FontAwesomeIcon icon={faExternalLinkAlt} />
                    </a>
                </div>
            </div>
        </div>
    );
};
