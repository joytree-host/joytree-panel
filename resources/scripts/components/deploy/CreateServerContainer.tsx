import React, { useEffect, useMemo, useState } from 'react';
import { Link, useHistory } from 'react-router-dom';
import useSWR, { mutate } from 'swr';
import { useStoreActions, useStoreState } from 'easy-peasy';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import Input from '@/components/elements/Input';
import { Button } from '@/components/elements/button/index';
import { httpErrorToHuman } from '@/api/http';
import { deployServer, DeployEgg, DeployPlan, getDeployOptions } from '@/api/deploy';
import { ApplicationStore } from '@/state';

const size = (mb: number) => (mb >= 1024 ? `${Math.round((mb / 1024) * 10) / 10} GB` : `${mb} MB`);
const coinsLabel = (n: number) => `${n.toLocaleString()} ${n === 1 ? 'coin' : 'coins'}`;

const card = (selected: boolean, disabled = false) =>
    `flex w-full flex-col rounded-lg border p-3 text-left transition-colors ${
        selected ? 'border-primary-500 bg-gray-600' : 'border-gray-500 bg-gray-700'
    } ${disabled ? 'cursor-not-allowed opacity-50' : 'hover:border-gray-400'}`;

const Section = ({ step, title, children }: { step: number; title: string; children: React.ReactNode }) => (
    <section className={'mb-6'}>
        <h2 className={'mb-2 text-xs font-semibold uppercase tracking-wide text-gray-300'}>
            <span className={'mr-2 text-primary-400'}>{step}</span>
            {title}
        </h2>
        {children}
    </section>
);

