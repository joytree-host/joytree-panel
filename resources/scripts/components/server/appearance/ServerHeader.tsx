import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faServer } from '@fortawesome/free-solid-svg-icons';
import { HEX_COLOR, hexToRgb, readableOn } from '@/lib/accent';

interface Props {
    name: string;
    description?: string | null;
    icon?: string | null;
    accent?: string | null;
    banner?: string | null;
    className?: string;
}

/**
 * The top of a server's console page: icon, name and description on the server's own banner or accent colour. Also used
 * for the live preview while editing the appearance.
 */
export default ({ name, description, icon, accent, banner, className = '' }: Props) => {
    const color = accent && HEX_COLOR.test(accent) ? accent : null;
    const tall = banner ? 'min-h-[9rem] sm:min-h-[11rem]' : '';

    return (
        <div className={`relative overflow-hidden rounded-xl border border-gray-600 bg-gray-700 ${className}`}>
            {banner && (
                <>
                    <img src={banner} alt={''} className={'absolute inset-0 h-full w-full object-cover'} />
                    <div
                        className={'absolute inset-0'}
                        style={{ background: 'linear-gradient(to top, rgba(1, 4, 9, 0.9) 8%, rgba(1, 4, 9, 0.2) 80%)' }}
                    />
                </>
            )}
            {!banner && color && (
                <div
                    className={'absolute inset-0'}
                    style={{ background: `linear-gradient(135deg, ${color}40, transparent 65%)` }}
                />
            )}
            <div className={`relative flex items-end p-4 sm:p-5 ${tall}`}>
                <div
                    className={'flex h-14 w-14 flex-none items-center justify-center rounded-xl text-3xl'}
                    style={
                        banner
                            ? {
                                  background: 'rgba(13, 17, 23, 0.55)',
                                  backdropFilter: 'blur(10px)',
                                  WebkitBackdropFilter: 'blur(10px)',
                                  border: '1px solid rgba(255, 255, 255, 0.18)',
                                  color: '#fff',
                              }
                            : color
                            ? { background: color, color: readableOn(hexToRgb(color)) }
                            : { background: 'rgb(var(--jt-gray-600))' }
                    }
                >
                    {icon ? <span aria-hidden>{icon}</span> : <FontAwesomeIcon icon={faServer} className={'text-xl'} />}
                </div>
                <div className={'ml-4 min-w-0'}>
                    <h1
                        className={'font-header font-medium text-2xl leading-tight truncate text-gray-50'}
                        style={banner ? { color: '#fff' } : undefined}
                    >
                        {name}
                    </h1>
                    {!!description && (
                        <p
                            className={'text-sm line-clamp-2 text-gray-200'}
                            style={banner ? { color: 'rgba(255, 255, 255, 0.82)' } : undefined}
                        >
                            {description}
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
};
