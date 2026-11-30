import React, { useEffect, useMemo, useState } from 'react';
import { useHistory, useParams } from 'react-router-dom';
import useSWR, { mutate } from 'swr';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowLeft, faArrowRight, faCheck, faChevronDown } from '@fortawesome/free-solid-svg-icons';
import { useStoreActions, useStoreState } from 'easy-peasy';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import { httpErrorToHuman } from '@/api/http';
import { deployServer, getDeployOptions } from '@/api/deploy';
import GameIcon from '@/components/store/GameIcon';
import Carousel from '@/components/store/Carousel';
import { ShelfCard } from '@/components/store/StoreCard';
import {
    cheapestPlan,
    countLabel,
    cpuLabel,
    diskLabel,
    memoryLabel,
    priceLabel,
    tagsOf,
    toEntries,
} from '@/lib/storeCatalog';

const field =
    'w-full rounded-lg border-2 border-gray-500 bg-gray-600 px-3 py-2 text-sm text-gray-100 outline-none hover:border-gray-400 focus:border-primary-500';
const fieldLabel = 'mb-1 block text-xs uppercase text-gray-300';

const Stat = ({ top, bottom }: { top: React.ReactNode; bottom: string }) => (
    <div className={'min-w-0 flex-1 border-l border-gray-500 px-3 first:border-l-0 first:pl-0'}>
        <p className={'truncate text-sm font-medium text-gray-50 sm:text-base'}>{top}</p>
        <p className={'truncate text-xs text-gray-300'}>{bottom}</p>
    </div>
);