export default () => {
    const history = useHistory();
    const rootAdmin = useStoreState((state: ApplicationStore) => state.user.data!.rootAdmin);
    const updateUserData = useStoreActions((actions) => actions.user.updateUserData);

    const { data, error } = useSWR('deploy:options', getDeployOptions, { revalidateOnFocus: false });

    const [eggId, setEggId] = useState<number | null>(null);
    const [planId, setPlanId] = useState<number | null>(null);
    const [locationId, setLocationId] = useState<number | null>(null);
    const [name, setName] = useState('My server');
    const [env, setEnv] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    const egg: DeployEgg | undefined = data?.eggs.find((e) => e.id === eggId);
    const plan: DeployPlan | undefined = data?.plans.find((p) => p.id === planId);
    const location = data?.locations.find((l) => l.id === locationId);

    // Pick sensible starting choices once the options arrive: the first plan the user can afford, and the first
    // location that has room for it.
    useEffect(() => {
        if (!data || eggId !== null) return;

        const firstEgg = data.eggs[0];
        const firstPlan = data.plans.find((p) => p.price <= data.balance) || data.plans[0];
        const firstLocation =
            data.locations.find((l) => firstPlan && l.availablePlans.includes(firstPlan.id)) || data.locations[0];

        if (firstEgg) {
            setEggId(firstEgg.id);
            setEnv(Object.fromEntries(firstEgg.variables.map((v) => [v.envVariable, v.defaultValue])));
        }
        setPlanId(firstPlan ? firstPlan.id : null);
        setLocationId(firstLocation ? firstLocation.id : null);
    }, [data]);

    const chooseEgg = (next: DeployEgg) => {
        setEggId(next.id);
        setEnv(Object.fromEntries(next.variables.map((v) => [v.envVariable, v.defaultValue])));
    };

    const choosePlan = (next: DeployPlan) => {
        setPlanId(next.id);
        // keep the location only if it still has room for the new size
        if (data && !data.locations.find((l) => l.id === locationId)?.availablePlans.includes(next.id)) {
            const fits = data.locations.find((l) => l.availablePlans.includes(next.id));
            if (fits) setLocationId(fits.id);
        }
    };

    // The one reason the button is off, in plain words.
    const blocker = useMemo(() => {
        if (!data) return null;
        if (data.ownedServers >= data.maxServers) {
            return `You already have ${data.maxServers} server${
                data.maxServers === 1 ? '' : 's'
            }. Delete one to create another.`;
        }
        if (!egg || !plan || !location) return 'Choose what to run, where, and a size.';
        if (!location.availablePlans.includes(plan.id))
            return 'There is no room for this size in that location right now.';
        if (plan.price > data.balance) return `You need ${coinsLabel(plan.price - data.balance)} more for this size.`;
        if (name.trim() === '') return 'Give your server a name.';

        return null;
    }, [data, egg, plan, location, name]);

    const submit = () => {
        if (!egg || !plan || !location || blocker) return;

        setBusy(true);
        setProblem(null);
        deployServer({ name: name.trim(), eggId: egg.id, planId: plan.id, locationId: location.id, environment: env })
            .then((server) => {
                updateUserData({ coins: server.balance });
                mutate('deploy:options');
                history.push(`/server/${server.shortId}`);
            })
            .catch((err) => {
                setProblem(httpErrorToHuman(err));
                setBusy(false);
                // the balance or the room may have changed, so look again
                mutate('deploy:options');
            });
    };

    if (error) {
        return (
            <PageContentBlock title={'Create server'}>
                <p className={'text-center text-sm text-red-500'}>{httpErrorToHuman(error)}</p>
            </PageContentBlock>
        );
    }

    if (!data) {
        return (
            <PageContentBlock title={'Create server'}>
                <Spinner centered size={'large'} />
            </PageContentBlock>
        );
    }

    const unavailable = data.eggs.length === 0 || data.plans.length === 0 || data.locations.length === 0;

    return (
        <PageContentBlock title={'Create server'}>
            <div className={'mb-6 flex flex-wrap items-end justify-between gap-2'}>
                <div>
                    <h1 className={'text-2xl font-medium text-gray-50'}>Create a server</h1>
                    <p className={'text-sm text-gray-300'}>
                        Pick what to run, where, and a size. It is ready in a moment.
                    </p>
                </div>
                <div className={'text-right text-sm text-gray-300'}>
                    <p>
                        You have <strong className={'text-gray-50'}>{coinsLabel(data.balance)}</strong>
                    </p>
                    <p>
                        {data.ownedServers} of {data.maxServers} servers used
                    </p>
                </div>
            </div>

            {unavailable ? (
                <div className={'rounded-lg border border-gray-500 bg-gray-700 p-6 text-center'}>
                    <p className={'text-gray-50'}>Creating servers is not available right now.</p>
                    <p className={'mt-1 text-sm text-gray-300'}>Please check back soon.</p>
                    {rootAdmin && (
                        <p className={'mt-3 text-sm'}>
                            <a href={'/admin/plans'} className={'text-primary-400 hover:underline'}>
                                Set up plans, eggs and nodes in the admin area
                            </a>
                        </p>
                    )}
                </div>
            ) : (
                <>
                    <Section step={1} title={'What do you want to run?'}>
                        <div className={'grid gap-2 sm:grid-cols-2 lg:grid-cols-3'}>
                            {data.eggs.map((e) => (
                                <button
                                    key={e.id}
                                    type={'button'}
                                    aria-pressed={e.id === eggId}
                                    className={card(e.id === eggId)}
                                    onClick={() => chooseEgg(e)}
                                >
                                    <span className={'font-medium text-gray-50'}>{e.name}</span>
                                    <span className={'text-2xs uppercase tracking-wide text-gray-300'}>{e.nest}</span>
                                    {e.description && (
                                        <span className={'mt-1 line-clamp-2 text-sm text-gray-300'}>
                                            {e.description}
                                        </span>
                                    )}
                                </button>
                            ))}
                        </div>
                    </Section>

                    <Section step={2} title={'Size'}>
                        <div className={'grid gap-2 sm:grid-cols-2 lg:grid-cols-3'}>
                            {data.plans.map((p) => {
                                const short = p.price - data.balance;

                                return (
                                    <button
                                        key={p.id}
                                        type={'button'}
                                        aria-pressed={p.id === planId}
                                        className={card(p.id === planId)}
                                        onClick={() => choosePlan(p)}
                                    >
                                        <span className={'flex items-baseline justify-between'}>
                                            <span className={'font-medium text-gray-50'}>{p.name}</span>
                                            <span className={'font-semibold text-yellow-600'}>
                                                {p.price === 0 ? 'Free' : coinsLabel(p.price)}
                                            </span>
                                        </span>
                                        {p.description && (
                                            <span className={'text-sm text-gray-300'}>{p.description}</span>
                                        )}
                                        <span className={'mt-2 text-sm text-gray-200'}>
                                            {size(p.memory)} memory &middot; {p.cpu}% CPU &middot; {size(p.disk)} disk
                                        </span>
                                        {short > 0 && (
                                            <span className={'mt-1 text-xs text-red-500'}>
                                                You need {coinsLabel(short)} more
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    </Section>

                    <Section step={3} title={'Where?'}>
                        <div className={'flex flex-wrap gap-2'}>
                            {data.locations.map((l) => {
                                const fits = !plan || l.availablePlans.includes(plan.id);

                                return (
                                    <button
                                        key={l.id}
                                        type={'button'}
                                        aria-pressed={l.id === locationId}
                                        disabled={!fits}
                                        className={`${card(l.id === locationId, !fits)} !w-auto min-w-[10rem]`}
                                        onClick={() => setLocationId(l.id)}
                                    >
                                        <span className={'font-medium text-gray-50'}>{l.long || l.short}</span>
                                        <span className={'text-xs text-gray-300'}>
                                            {fits ? l.short : 'Full for this size'}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </Section>

                    <Section step={4} title={'Name and settings'}>
                        <div className={'grid gap-4 sm:grid-cols-2'}>
                            <div>
                                <label htmlFor={'server-name'} className={'mb-1 block text-sm text-gray-200'}>
                                    Server name
                                </label>
                                <Input
                                    id={'server-name'}
                                    value={name}
                                    maxLength={100}
                                    onChange={(e) => setName(e.currentTarget.value)}
                                />
                            </div>
                            {egg?.variables.map((v) => (
                                <div key={v.envVariable}>
                                    <label
                                        htmlFor={`var-${v.envVariable}`}
                                        className={'mb-1 block text-sm text-gray-200'}
                                    >
                                        {v.name}
                                    </label>
                                    <Input
                                        id={`var-${v.envVariable}`}
                                        value={env[v.envVariable] ?? ''}
                                        onChange={(e) => {
                                            const value = e.currentTarget.value;
                                            setEnv((current) => ({ ...current, [v.envVariable]: value }));
                                        }}
                                    />
                                    {v.description && <p className={'mt-1 text-xs text-gray-300'}>{v.description}</p>}
                                </div>
                            ))}
                        </div>
                    </Section>

                    {problem && (
                        <p
                            role={'alert'}
                            className={'mb-4 rounded-lg border border-red-500 bg-gray-700 p-3 text-sm text-red-500'}
                        >
                            {problem}
                        </p>
                    )}

                    <div
                        className={
                            'flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-500 bg-gray-700 p-4'
                        }
                    >
                        <div className={'text-sm text-gray-200'}>
                            {plan && (
                                <p>
                                    Cost:{' '}
                                    <strong className={'text-gray-50'}>
                                        {plan.price === 0 ? 'Free' : coinsLabel(plan.price)}
                                    </strong>
                                    {plan.price > 0 &&
                                        blocker === null &&
                                        ` · you will have ${coinsLabel(data.balance - plan.price)} left`}
                                </p>
                            )}
                            {blocker && <p className={'text-yellow-700'}>{blocker}</p>}
                        </div>
                        <Button type={'button'} disabled={busy || blocker !== null} onClick={submit}>
                            {busy ? 'Creating…' : 'Create server'}
                        </Button>
                    </div>
                    <p className={'mt-3 text-center text-xs text-gray-300'}>
                        Coins are taken once, when the server is created, and given back if it cannot be set up.{' '}
                        <Link to={'/'} className={'text-primary-400 hover:underline'}>
                            Back to dashboard
                        </Link>
                    </p>
                </>
            )}
        </PageContentBlock>
    );
};
