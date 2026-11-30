import React from 'react';
import type { Listing } from '@/api/listings';
import ListingIcon from '@/components/store/ListingIcon';
import { categoryLabel } from '@/lib/listingFormat';

interface Props {
    listing: Listing;
    onOpen: () => void;
}

/** Shelf tile of a community listing: the author's own icon, name, and who made it. */
export const ListingShelfCard = ({ listing, onOpen }: Props) => (
    <button
        type={'button'}
        onClick={onOpen}
        className={'w-32 flex-none snap-start text-left sm:w-36'}
        aria-label={`${listing.name} by ${listing.author ?? 'a community member'}`}
    >
        <ListingIcon listing={listing} size={8} className={'!h-32 !w-32 sm:!h-36 sm:!w-36'} />
        <p className={'mt-2 truncate text-sm font-medium text-gray-50'}>{listing.name}</p>
        <p className={'truncate text-xs text-gray-300'}>{categoryLabel(listing.type, listing.category)}</p>
        <span className={'mt-1 inline-block rounded-full bg-gray-600 px-2 py-0.5 text-2xs text-gray-100'}>
            {listing.type === 'bot' ? 'Bot' : 'Game'} · by {listing.author ?? 'community'}
        </span>
    </button>
);

export const ListingListRow = ({ listing, onOpen }: Props) => (
    <button
        type={'button'}
        onClick={onOpen}
        className={
            'flex w-full items-center gap-4 rounded-xl p-2 text-left transition-colors hover:bg-gray-700 focus:bg-gray-700'
        }
    >
        <ListingIcon listing={listing} size={4.25} />
        <div className={'min-w-0 flex-1'}>
            <p className={'truncate font-medium text-gray-50'}>{listing.name}</p>
            <p className={'truncate text-sm text-gray-300'}>{listing.tagline}</p>
            <p className={'mt-0.5 truncate text-xs text-gray-300'}>
                {categoryLabel(listing.type, listing.category)} · by {listing.author ?? 'community'}
            </p>
        </div>
    </button>
);
