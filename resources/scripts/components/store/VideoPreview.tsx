import React, { useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faPlay } from '@fortawesome/free-solid-svg-icons';
import type { ListingVideo } from '@/api/listings';

interface Props {
    video: Pick<ListingVideo, 'provider' | 'embed' | 'thumbnail'>;
    className?: string;
}

/**
 * Shows the video's cover with a play button. Nothing from YouTube or Vimeo is loaded as a player until the
 * person taps it, so a page full of videos stays light and does not track anybody who just scrolls past.
 */
export default ({ video, className = '' }: Props) => {
    const [playing, setPlaying] = useState(false);
    const [coverFailed, setCoverFailed] = useState(false);

    return (
        <div className={`relative overflow-hidden rounded-2xl bg-black ${className}`} style={{ aspectRatio: '16 / 9' }}>
            {playing ? (
                <iframe
                    title={'Video'}
                    src={`${video.embed}${video.embed.includes('?') ? '&' : '?'}autoplay=1&rel=0`}
                    allow={'autoplay; encrypted-media; picture-in-picture; fullscreen'}
                    allowFullScreen
                    referrerPolicy={'strict-origin-when-cross-origin'}
                    className={'absolute inset-0 h-full w-full border-0'}
                />
            ) : (
                <button
                    type={'button'}
                    onClick={() => setPlaying(true)}
                    aria-label={'Play video'}
                    className={'group absolute inset-0 h-full w-full'}
                    style={{ background: 'linear-gradient(135deg, #1f2937, #111827)' }}
                >
                    {video.thumbnail && !coverFailed && (
                        <img
                            src={video.thumbnail}
                            alt={''}
                            referrerPolicy={'no-referrer'}
                            loading={'lazy'}
                            onError={() => setCoverFailed(true)}
                            className={'absolute inset-0 h-full w-full object-cover'}
                        />
                    )}
                    <span className={'absolute inset-0 bg-black/25 transition-colors group-hover:bg-black/10'} />
                    <span
                        className={
                            'absolute left-1/2 top-1/2 flex h-14 w-14 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-white/95 pl-1 text-xl text-black shadow-lg transition-transform group-hover:scale-110'
                        }
                    >
                        <FontAwesomeIcon icon={faPlay} />
                    </span>
                    <span className={'absolute bottom-2 left-3 text-2xs font-semibold uppercase text-white/90'}>
                        {video.provider === 'youtube' ? 'YouTube' : 'Vimeo'}
                    </span>
                </button>
            )}
        </div>
    );
};
