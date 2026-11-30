import React, { useState } from 'react';
import { useHistory, useParams } from 'react-router-dom';
import useSWR from 'swr';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowLeft, faCheckCircle, faExternalLinkAlt, faInfoCircle } from '@fortawesome/free-solid-svg-icons';
import { useStoreState } from 'easy-peasy';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import { httpErrorToHuman } from '@/api/http';
import { getListing } from '@/api/listings';
import { getBotHub, getBotRepo } from '@/api/bots';
import { deployBlocker } from '@/lib/botFormat';
import { categoryLabel, statusLabel } from '@/lib/listingFormat';
import ListingIcon from '@/components/store/ListingIcon';
import MediaGallery from '@/components/store/MediaGallery';
import CommunityLinks from '@/components/store/CommunityLinks';
import DeployModal from '@/components/bots/DeployModal';

const Stat = ({ top, bottom }: { top: React.ReactNode; bottom: string }) => (
    <div className={'min-w-0 flex-1 border-l border-gray-500 px-3 first:border-l-0 first:pl-0'}>
        <p className={'truncate text-sm font-medium text-gray-50 sm:text-base'}>{top}</p>
        <p className={'truncate text-xs text-gray-300'}>{bottom}</p>
    </div>
);

export default () => {
    const history = useHistory();
    const { id } = useParams<{ id: string }>();
    const me = useStoreState((s) => s.user.data!);
    const [deploying, setDeploying] = useState(false);

    const { data: listing, error } = useSWR(['store:listing', id], () => getListing(id), { revalidateOnFocus: false });
    const isBot = listing?.type === 'bot' && !!listing.repo;
    const { data: info } = useSWR(isBot ? 'bots:info' : null, getBotHub, {
        revalidateOnFocus: false,
        shouldRetryOnError: false,
    });
    const { data: repo, error: repoError } = useSWR(
        isBot && info ? ['store:repo', listing!.repo] : null,
        () => getBotRepo(listing!.repo!),
        { revalidateOnFocus: false, shouldRetryOnError: false }
    );

    const back = () => (history.length > 1 ? history.goBack() : history.push('/store'));

    if (error) {
        return (
            <PageContentBlock title={'Store'}>
                <button type={'button'} onClick={back} className={'text-primary-400 hover:underline'}>
                    <FontAwesomeIcon icon={faArrowLeft} className={'mr-2'} />
                    Back
                </button>
                <p role={'alert'} className={'mt-6 text-center text-gray-300'}>
                    {httpErrorToHuman(error)}
                </p>
            </PageContentBlock>
        );
    }
    if (!listing) {
        return (
            <PageContentBlock title={'Store'}>
                <Spinner size={'large'} centered />
            </PageContentBlock>
        );
    }

    const mine = listing.author === me.username;
    const blocker = repo
        ? deployBlocker(repo, info)
        : repoError
        ? 'This repository could not be loaded from GitHub.'
        : 'Loading…';
    const external = listing.websiteUrl ?? (listing.repo ? `https://github.com/${listing.repo}` : null);

    const stats = (
        <div className={'flex min-w-0 flex-1'}>
            <Stat top={listing.type === 'bot' ? 'Bot' : 'Game'} bottom={'type'} />
            <Stat top={categoryLabel(listing.type, listing.category)} bottom={'category'} />
            <Stat
                top={repo ? repo.language ?? '—' : listing.screenshots.length || '—'}
                bottom={repo ? 'language' : 'pictures'}
            />
        </div>
    );

    const action = isBot ? (
        <>
            <button
                type={'button'}
                onClick={() => setDeploying(true)}
                disabled={blocker !== null}
                className={
                    'mt-6 w-full rounded-full bg-primary-500 py-3.5 text-base font-medium text-primary-50 shadow transition-colors hover:bg-primary-400 disabled:cursor-not-allowed disabled:opacity-50 lg:mt-0'
                }
            >
                Deploy this bot
            </button>
            {blocker && <p className={'mt-2 text-sm text-gray-300'}>{blocker}</p>}
            <a
                href={`https://github.com/${listing.repo}`}
                target={'_blank'}
                rel={'noopener noreferrer'}
                className={'mt-3 block text-center text-sm text-primary-400 hover:underline'}
            >
                View the code on GitHub <FontAwesomeIcon icon={faExternalLinkAlt} className={'ml-1 text-2xs'} />
            </a>
        </>
    ) : (
        external && (
            <>
                <a
                    href={external}
                    target={'_blank'}
                    rel={'noopener noreferrer nofollow'}
                    className={
                        'mt-6 block w-full rounded-full bg-primary-500 py-3.5 text-center text-base font-medium text-primary-50 shadow transition-colors hover:bg-primary-400 lg:mt-0'
                    }
                >
                    {listing.type === 'game' ? 'Visit' : 'Open'}{' '}
                    <FontAwesomeIcon icon={faExternalLinkAlt} className={'ml-1 text-xs'} />
                </a>
                <p className={'mt-2 text-center text-xs text-gray-300'}>
                    Opens {new URL(external).host}, a site Joytree does not control.
                </p>
            </>
        )
    );

    const detail = (name: string, value: React.ReactNode) =>
        value ? (
            <div className={'flex justify-between gap-4 py-2 text-sm'}>
                <dt className={'text-gray-300'}>{name}</dt>
                <dd className={'min-w-0 truncate text-right text-gray-50'}>{value}</dd>
            </div>
        ) : null;

    return (
        <PageContentBlock title={listing.name}>
            <div className={'mx-auto w-full max-w-6xl'}>
                <button
                    type={'button'}
                    onClick={back}
                    aria-label={'Back'}
                    className={
                        '-ml-2 flex h-10 w-10 items-center justify-center rounded-full text-gray-100 hover:bg-gray-600'
                    }
                >
                    <FontAwesomeIcon icon={faArrowLeft} />
                </button>

                {listing.status !== 'approved' && (
                    <div
                        role={'status'}
                        className={'mt-3 rounded-xl border border-yellow-500 bg-gray-700 p-3 text-sm text-gray-100'}
                    >
                        <FontAwesomeIcon icon={faInfoCircle} className={'mr-2 text-yellow-400'} />
                        {statusLabel(listing.status)}. Only you and the admins can see this page.
                        {listing.rejectReason && (
                            <span className={'mt-1 block text-gray-200'}>Reason: {listing.rejectReason}</span>
                        )}
                    </div>
                )}

                {/* header: icon, title and stats, action. On a phone the title comes first and the action last. */}
                <div
                    className={'mt-3 lg:mt-6 lg:grid lg:grid-cols-[auto_minmax(0,1fr)_18rem] lg:items-center lg:gap-8'}
                >
                    <div className={'hidden lg:block'}>
                        <ListingIcon listing={listing} size={10} />
                    </div>
                    <div className={'min-w-0'}>
                        <p className={'text-sm font-medium text-primary-400'}>
                            by {listing.author ?? 'a community member'}
                        </p>
                        <h1 className={'font-header text-4xl font-medium leading-tight text-gray-50 sm:text-5xl'}>
                            {listing.name}
                        </h1>
                        <p className={'mt-1 text-gray-200 lg:text-lg'}>{listing.tagline}</p>
                        <div className={'mt-5 flex items-center gap-4 lg:mt-6 lg:max-w-xl'}>
                            <div className={'lg:hidden'}>
                                <ListingIcon listing={listing} size={5.5} />
                            </div>
                            {stats}
                        </div>
                    </div>
                    <div>{action}</div>
                </div>

                <MediaGallery video={listing.video} screenshots={listing.screenshots} />

                <div className={'lg:mt-4 lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:gap-12'}>
                    <div className={'min-w-0'}>
                        <h2 className={'mb-2 mt-8 font-header text-xl font-medium text-gray-50'}>
                            About this {listing.type}
                        </h2>
                        <p className={'whitespace-pre-line break-words text-gray-200'}>{listing.description}</p>

                        {listing.features.length > 0 && (
                            <section aria-label={'Key features'}>
                                <h2 className={'mb-3 mt-8 font-header text-xl font-medium text-gray-50'}>
                                    Key features
                                </h2>
                                <ul className={'grid gap-2 xl:grid-cols-2 xl:gap-x-8'}>
                                    {listing.features.map((f) => (
                                        <li key={f} className={'flex items-start gap-3 text-gray-200'}>
                                            <FontAwesomeIcon
                                                icon={faCheckCircle}
                                                className={'mt-1 flex-none text-primary-400'}
                                            />
                                            <span className={'break-words'}>{f}</span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}

                        {listing.howTo && (
                            <section aria-label={listing.type === 'bot' ? 'How to use it' : 'How to join'}>
                                <h2 className={'mb-2 mt-8 font-header text-xl font-medium text-gray-50'}>
                                    {listing.type === 'bot' ? 'How to use it' : 'How to join'}
                                </h2>
                                <p className={'whitespace-pre-line break-words text-gray-200'}>{listing.howTo}</p>
                            </section>
                        )}
                    </div>

                    <aside className={'min-w-0'}>
                        <CommunityLinks links={listing.links} />

                        <section aria-label={'Details'}>
                            <h2 className={'mb-2 mt-8 font-header text-xl font-medium text-gray-50'}>Details</h2>
                            <dl
                                className={
                                    'divide-y divide-gray-500 rounded-xl border border-gray-500 bg-gray-700 px-4'
                                }
                            >
                                {detail('Made by', listing.author ?? 'a community member')}
                                {detail('Type', listing.type === 'bot' ? 'Bot' : 'Game')}
                                {detail('Category', categoryLabel(listing.type, listing.category))}
                                {repo && detail('Language', repo.language)}
                                {repo && detail('License', repo.license)}
                                {repo && repo.stars > 0 && detail('GitHub stars', repo.stars.toLocaleString())}
                            </dl>
                        </section>

                        {mine && (
                            <button
                                type={'button'}
                                onClick={() => history.push(`/store/publish/${listing.id}`)}
                                className={
                                    'mt-6 rounded-full border border-gray-400 px-6 py-2 text-sm text-gray-100 hover:bg-gray-600'
                                }
                            >
                                Edit your listing
                            </button>
                        )}

                        <p className={'mt-8 text-2xs text-gray-400'}>
                            Published by a community member and not reviewed for safety beyond a quick look. Only run
                            what you trust.
                        </p>
                    </aside>
                </div>
            </div>
            {deploying && repo && info && <DeployModal repo={repo} info={info} onClose={() => setDeploying(false)} />}
        </PageContentBlock>
    );
};