export default () => {
    const history = useHistory();
    const { eggId } = useParams<{ eggId: string }>();
    const coins = useStoreState((s) => s.user.data!.coins);
    const updateUser = useStoreActions((a) => a.user.updateUserData);

    const { data: options, error } = useSWR('store:options', getDeployOptions, { revalidateOnFocus: false });

    const entries = useMemo(() => toEntries(options?.eggs ?? []), [options]);
    const entry = entries.find((e) => String(e.egg.id) === eggId);
    const egg = entry?.egg;

    const [planId, setPlanId] = useState<number | null>(null);
    const [locationId, setLocationId] = useState<number | null>(null);
    const [name, setName] = useState('');
    const [vars, setVars] = useState<Record<string, string>>({});
    const [moreOpen, setMoreOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    // start on the cheapest plan once, and reset the form when the person opens another game
    useEffect(() => {
        if (!options || !egg) return;
        setPlanId((current) => current ?? cheapestPlan(options.plans)?.id ?? null);
        setName(egg.name);
        setVars(Object.fromEntries(egg.variables.map((v) => [v.envVariable, v.defaultValue])));
        setProblem(null);
    }, [options, egg?.id]);

    const plan = options?.plans.find((p) => p.id === planId);
    const locations = options?.locations ?? [];
    const usable = plan ? locations.filter((l) => l.availablePlans.includes(plan.id)) : [];

    // keep the chosen location valid for the chosen plan
    useEffect(() => {
        if (!plan) return;
        if (!usable.some((l) => l.id === locationId)) setLocationId(usable[0]?.id ?? null);
    }, [planId, options]);

    const atLimit = !!options && options.maxServers > 0 && options.ownedServers >= options.maxServers;
    const missing = plan ? Math.max(0, plan.price - coins) : 0;

    const blocker = ((): string | null => {
        if (!plan) return 'No plans are available yet.';
        if (atLimit) return `You already have ${options!.ownedServers} of ${options!.maxServers} servers.`;
        if (missing > 0) return `You need ${missing.toLocaleString()} more coins.`;
        if (locationId === null) return 'No room on any node for this plan right now.';
        if (name.trim() === '') return 'Give the server a name.';

        return null;
    })();

    const install = () => {
        if (!egg || !plan || locationId === null || blocker) return;
        setBusy(true);
        setProblem(null);
        const changed: Record<string, string> = {};
        egg.variables.forEach((v) => {
            if ((vars[v.envVariable] ?? '') !== v.defaultValue) changed[v.envVariable] = vars[v.envVariable];
        });

        deployServer({ name: name.trim(), eggId: egg.id, locationId, planId: plan.id, environment: changed })
            .then((server) => {
                updateUser({ coins: server.balance });
                mutate('store:options');
                history.push(`/server/${server.shortId || server.identifier}`);
            })
            .catch((e) => {
                setProblem(httpErrorToHuman(e));
                setBusy(false);
            });
    };

    if (error) {
        return (
            <PageContentBlock title={'Store'}>
                <p role={'alert'} className={'mt-6 rounded border border-red-500 bg-gray-700 p-4 text-sm text-red-400'}>
                    {httpErrorToHuman(error)}
                </p>
            </PageContentBlock>
        );
    }
    if (!options) {
        return (
            <PageContentBlock title={'Store'}>
                <Spinner size={'large'} centered />
            </PageContentBlock>
        );
    }
    if (!entry || !egg) {
        return (
            <PageContentBlock title={'Store'}>
                <button
                    type={'button'}
                    onClick={() => history.push('/store')}
                    className={'text-primary-400 hover:underline'}
                >
                    <FontAwesomeIcon icon={faArrowLeft} className={'mr-2'} />
                    Back to the store
                </button>
                <p className={'mt-6 text-center text-gray-300'}>That game is not in the store.</p>
            </PageContentBlock>
        );
    }

    const similar = entries.filter((e) => e.category.id === entry.category.id && e.egg.id !== egg.id);
    const cheapest = cheapestPlan(options.plans);

    return (
        <PageContentBlock title={egg.name}>
            <div className={'mx-auto w-full max-w-6xl'}>
                <button
                    type={'button'}
                    onClick={() => (history.length > 1 ? history.goBack() : history.push('/store'))}
                    aria-label={'Back'}
                    className={
                        '-ml-2 flex h-10 w-10 items-center justify-center rounded-full text-gray-100 hover:bg-gray-600'
                    }
                >
                    <FontAwesomeIcon icon={faArrowLeft} />
                </button>

                <p className={'mt-3 text-sm font-medium text-primary-400'}>{egg.nest || entry.category.label}</p>
                <h1 className={'font-header text-4xl font-medium leading-tight text-gray-50 sm:text-5xl'}>
                    {egg.name}
                </h1>

                <div className={'mt-5 flex items-center gap-4'}>
                    <GameIcon egg={egg} size={5.5} />
                    <div className={'flex min-w-0 flex-1'}>
                        <Stat top={plan ? priceLabel(plan.price) : '—'} bottom={'per server'} />
                        <Stat top={plan ? memoryLabel(plan.memory) : '—'} bottom={'memory'} />
                        <Stat top={entry.category.kind === 'game' ? 'Game' : 'App'} bottom={entry.category.label} />
                    </div>
                </div>

                <div className={'lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:gap-12'}>
                    <div className={'lg:order-2 lg:sticky lg:top-6 lg:self-start'}>
                        {/* install */}
                        <button
                            type={'button'}
                            onClick={install}
                            disabled={busy || blocker !== null}
                            className={
                                'mt-6 w-full rounded-full bg-primary-500 py-3.5 text-base font-medium text-primary-50 shadow transition-colors hover:bg-primary-400 disabled:cursor-not-allowed disabled:opacity-50'
                            }
                        >
                            {busy ? 'Installing…' : plan ? `Install · ${priceLabel(plan.price)}` : 'Install'}
                        </button>
                        <p className={'mt-2 text-sm text-gray-300'} role={blocker ? 'note' : undefined}>
                            {blocker ?? 'Starts on your account right away. '}
                            {!blocker && (
                                <span>
                                    You have <strong className={'text-gray-100'}>{coins.toLocaleString()}</strong>{' '}
                                    coins.
                                </span>
                            )}
                        </p>
                        {problem && (
                            <p role={'alert'} className={'mt-2 text-sm text-red-400'}>
                                {problem}
                            </p>
                        )}
                    </div>
                    <div className={'min-w-0 lg:order-1'}>
                        {/* plans */}
                        <h2 className={'mb-3 mt-8 font-header text-xl font-medium text-gray-50'}>Choose a size</h2>
                        <div
                            className={
                                '-mx-3 flex snap-x gap-3 overflow-x-auto px-3 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0'
                            }
                            role={'radiogroup'}
                            aria-label={'Plan'}
                            style={{ scrollbarWidth: 'none' }}
                        >
                            {options.plans.map((p) => {
                                const selected = p.id === planId;

                                return (
                                    <button
                                        key={p.id}
                                        type={'button'}
                                        role={'radio'}
                                        aria-checked={selected}
                                        onClick={() => setPlanId(p.id)}
                                        className={`relative w-56 flex-none snap-start rounded-2xl border-2 p-4 text-left transition-colors sm:w-auto ${
                                            selected
                                                ? 'border-primary-500 bg-gray-600'
                                                : 'border-gray-500 bg-gray-700 hover:border-gray-400'
                                        }`}
                                    >
                                        {selected && (
                                            <span
                                                className={
                                                    'absolute right-3 top-3 flex h-5 w-5 items-center justify-center rounded-full bg-primary-500 text-2xs text-primary-50'
                                                }
                                            >
                                                <FontAwesomeIcon icon={faCheck} />
                                            </span>
                                        )}
                                        <p className={'font-medium text-gray-50'}>{p.name}</p>
                                        <p className={'mt-0.5 text-lg font-semibold text-gray-50'}>
                                            {priceLabel(p.price)}
                                        </p>
                                        <ul className={'mt-2 space-y-0.5 text-xs text-gray-200'}>
                                            <li>{memoryLabel(p.memory)} memory</li>
                                            <li>{cpuLabel(p.cpu)}</li>
                                            <li>{diskLabel(p.disk)} storage</li>
                                            <li>
                                                {countLabel(p.backups, 'backup')} ·{' '}
                                                {countLabel(p.databases, 'database')}
                                            </li>
                                        </ul>
                                        {p.description && (
                                            <p className={'mt-2 text-2xs text-gray-300'}>{p.description}</p>
                                        )}
                                    </button>
                                );
                            })}
                        </div>

                        {/* about */}
                        <h2
                            className={
                                'mb-2 mt-8 flex items-center justify-between font-header text-xl font-medium text-gray-50'
                            }
                        >
                            About this {entry.category.kind === 'game' ? 'game' : 'app'}
                            <FontAwesomeIcon icon={faArrowRight} className={'text-base text-gray-300'} />
                        </h2>
                        <p className={'whitespace-pre-line text-gray-200'}>
                            {egg.description ||
                                `Run your own ${egg.name} server on Joytree. Pick a size, tap Install, and it is ready in moments.`}
                        </p>
                        <div className={'mt-4 flex flex-wrap gap-2'}>
                            {tagsOf(egg).map((t) => (
                                <span
                                    key={t}
                                    className={'rounded-xl border border-gray-400 px-4 py-2 text-sm text-gray-100'}
                                >
                                    {t}
                                </span>
                            ))}
                        </div>

                        {/* optional settings */}
                        <button
                            type={'button'}
                            onClick={() => setMoreOpen((o) => !o)}
                            aria-expanded={moreOpen}
                            className={
                                'mt-8 flex w-full items-center justify-between rounded-xl bg-gray-700 px-4 py-3 text-left text-gray-50 hover:bg-gray-600'
                            }
                        >
                            <span className={'font-medium'}>Install options</span>
                            <FontAwesomeIcon
                                icon={faChevronDown}
                                className={`transition-transform ${moreOpen ? 'rotate-180' : ''}`}
                            />
                        </button>
                        {moreOpen && (
                            <div className={'mt-3 space-y-4 rounded-xl border border-gray-500 bg-gray-700 p-4'}>
                                <div>
                                    <label htmlFor={'srv-name'} className={fieldLabel}>
                                        Server name
                                    </label>
                                    <input
                                        id={'srv-name'}
                                        className={field}
                                        value={name}
                                        maxLength={100}
                                        onChange={(e) => setName(e.target.value)}
                                    />
                                </div>
                                <div>
                                    <label htmlFor={'srv-loc'} className={fieldLabel}>
                                        Location
                                    </label>
                                    <select
                                        id={'srv-loc'}
                                        className={field}
                                        value={locationId ?? ''}
                                        onChange={(e) => setLocationId(Number(e.target.value))}
                                    >
                                        {locations.map((l) => (
                                            <option
                                                key={l.id}
                                                value={l.id}
                                                disabled={!plan || !l.availablePlans.includes(plan.id)}
                                            >
                                                {l.long || l.short}
                                                {plan && !l.availablePlans.includes(plan.id) ? ' (full)' : ''}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                {egg.variables.map((v) => (
                                    <div key={v.envVariable}>
                                        <label htmlFor={`var-${v.envVariable}`} className={fieldLabel}>
                                            {v.name}
                                        </label>
                                        <input
                                            id={`var-${v.envVariable}`}
                                            className={field}
                                            value={vars[v.envVariable] ?? ''}
                                            onChange={(e) =>
                                                setVars((cur) => ({ ...cur, [v.envVariable]: e.target.value }))
                                            }
                                        />
                                        {v.description && (
                                            <p className={'mt-1 text-2xs text-gray-300'}>{v.description}</p>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}

                        {options.maxServers > 0 && (
                            <p className={'mt-4 text-xs text-gray-300'}>
                                You are using {options.ownedServers} of {options.maxServers} server slots.
                            </p>
                        )}

                        {similar.length > 0 && (
                            <Carousel title={`More ${entry.category.label}`}>
                                {similar.map((e) => (
                                    <ShelfCard
                                        key={e.egg.id}
                                        egg={e.egg}
                                        cheapest={cheapest}
                                        onOpen={() => history.push(`/store/${e.egg.id}`)}
                                    />
                                ))}
                            </Carousel>
                        )}
                    </div>
                </div>
            </div>
        </PageContentBlock>
    );
};
