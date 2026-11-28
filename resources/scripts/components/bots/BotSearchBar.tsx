import React, { useState } from 'react';
import { useHistory } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faRobot, faSearch } from '@fortawesome/free-solid-svg-icons';
import { Button } from '@/components/elements/button/index';

/** A small search box for the dashboard: type what kind of bot you want and land on the Bot Hub with results. */
export default () => {
    const history = useHistory();
    const [query, setQuery] = useState('');

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const q = query.trim();
        history.push(q ? `/bots?q=${encodeURIComponent(q)}` : '/bots');
    };

    return (
        <form
            onSubmit={submit}
            className={'mb-4 flex items-center gap-2 rounded-lg border border-gray-500 bg-gray-700 p-2 sm:p-3'}
        >
            <FontAwesomeIcon icon={faRobot} className={'ml-1 hidden text-gray-300 sm:block'} />
            <div className={'relative min-w-0 flex-1'}>
                <FontAwesomeIcon
                    icon={faSearch}
                    className={'pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-300'}
                />
                <input
                    type={'search'}
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder={'Find a Telegram, WhatsApp or Discord bot on GitHub…'}
                    aria-label={'Search bots on GitHub'}
                    className={
                        'w-full rounded border-2 border-gray-500 bg-gray-600 py-2 pl-9 pr-3 text-sm text-gray-200 outline-none hover:border-gray-400 focus:border-primary-500'
                    }
                />
            </div>
            <Button type={'submit'}>Find bots</Button>
        </form>
    );
};
