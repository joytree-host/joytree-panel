import React, { useState } from 'react';
import { useHistory } from 'react-router-dom';
import useSWR, { mutate } from 'swr';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowLeft, faPlus } from '@fortawesome/free-solid-svg-icons';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import { httpErrorToHuman } from '@/api/http';
import { deleteListing, getMyListings } from '@/api/listings';
import { categoryLabel, statusLabel } from '@/lib/listingFormat';
import ListingIcon from '@/components/store/ListingIcon';

const BADGE = {
    approved: 'bg-green-600 text-white',
    pending: 'bg-yellow-500 text-black',
    rejected: 'bg-red-600 text-white',
};

export default () => {
    const history = useHistory();
    const { data, error } = useSWR('store:mine', getMyListings, { revalidateOnFocus: false });
    const [confirming, setConfirming] = useState<number | null>(null);
    const [problem, setProblem] = useState<string | null>(null);

    const remove = (id: number) =>
        deleteListing(id)
            .then(() => {
                setConfirming(null);
                mutate('store:mine');
                mutate('store:community');
            })
            .catch((e) => setProblem(httpErrorToHuman(e)));

    return (
        <PageContentBlock title={'My listings'}>
            <div className={'mx-auto max-w-2xl'}>
                <button
                    type={'button'}
                    onClick={() => history.push('/store')}
                    aria-label={'Back to the store'}
                    className={
                        '-ml-2 flex h-10 w-10 items-center justify-center rounded-full text-gray-100 hover:bg-gray-600'
                    }
                >
                    <FontAwesomeIcon icon={faArrowLeft} />
                </button>
                <div className={'mt-2 flex items-center justify-between gap-3'}>
                    <h1 className={'font-header text-3xl font-medium text-gray-50'}>My listings</h1>
                    <button
                        type={'button'}
                        onClick={() => history.push('/store/publish')}
                        className={
                            'flex items-center gap-2 rounded-full bg-primary-500 px-5 py-2 text-sm font-medium text-primary-50 hover:bg-primary-400'
                        }
                    >
                        <FontAwesomeIcon icon={faPlus} /> Publish
                    </button>
                </div>

                {error && (
                    <p role={'alert'} className={'mt-6 text-red-400'}>
                        {httpErrorToHuman(error)}
                    </p>
                )}
                {problem && (
                    <p role={'alert'} className={'mt-4 text-sm text-red-400'}>
                        {problem}
                    </p>
                )}
                {!data && !error && <Spinner size={'large'} centered />}
                {data && data.listings.length === 0 && (
                    <p className={'mt-10 text-center text-gray-300'}>
                        You have not published anything yet. Share a bot or a game and it shows up in the store.
                    </p>
                )}

                <ul className={'mt-5 space-y-3'}>
                    {data?.listings.map((l) => (
                        <li key={l.id} className={'rounded-2xl bg-gray-700 p-4'}>
                            <div className={'flex items-center gap-4'}>
                                <ListingIcon listing={l} size={4} />
                                <div className={'min-w-0 flex-1'}>
                                    <p className={'truncate font-medium text-gray-50'}>{l.name}</p>
                                    <p className={'truncate text-sm text-gray-300'}>
                                        {l.type === 'bot' ? 'Bot' : 'Game'} · {categoryLabel(l.type, l.category)}
                                    </p>
                                    <span
                                        className={`mt-1 inline-block rounded-full px-2 py-0.5 text-2xs font-semibold ${
                                            BADGE[l.status]
                                        }`}
                                    >
                                        {statusLabel(l.status)}
                                    </span>
                                </div>
                            </div>
                            {l.status === 'rejected' && l.rejectReason && (
                                <p className={'mt-3 text-sm text-red-400'}>
                                    Reason: {l.rejectReason}. Change it and save to send it again.
                                </p>
                            )}
                            <div className={'mt-3 flex flex-wrap gap-2'}>
                                <button
                                    type={'button'}
                                    onClick={() => history.push(`/store/community/${l.id}`)}
                                    className={
                                        'rounded-full border border-gray-400 px-4 py-1.5 text-sm text-gray-100 hover:bg-gray-600'
                                    }
                                >
                                    View
                                </button>
                                <button
                                    type={'button'}
                                    onClick={() => history.push(`/store/publish/${l.id}`)}
                                    className={
                                        'rounded-full border border-gray-400 px-4 py-1.5 text-sm text-gray-100 hover:bg-gray-600'
                                    }
                                >
                                    Edit
                                </button>
                                {confirming === l.id ? (
                                    <>
                                        <button
                                            type={'button'}
                                            onClick={() => remove(l.id)}
                                            className={'rounded-full bg-red-600 px-4 py-1.5 text-sm text-white'}
                                        >
                                            Yes, delete it
                                        </button>
                                        <button
                                            type={'button'}
                                            onClick={() => setConfirming(null)}
                                            className={'rounded-full px-4 py-1.5 text-sm text-gray-200'}
                                        >
                                            Keep
                                        </button>
                                    </>
                                ) : (
                                    <button
                                        type={'button'}
                                        onClick={() => setConfirming(l.id)}
                                        className={'rounded-full px-4 py-1.5 text-sm text-red-400 hover:bg-gray-600'}
                                    >
                                        Delete
                                    </button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </PageContentBlock>
    );
};
