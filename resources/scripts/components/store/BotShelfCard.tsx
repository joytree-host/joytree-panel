import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faStar } from '@fortawesome/free-solid-svg-icons';
import type { BotRepo } from '@/api/bots';
import { compactNumber } from '@/lib/storeFormat';
import { PLATFORM_COLORS } from '@/lib/botFormat';

interface Props {
    repo: BotRepo;
    onOpen: () => void;
}

const Avatar = ({ repo }: { repo: BotRepo }) => {
    const [failed, setFailed] = React.useState(false);
    const color = PLATFORM_COLORS[repo.platforms[0]] ?? '#6e7681';

    return repo.ownerAvatar && !failed ? (
        <img
            src={`${repo.ownerAvatar}${repo.ownerAvatar.includes('?') ? '&' : '?'}s=160`}
            alt={''}
            loading={'lazy'}
            onError={() => setFailed(true)}
            className={'h-32 w-32 flex-none bg-gray-600 object-cover shadow-md sm:h-36 sm:w-36'}
            style={{ borderRadius: '22%' }}
        />
    ) : (
        <div
            className={
                'flex h-32 w-32 flex-none items-center justify-center text-4xl font-semibold uppercase text-white shadow-md sm:h-36 sm:w-36'
            }
            style={{ borderRadius: '22%', background: `linear-gradient(145deg, ${color}, ${color}88)` }}
        >
            {repo.name.slice(0, 1)}
        </div>
    );
};

/** A bot in a shelf. Same size and shape as a game tile so the two kinds sit side by side without looking different. */
export default ({ repo, onOpen }: Props) => (
    <button
        type={'button'}
        onClick={onOpen}
        className={'w-32 flex-none snap-start text-left sm:w-36'}
        aria-label={`${repo.name} by ${repo.owner}`}
    >
        <Avatar repo={repo} />
        <p className={'mt-2 truncate text-sm font-medium text-gray-50'}>{repo.name}</p>
        <p className={'truncate text-xs text-gray-300'}>{repo.owner}</p>
        <div className={'mt-1 flex items-center gap-2 text-2xs text-gray-200'}>
            <span className={'rounded-full bg-gray-600 px-2 py-0.5'}>
                {repo.stars > 0 ? (
                    <>
                        {compactNumber(repo.stars)} <FontAwesomeIcon icon={faStar} className={'text-yellow-400'} />
                    </>
                ) : (
                    'New'
                )}
            </span>
            {repo.platforms[0] && (
                <span className={'font-semibold uppercase'} style={{ color: PLATFORM_COLORS[repo.platforms[0]] }}>
                    {repo.platforms[0]}
                </span>
            )}
        </div>
    </button>
);
