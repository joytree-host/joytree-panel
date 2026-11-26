import React, { useState } from 'react';
import Tooltip from '@/components/elements/tooltip/Tooltip';

type JTTheme = { get: () => 'light' | 'dark'; toggle: () => void };

const api = (): JTTheme | undefined => (window as unknown as { JTTheme?: JTTheme }).JTTheme;

/** Light / dark switch for the client navigation bar. State lives in public/themes/pterodactyl/js/joytree-theme.js. */
export default () => {
    const [theme, setTheme] = useState<'light' | 'dark'>(() => api()?.get() ?? 'dark');

    const toggle = () => {
        api()?.toggle();
        setTheme(api()?.get() ?? 'dark');
    };

    return (
        <Tooltip placement={'bottom'} content={theme === 'dark' ? 'Light theme' : 'Dark theme'}>
            <button type={'button'} onClick={toggle} aria-label={'Switch light or dark theme'}>
                <svg
                    width={'18'}
                    height={'18'}
                    viewBox={'0 0 24 24'}
                    fill={'none'}
                    stroke={'currentColor'}
                    strokeWidth={2}
                    strokeLinecap={'round'}
                    strokeLinejoin={'round'}
                >
                    {theme === 'dark' ? (
                        <>
                            <circle cx={'12'} cy={'12'} r={'4'} />
                            <path
                                d={
                                    'M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4'
                                }
                            />
                        </>
                    ) : (
                        <path d={'M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z'} />
                    )}
                </svg>
            </button>
        </Tooltip>
    );
};
