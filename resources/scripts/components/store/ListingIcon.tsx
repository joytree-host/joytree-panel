import React, { useState } from 'react';
import type { Listing } from '@/api/listings';
import { listingTint } from '@/lib/listingFormat';

interface Props {
    listing: Pick<Listing, 'type' | 'category' | 'name' | 'icon'>;
    /** edge length in rem */
    size?: number;
    className?: string;
}

/** The picture the author uploaded, or a coloured tile with their initial until they do (or when it cannot load). */
export default ({ listing, size = 4, className = '' }: Props) => {
    const [failed, setFailed] = useState(false);
    const { from, to } = listingTint(listing);
    const box = { width: `${size}rem`, height: `${size}rem`, borderRadius: '22%' };

    return listing.icon && !failed ? (
        <img
            src={listing.icon}
            alt={''}
            loading={'lazy'}
            onError={() => setFailed(true)}
            className={`flex-none bg-gray-600 object-cover shadow-md ${className}`}
            style={box}
        />
    ) : (
        <div
            aria-hidden
            className={`flex flex-none items-center justify-center font-semibold uppercase text-white shadow-md ${className}`}
            style={{ ...box, fontSize: `${size * 0.45}rem`, background: `linear-gradient(145deg, ${from}, ${to})` }}
        >
            {listing.name.slice(0, 1)}
        </div>
    );
};
