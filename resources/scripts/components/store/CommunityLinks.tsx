import React from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faAt,
    faCodeBranch,
    faCommentDots,
    faComments,
    faGlobe,
    faMusic,
    faPaperPlane,
    faPlay,
    faThumbsUp,
    faCamera,
    faComment,
} from '@fortawesome/free-solid-svg-icons';
import type { IconDefinition } from '@fortawesome/fontawesome-svg-core';
import type { CommunityLink, CommunityLinkType } from '@/api/listings';
import { communityType } from '@/lib/listingFormat';

export const COMMUNITY_ICONS: Record<CommunityLinkType, IconDefinition> = {
    discord: faComments,
    telegram: faPaperPlane,
    whatsapp: faCommentDots,
    youtube: faPlay,
    x: faAt,
    instagram: faCamera,
    tiktok: faMusic,
    facebook: faThumbsUp,
    reddit: faComment,
    github: faCodeBranch,
    website: faGlobe,
};

/** Chips that open the author's community pages. They leave the panel, so they open in a new tab and say so. */
export default ({ links }: { links: CommunityLink[] }) => {
    if (links.length === 0) return null;

    return (
        <section aria-label={'Community'}>
            <h2 className={'mb-3 mt-8 font-header text-xl font-medium text-gray-50'}>Join the community</h2>
            <div className={'grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-1'}>
                {links.map((l) => {
                    const t = communityType(l.type);
                    let host = '';
                    try {
                        host = new URL(l.url).host;
                    } catch {
                        host = l.url;
                    }

                    return (
                        <a
                            key={l.url}
                            href={l.url}
                            target={'_blank'}
                            rel={'noopener noreferrer nofollow'}
                            className={
                                'flex items-center gap-3 rounded-xl border border-gray-500 bg-gray-700 p-3 transition-colors hover:border-gray-400 hover:bg-gray-600'
                            }
                        >
                            <span
                                className={
                                    'flex h-10 w-10 flex-none items-center justify-center rounded-full text-white'
                                }
                                style={{ background: t.color }}
                            >
                                <FontAwesomeIcon icon={COMMUNITY_ICONS[l.type]} />
                            </span>
                            <span className={'min-w-0'}>
                                <span className={'block text-sm font-medium text-gray-50'}>{t.label}</span>
                                <span className={'block truncate text-xs text-gray-300'}>{host}</span>
                            </span>
                        </a>
                    );
                })}
            </div>
        </section>
    );
};
