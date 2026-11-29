import * as React from 'react';
import { useState } from 'react';
import { Link, NavLink } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCogs, faLayerGroup, faPlus, faRobot, faSignOutAlt, faStore } from '@fortawesome/free-solid-svg-icons';
import { useStoreState } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import CommandPalette from '@/components/palette/CommandPalette';
import tw from 'twin.macro';
import styled from 'styled-components/macro';
import http from '@/api/http';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import Tooltip from '@/components/elements/tooltip/Tooltip';
import Avatar from '@/components/Avatar';
import ThemeToggle from '@/components/ThemeToggle';

const RightNavigation = styled.div`
    & > a,
    & > button,
    & > .navigation-link {
        ${tw`flex items-center h-full no-underline text-neutral-300 cursor-pointer transition-all duration-150`};
        padding: 0 1.5rem;

        /* phones: there are many icons, so they sit closer together */
        @media (max-width: 640px) {
            padding: 0 0.7rem;
        }

        &:active,
        &:hover {
            ${tw`text-neutral-100 bg-black`};
        }

        &:active,
        &:hover,
        &.active {
            box-shadow: inset 0 -2px rgb(var(--jt-accent-500));
        }
    }
`;

export default () => {
    const name = useStoreState((state: ApplicationStore) => state.settings.data!.name);
    const rootAdmin = useStoreState((state: ApplicationStore) => state.user.data!.rootAdmin);
    const coins = useStoreState((state: ApplicationStore) => state.user.data!.coins);
    const [isLoggingOut, setIsLoggingOut] = useState(false);

    const onTriggerLogout = () => {
        setIsLoggingOut(true);
        http.post('/auth/logout').finally(() => {
            // @ts-expect-error this is valid
            window.location = '/';
        });
    };

    return (
        <div className={'w-full bg-neutral-900 shadow-md overflow-x-auto'}>
            <SpinnerOverlay visible={isLoggingOut} />
            <div className={'mx-auto w-full flex items-center h-[3.5rem] max-w-[1200px]'}>
                <div id={'logo'} className={'flex-1'}>
                    <Link
                        to={'/'}
                        aria-label={name}
                        className={
                            'flex items-center text-2xl font-header font-medium px-3 sm:px-4 no-underline text-neutral-200 hover:text-neutral-100 transition-colors duration-150'
                        }
                    >
                        {/* phones have no room for the name next to all the icons, so they get the logo */}
                        <img
                            src={'/themes/pterodactyl/img/joytree-logo.jpg'}
                            alt={''}
                            className={'h-8 w-8 rounded-lg sm:hidden'}
                        />
                        <span className={'hidden sm:inline'}>{name}</span>
                    </Link>
                </div>
                <RightNavigation className={'flex h-full items-center justify-center'}>
                    <CommandPalette />
                    <Tooltip placement={'bottom'} content={'Dashboard'}>
                        <NavLink to={'/'} exact>
                            <FontAwesomeIcon icon={faLayerGroup} />
                        </NavLink>
                    </Tooltip>
                    <Tooltip placement={'bottom'} content={'Store'}>
                        <NavLink to={'/store'}>
                            <FontAwesomeIcon icon={faStore} />
                        </NavLink>
                    </Tooltip>
                    <Tooltip placement={'bottom'} content={'Create server'}>
                        <NavLink to={'/create'}>
                            <FontAwesomeIcon icon={faPlus} />
                        </NavLink>
                    </Tooltip>
                    <Tooltip placement={'bottom'} content={'Bot Hub'}>
                        <NavLink to={'/bots'}>
                            <FontAwesomeIcon icon={faRobot} />
                        </NavLink>
                    </Tooltip>
                    <Tooltip placement={'bottom'} content={'Your coins'}>
                        <span className={'navigation-link cursor-default'} aria-label={`${coins} coins`}>
                            <span className={'mr-2 text-yellow-400'} aria-hidden>
                                &#9679;
                            </span>
                            <span className={'font-medium tabular-nums'}>{coins.toLocaleString()}</span>
                        </span>
                    </Tooltip>
                    {rootAdmin && (
                        <Tooltip placement={'bottom'} content={'Admin'}>
                            <a href={'/admin'} rel={'noreferrer'}>
                                <FontAwesomeIcon icon={faCogs} />
                            </a>
                        </Tooltip>
                    )}
                    <ThemeToggle />
                    <Tooltip placement={'bottom'} content={'Account Settings'}>
                        <NavLink to={'/account'}>
                            <span className={'flex items-center w-5 h-5'}>
                                <Avatar.User />
                            </span>
                        </NavLink>
                    </Tooltip>
                    <Tooltip placement={'bottom'} content={'Sign Out'}>
                        <button onClick={onTriggerLogout}>
                            <FontAwesomeIcon icon={faSignOutAlt} />
                        </button>
                    </Tooltip>
                </RightNavigation>
            </div>
        </div>
    );
};
