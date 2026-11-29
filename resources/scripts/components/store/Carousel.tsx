import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowRight } from '@fortawesome/free-solid-svg-icons';

interface Props {
    title: string;
    subtitle?: string;
    sponsoredLabel?: string;
    onSeeAll?: () => void;
    children: React.ReactNode;
}

/** A titled row that scrolls sideways and snaps, the way the Play Store shelves do. */
export default ({ title, subtitle, sponsoredLabel, onSeeAll, children }: Props) => (
    <section className={'mt-7'} aria-label={title}>
        <div className={'mb-3 flex items-center gap-3 px-1'}>
            <div className={'min-w-0 flex-1'}>
                {sponsoredLabel && <p className={'text-2xs font-semibold uppercase text-gray-300'}>{sponsoredLabel}</p>}
                <h2 className={'truncate font-header text-lg font-medium text-gray-50 sm:text-xl'}>{title}</h2>
                {subtitle && <p className={'truncate text-xs text-gray-300'}>{subtitle}</p>}
            </div>
            {onSeeAll && (
                <button
                    type={'button'}
                    onClick={onSeeAll}
                    aria-label={`See all: ${title}`}
                    className={
                        'flex h-9 w-9 flex-none items-center justify-center rounded-full bg-gray-600 text-gray-100 transition-colors hover:bg-gray-500'
                    }
                >
                    <FontAwesomeIcon icon={faArrowRight} />
                </button>
            )}
        </div>
        <div
            className={'-mx-3 flex snap-x snap-mandatory gap-4 overflow-x-auto px-3 pb-2 sm:-mx-0 sm:px-0'}
            style={{ scrollbarWidth: 'none' }}
        >
            {children}
        </div>
    </section>
);
