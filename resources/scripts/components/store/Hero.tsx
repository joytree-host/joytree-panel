import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faBolt, faBoxOpen, faCoins, faCube } from '@fortawesome/free-solid-svg-icons';
import type { DeployPlan } from '@/api/deploy';
import GameIcon from '@/components/store/GameIcon';
import { StoreEntry, memoryLabel, priceLabel } from '@/lib/storeCatalog';

interface Props {
    entry: StoreEntry;
    cheapest?: DeployPlan;
    onOpen: () => void;
}

/** The big banner on top of the front page: one featured game, a colour wash from its category, one Install button. */
export default ({ entry, cheapest, onOpen }: Props) => (
    <div
        className={'relative mt-4 overflow-hidden rounded-3xl text-white shadow-lg'}
        style={{ background: `linear-gradient(120deg, ${entry.category.from}, ${entry.category.to} 85%)` }}
    >
        <div
            aria-hidden
            className={'absolute -right-10 -top-16 h-64 w-64 rounded-full opacity-30'}
            style={{ background: 'radial-gradient(circle, #fff, transparent 70%)' }}
        />
        <div
            aria-hidden
            className={'absolute -bottom-20 left-1/3 h-56 w-56 rounded-full opacity-20'}
            style={{ background: 'radial-gradient(circle, #fff, transparent 70%)' }}
        />
        <div className={'relative flex items-start gap-4 p-5 sm:items-center sm:p-8'}>
            <div className={'min-w-0 flex-1'} style={{ color: '#fff' }}>
                <p className={'text-xs font-semibold uppercase tracking-wider text-white/80'}>
                    <FontAwesomeIcon icon={faBolt} className={'mr-1'} /> Featured
                </p>
                <h2
                    className={'mt-1 font-header text-2xl font-semibold leading-tight sm:text-4xl'}
                    style={{ color: '#fff' }}
                >
                    Your own {entry.egg.name} server
                </h2>
                <p className={'mt-2 max-w-xl text-sm sm:text-base'} style={{ color: 'rgba(255,255,255,.88)' }}>
                    {entry.egg.description ||
                        `Start a ${entry.egg.name} server in seconds. No setup, no hosting skills.`}
                </p>
                <div className={'mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-white/85'}>
                    <span>
                        <FontAwesomeIcon icon={faBoxOpen} className={'mr-1'} />
                        Ready in seconds
                    </span>
                    <span>
                        <FontAwesomeIcon icon={faCube} className={'mr-1'} />
                        Isolated container
                    </span>
                    <span>
                        <FontAwesomeIcon icon={faCoins} className={'mr-1'} />
                        Pay with coins
                    </span>
                    {cheapest && <span>{memoryLabel(cheapest.memory)} RAM and up</span>}
                </div>
                <button
                    type={'button'}
                    onClick={onOpen}
                    className={
                        'mt-5 rounded-full bg-white px-7 py-2.5 text-sm font-semibold shadow transition-transform hover:scale-[1.03] active:scale-95'
                    }
                    style={{ color: entry.category.to }}
                >
                    {cheapest ? `Install · from ${priceLabel(cheapest.price)}` : 'Install'}
                </button>
            </div>
            <GameIcon egg={entry.egg} size={5} className={'ring-4 ring-white/25 sm:hidden'} />
            <GameIcon egg={entry.egg} size={9} className={'hidden ring-4 ring-white/25 sm:flex'} />
        </div>
    </div>
);
