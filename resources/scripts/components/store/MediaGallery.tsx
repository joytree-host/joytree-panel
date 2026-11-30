import React, { useCallback, useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faChevronLeft, faChevronRight, faTimes } from '@fortawesome/free-solid-svg-icons';
import type { ListingVideo } from '@/api/listings';
import VideoPreview from '@/components/store/VideoPreview';

interface Props {
    video: ListingVideo | null;
    screenshots: string[];
}

const Lightbox = ({ images, start, onClose }: { images: string[]; start: number; onClose: () => void }) => {
    const [index, setIndex] = useState(start);
    const go = useCallback((d: number) => setIndex((i) => (i + d + images.length) % images.length), [images.length]);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') onClose();
            if (e.key === 'ArrowRight') go(1);
            if (e.key === 'ArrowLeft') go(-1);
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [go, onClose]);

    return (
        <div
            role={'dialog'}
            aria-modal
            aria-label={'Screenshot'}
            className={'fixed inset-0 z-50 flex items-center justify-center bg-black/90'}
            onClick={onClose}
        >
            <button
                type={'button'}
                aria-label={'Close'}
                onClick={onClose}
                className={
                    'absolute right-4 top-4 flex h-11 w-11 items-center justify-center rounded-full bg-white/15 text-xl text-white'
                }
            >
                <FontAwesomeIcon icon={faTimes} />
            </button>
            <img
                src={images[index]}
                alt={`Screenshot ${index + 1} of ${images.length}`}
                className={'max-h-[85vh] max-w-[94vw] rounded-lg object-contain'}
                onClick={(e) => e.stopPropagation()}
            />
            {images.length > 1 && (
                <>
                    <button
                        type={'button'}
                        aria-label={'Previous screenshot'}
                        onClick={(e) => {
                            e.stopPropagation();
                            go(-1);
                        }}
                        className={
                            'absolute left-3 flex h-11 w-11 items-center justify-center rounded-full bg-white/15 text-white'
                        }
                    >
                        <FontAwesomeIcon icon={faChevronLeft} />
                    </button>
                    <button
                        type={'button'}
                        aria-label={'Next screenshot'}
                        onClick={(e) => {
                            e.stopPropagation();
                            go(1);
                        }}
                        className={
                            'absolute right-3 flex h-11 w-11 items-center justify-center rounded-full bg-white/15 text-white'
                        }
                    >
                        <FontAwesomeIcon icon={faChevronRight} />
                    </button>
                    <p className={'absolute bottom-4 text-sm text-white/80'}>
                        {index + 1} / {images.length}
                    </p>
                </>
            )}
        </div>
    );
};

/** The strip under the title: the video first (when there is one), then the screenshots. Tap a picture to enlarge it. */
export default ({ video, screenshots }: Props) => {
    const [open, setOpen] = useState<number | null>(null);
    if (!video && screenshots.length === 0) return null;

    return (
        <>
            <div
                className={'-mx-3 mt-6 flex snap-x snap-mandatory gap-3 overflow-x-auto px-3 pb-2 sm:mx-0 sm:px-0'}
                style={{ scrollbarWidth: 'none' }}
            >
                {video && (
                    <VideoPreview video={video} className={'w-[78%] flex-none snap-start sm:w-[22rem] lg:w-[34rem]'} />
                )}
                {screenshots.map((src, i) => (
                    <button
                        key={src}
                        type={'button'}
                        onClick={() => setOpen(i)}
                        aria-label={`Open screenshot ${i + 1}`}
                        className={
                            'h-[12.5rem] flex-none snap-start overflow-hidden rounded-2xl bg-gray-700 lg:h-[19.125rem]'
                        }
                    >
                        <img
                            src={src}
                            alt={`Screenshot ${i + 1}`}
                            loading={'lazy'}
                            className={'h-full w-auto object-cover'}
                        />
                    </button>
                ))}
            </div>
            {open !== null && <Lightbox images={screenshots} start={open} onClose={() => setOpen(null)} />}
        </>
    );
};
