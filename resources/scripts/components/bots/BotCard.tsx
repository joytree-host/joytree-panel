import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCodeBranch, faExternalLinkAlt, faRocket, faStar } from '@fortawesome/free-solid-svg-icons';
import { BotHubInfo, BotRepo } from '@/api/bots';
import { Button } from '@/components/elements/button/index';
import { compactNumber, timeAgo } from '@/lib/storeFormat';
import { deployBlocker, LANGUAGE_COLORS, PLATFORM_COLORS } from '@/lib/botFormat';

interface Props {
    repo: BotRepo;
    info: BotHubInfo | undefined;
    onDeploy: () => void;
}

const Avatar = ({ url, name }: { url: string | null; name: string }) => {
    const [failed, setFailed] = React.useState(false);

    return url && !failed ? (
        <img
            src={`${url}${url.includes('?') ? '&' : '?'}s=96`}
            alt={''}
            loading={'lazy'}
            onError={() => setFailed(true)}
            className={'h-12 w-12 flex-none rounded-lg border border-gray-500 bg-gray-600 object-cover'}
        />
    ) : (
        <div
            className={
                'flex h-12 w-12 flex-none items-center justify-center rounded-lg border border-gray-500 bg-gray-600 text-lg uppercase text-gray-300'
            }
        >
            {name.slice(0, 1)}
        </div>
    );
};

export default ({ repo, info, onDeploy }: Props) => {
    const blocker = deployBlocker(repo, info);

    return (
        <div className={'flex min-w-0 flex-col rounded-lg border border-gray-500 bg-gray-700 p-3 sm:p-4'}>
            <div className={'flex gap-3'}>
                <Avatar url={repo.ownerAvatar} name={repo.owner} />
                <div className={'min-w-0 flex-1'}>
                    <a
                        href={repo.url}
                        target={'_blank'}
                        rel={'noopener noreferrer'}
                        className={'block truncate font-medium text-gray-50 hover:underline'}
                    >
                        <span className={'text-gray-300'}>{repo.owner}/</span>
                        {repo.name}
                    </a>
                    <div className={'mt-1 flex flex-wrap gap-1'}>
                        {repo.platforms.map((p) => (
                            <span
                                key={p}
                                className={'rounded-full px-2 py-0.5 text-2xs font-semibold uppercase tracking-wide'}
                                style={{ color: PLATFORM_COLORS[p], background: `${PLATFORM_COLORS[p]}22` }}
                            >
                                {p}
                            </span>
                        ))}
                    </div>
                </div>
            </div>

            <p className={'mt-3 line-clamp-3 min-h-[3.75rem] text-sm text-gray-200'}>
                {repo.description || 'No description.'}
            </p>

            {repo.topics.length > 0 && (
                <div className={'mt-2 flex flex-wrap gap-1'}>
                    {repo.topics.slice(0, 5).map((t) => (
                        <span key={t} className={'rounded bg-gray-600 px-1.5 py-0.5 text-2xs text-gray-200'}>
                            {t}
                        </span>
                    ))}
                </div>
            )}

            <div className={'mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-300'}>
                <span title={`${repo.stars.toLocaleString()} stars`}>
                    <FontAwesomeIcon icon={faStar} className={'mr-1'} />
                    {compactNumber(repo.stars)}
                </span>
                <span title={`${repo.forks.toLocaleString()} forks`}>
                    <FontAwesomeIcon icon={faCodeBranch} className={'mr-1'} />
                    {compactNumber(repo.forks)}
                </span>
                {repo.language && (
                    <span>
                        <span
                            className={'mr-1 inline-block h-2.5 w-2.5 rounded-full align-middle'}
                            style={{ background: LANGUAGE_COLORS[repo.language] ?? 'rgb(var(--jt-gray-400))' }}
                        />
                        {repo.language}
                    </span>
                )}
                {repo.license && <span>{repo.license}</span>}
                {repo.updatedAt && <span>updated {timeAgo(repo.updatedAt)}</span>}
            </div>

            <div className={'mt-auto flex items-center gap-2 pt-4'}>
                <Button
                    type={'button'}
                    disabled={blocker !== null}
                    title={blocker ?? `Deploy ${repo.name} to a new server`}
                    onClick={onDeploy}
                >
                    <FontAwesomeIcon icon={faRocket} className={'mr-2'} />
                    Deploy
                </Button>
                <a href={repo.url} target={'_blank'} rel={'noopener noreferrer'}>
                    <Button.Text type={'button'} tabIndex={-1}>
                        <FontAwesomeIcon icon={faExternalLinkAlt} className={'mr-2'} />
                        GitHub
                    </Button.Text>
                </a>
            </div>
            {blocker && info && (
                <p className={'mt-2 text-2xs text-gray-300'} role={'note'}>
                    {blocker}
                </p>
            )}
        </div>
    );
};
