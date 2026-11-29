import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { StoreCategory } from '@/lib/storeCatalog';

interface Props {
    categories: { category: StoreCategory; count: number }[];
    active?: string | null;
    onPick: (id: string) => void;
}

/** "Explore games": two columns of tiles, name on the left and a coloured glyph on the right, like the Play Store. */
export default ({ categories, active, onPick }: Props) => (
    <div className={'grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4'}>
        {categories.map(({ category: c, count }) => (
            <button
                key={c.id}
                type={'button'}
                onClick={() => onPick(c.id)}
                aria-pressed={active === c.id}
                className={`flex items-center justify-between rounded-xl border px-4 py-5 text-left transition-colors ${
                    active === c.id
                        ? 'border-primary-500 bg-gray-600'
                        : 'border-transparent bg-gray-700 hover:bg-gray-600'
                }`}
            >
                <span className={'min-w-0'}>
                    <span className={'block truncate text-sm font-medium text-gray-50'}>{c.label}</span>
                    <span className={'block text-2xs text-gray-300'}>
                        {count} {count === 1 ? 'title' : 'titles'}
                    </span>
                </span>
                <span
                    className={'flex h-11 w-11 flex-none items-center justify-center rounded-xl text-xl text-white'}
                    style={{ background: `linear-gradient(145deg, ${c.from}, ${c.to})` }}
                >
                    <FontAwesomeIcon icon={c.icon} />
                </span>
            </button>
        ))}
    </div>
);
