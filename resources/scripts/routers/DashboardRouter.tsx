import React from 'react';
import { NavLink, Route, Switch } from 'react-router-dom';
import NavigationBar from '@/components/NavigationBar';
import DashboardContainer from '@/components/dashboard/DashboardContainer';
import { NotFound } from '@/components/elements/ScreenBlock';
import TransitionRouter from '@/TransitionRouter';
import SubNavigation from '@/components/elements/SubNavigation';
import { useLocation } from 'react-router';
import Spinner from '@/components/elements/Spinner';
import routes from '@/routers/routes';
import BotHubContainer from '@/components/bots/BotHubContainer';
import StoreContainer from '@/components/store/StoreContainer';
import GameDetail from '@/components/store/GameDetail';
import ListingDetail from '@/components/store/ListingDetail';
import PublishContainer from '@/components/store/PublishContainer';
import MyListings from '@/components/store/MyListings';
import CreateServerContainer from '@/components/deploy/CreateServerContainer';

export default () => {
    const location = useLocation();

    return (
        <>
            <NavigationBar />
            {location.pathname.startsWith('/account') && (
                <SubNavigation>
                    <div>
                        {routes.account
                            .filter((route) => !!route.name)
                            .map(({ path, name, exact = false }) => (
                                <NavLink key={path} to={`/account/${path}`.replace('//', '/')} exact={exact}>
                                    {name}
                                </NavLink>
                            ))}
                    </div>
                </SubNavigation>
            )}
            <TransitionRouter>
                <React.Suspense fallback={<Spinner centered />}>
                    <Switch location={location}>
                        <Route path={'/'} exact>
                            <DashboardContainer />
                        </Route>
                        <Route path={'/store'} exact>
                            <StoreContainer />
                        </Route>
                        <Route path={'/store/publish'} exact>
                            <PublishContainer />
                        </Route>
                        <Route path={'/store/publish/:id'} exact>
                            <PublishContainer />
                        </Route>
                        <Route path={'/store/mine'} exact>
                            <MyListings />
                        </Route>
                        <Route path={'/store/community/:id'} exact>
                            <ListingDetail />
                        </Route>
                        <Route path={'/store/:eggId'} exact>
                            <GameDetail />
                        </Route>
                        <Route path={'/create'} exact>
                            <CreateServerContainer />
                        </Route>
                        <Route path={'/bots'} exact>
                            <BotHubContainer />
                        </Route>
                        {routes.account.map(({ path, component: Component }) => (
                            <Route key={path} path={`/account/${path}`.replace('//', '/')} exact>
                                <Component />
                            </Route>
                        ))}
                        <Route path={'*'}>
                            <NotFound />
                        </Route>
                    </Switch>
                </React.Suspense>
            </TransitionRouter>
        </>
    );
};
