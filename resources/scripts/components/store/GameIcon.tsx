import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import type { DeployEgg } from '@/api/deploy';
import { categoryOf, iconOf } from '@/lib/storeCatalog';

interface Props {
    egg: Pick<DeployEgg, 'name' | 'nest'>;
    /** edge length in rem */
    size?: number;
    className?: string;
}

/** The app icon: a rounded gradient tile with the game's glyph, like a launcher icon. */
export default ({ egg, size = 4, className = '' }: Props) => {
    const { from, to } = categoryOf(egg);

    return (
        <div
            aria-hidden
            className={`relative flex flex-none items-center justify-center overflow-hidden text-white shadow-md ${className}`}
            style={{
                width: `${size}rem`,
                height: `${size}rem`,
                borderRadius: '22%',
                background: `linear-gradient(145deg, ${from}, ${to})`,
                fontSize: `${size * 0.42}rem`,
            }}
        >
            <span
                className={'absolute inset-0'}
                style={{ background: 'radial-gradient(circle at 25% 15%, rgba(255,255,255,.35), transparent 55%)' }}
            />
            <FontAwesomeIcon icon={iconOf(egg)} className={'relative drop-shadow'} />
        </div>
    );
};
