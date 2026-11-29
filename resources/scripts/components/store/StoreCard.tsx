import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faMicrochip } from '@fortawesome/free-solid-svg-icons';
import type { DeployEgg, DeployPlan } from '@/api/deploy';
import GameIcon from '@/components/store/GameIcon';
import { categoryOf, memoryLabel, priceLabel } from '@/lib/storeCatalog';

interface Props {
    egg: DeployEgg;
    cheapest?: DeployPlan;
    onOpen: () => void;
}

/** The tall tile used in shelves: big icon, name, category and the cheapest price underneath. */
export const ShelfCard = ({ egg, cheapest, onOpen }: Props) => (
    <button
        type={'button'}
        onClick={onOpen}
        className={'w-32 flex-none snap-start text-left sm:w-36'}
        aria-label={`${egg.name}, ${categoryOf(egg).label}`}
    >
        <GameIcon egg={egg} size={8} className={'!h-32 !w-32 sm:!h-36 sm:!w-36'} />
        <p className={'mt-2 truncate text-sm font-medium text-gray-50'}>{egg.name}</p>
        <p className={'truncate text-xs text-gray-300'}>{categoryOf(egg).label}</p>
        {cheapest && (
            <span className={'mt-1 inline-block rounded-full bg-gray-600 px-2 py-0.5 text-2xs text-gray-100'}>
                from {priceLabel(cheapest.price)}
            </span>
        )}
    </button>
);

/** The row used in vertical lists, same layout as an app in the Play Store's "Suggested for you" list. */
export const ListRow = ({ egg, cheapest, onOpen }: Props) => (
    <button
        type={'button'}
        onClick={onOpen}
        className={
            'flex w-full items-center gap-4 rounded-xl p-2 text-left transition-colors hover:bg-gray-700 focus:bg-gray-700'
        }
    >
        <GameIcon egg={egg} size={4.25} />
        <div className={'min-w-0 flex-1'}>
            <p className={'truncate font-medium text-gray-50'}>{egg.name}</p>
            <p className={'truncate text-sm text-gray-300'}>
                {categoryOf(egg).label}
                {egg.nest ? ` • ${egg.nest}` : ''}
            </p>
            <div className={'mt-1 flex items-center gap-2 text-xs text-gray-200'}>
                {cheapest && (
                    <>
                        <span className={'rounded-full bg-gray-600 px-2 py-0.5'}>
                            from {priceLabel(cheapest.price)}
                        </span>
                        <span>
                            <FontAwesomeIcon icon={faMicrochip} className={'mr-1 text-gray-300'} />
                            {memoryLabel(cheapest.memory)}
                        </span>
                    </>
                )}
            </div>
        </div>
    </button>
);
