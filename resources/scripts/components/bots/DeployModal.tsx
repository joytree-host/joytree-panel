import React, { useState } from 'react';
import { useHistory } from 'react-router-dom';
import { useStoreActions } from 'easy-peasy';
import { mutate } from 'swr';
import Modal from '@/components/elements/Modal';
import { Button } from '@/components/elements/button/index';
import { httpErrorToHuman } from '@/api/http';
import { BotHubInfo, BotRepo, deployBot } from '@/api/bots';
import { RUNTIME_LABELS } from '@/lib/botFormat';

interface Props {
    repo: BotRepo;
    info: BotHubInfo;
    onClose: () => void;
}

const input =
    'w-full rounded border-2 border-gray-500 bg-gray-600 px-3 py-2 text-sm text-gray-200 outline-none hover:border-gray-400 focus:border-blue-400';
const label = 'mb-1 block text-xs uppercase text-gray-300';

export default ({ repo, info, onClose }: Props) => {
    const history = useHistory();
    const updateUserData = useStoreActions((actions) => actions.user.updateUserData);
    const price = info.deploy.price;
    const runtime = repo.runtime!;
    const canEnv = info.deploy.envRuntimes.includes(runtime);

    const [name, setName] = useState(repo.name.slice(0, 60));
    const [branch, setBranch] = useState('');
    const [main, setMain] = useState('');
    const [env, setEnv] = useState<{ key: string; value: string }[]>([{ key: '', value: '' }]);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    const limits = info.deploy.limits;

    const submit = () => {
        setBusy(true);
        setProblem(null);
        const vars: Record<string, string> = {};
        env.filter((e) => e.key.trim() !== '').forEach((e) => (vars[e.key.trim()] = e.value));

        deployBot({
            repo: repo.fullName,
            name: name.trim() || undefined,
            branch: branch.trim() || undefined,
            main: main.trim() || undefined,
            env: canEnv && Object.keys(vars).length ? vars : undefined,
        })
            .then((server) => {
                mutate('bots:info');
                // coins were taken for the server, so keep the balance in the top bar right
                updateUserData({ coins: server.balance });
                history.push(`/server/${server.identifier}`);
            })
            .catch((error) => {
                setProblem(httpErrorToHuman(error));
                setBusy(false);
            });
    };

    const setRow = (i: number, patch: Partial<{ key: string; value: string }>) =>
        setEnv((rows) => rows.map((r, n) => (n === i ? { ...r, ...patch } : r)));

    return (
        <Modal visible onDismissed={onClose} showSpinnerOverlay={busy}>
            <h2 className={'text-xl font-semibold text-gray-50'}>Deploy {repo.name}</h2>
            <p className={'mt-1 text-xs text-gray-300'}>
                {repo.fullName} · runs on {RUNTIME_LABELS[runtime]}
                {limits && ` · ${limits.memory} MB RAM, ${Math.round(limits.disk / 102.4) / 10} GB disk`}
            </p>

            <div className={'mt-4'}>
                <label className={label} htmlFor={'bot-name'}>
                    Server name
                </label>
                <input
                    id={'bot-name'}
                    className={input}
                    value={name}
                    maxLength={60}
                    onChange={(e) => setName(e.target.value)}
                />
            </div>

            <div className={'mt-3 grid grid-cols-2 gap-3'}>
                <div>
                    <label className={label} htmlFor={'bot-branch'}>
                        Branch
                    </label>
                    <input
                        id={'bot-branch'}
                        className={input}
                        value={branch}
                        placeholder={repo.defaultBranch}
                        onChange={(e) => setBranch(e.target.value)}
                    />
                </div>
                <div>
                    <label className={label} htmlFor={'bot-main'}>
                        Start file
                    </label>
                    <input
                        id={'bot-main'}
                        className={input}
                        value={main}
                        placeholder={runtime === 'python' ? 'main.py' : 'index.js'}
                        onChange={(e) => setMain(e.target.value)}
                    />
                </div>
            </div>

            {canEnv ? (
                <div className={'mt-4'}>
                    <p className={label}>Environment variables</p>
                    <p className={'mb-2 text-xs text-gray-300'}>
                        Most bots need a token. Check the bot&apos;s README for the variable names, for example
                        BOT_TOKEN.
                    </p>
                    {env.map((row, i) => (
                        <div key={i} className={'mb-2 flex gap-2'}>
                            <input
                                className={input}
                                aria-label={'Variable name'}
                                placeholder={'NAME'}
                                value={row.key}
                                onChange={(e) => setRow(i, { key: e.target.value.toUpperCase() })}
                                autoComplete={'off'}
                            />
                            <input
                                className={input}
                                aria-label={'Variable value'}
                                type={'password'}
                                placeholder={'value'}
                                value={row.value}
                                onChange={(e) => setRow(i, { value: e.target.value })}
                                autoComplete={'new-password'}
                            />
                        </div>
                    ))}
                    {env.length < 10 && (
                        <button
                            type={'button'}
                            className={'text-xs text-primary-400 hover:underline'}
                            onClick={() => setEnv((rows) => [...rows, { key: '', value: '' }])}
                        >
                            + Add another
                        </button>
                    )}
                </div>
            ) : (
                <p className={'mt-4 text-xs text-gray-300'}>
                    After it is deployed, add your bot token in a <code>.env</code> file from the server&apos;s Files
                    tab.
                </p>
            )}

            <p className={'mt-4 rounded border border-gray-500 bg-gray-800 p-3 text-xs text-gray-200'}>
                This downloads and runs the code from <strong>github.com/{repo.fullName}</strong> on our servers. Only
                deploy bots you trust, and never share a token you would not give to the bot&apos;s author.
            </p>

            {problem && (
                <p role={'alert'} className={'mt-3 text-sm text-red-400'}>
                    {problem}
                </p>
            )}

            <div className={'mt-5 flex items-center justify-end gap-3'}>
                <p className={'mr-auto text-sm text-gray-200'}>
                    {price > 0 ? (
                        <>
                            Cost: <strong className={'text-gray-50'}>{price} coins</strong>
                        </>
                    ) : (
                        'Free'
                    )}
                </p>
                <Button.Text type={'button'} onClick={onClose}>
                    Cancel
                </Button.Text>
                <Button type={'button'} disabled={busy || name.trim() === ''} onClick={submit}>
                    Deploy bot
                </Button>
            </div>
        </Modal>
    );
};
