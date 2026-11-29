<?php

/*
|--------------------------------------------------------------------------
| Joytree Bot Hub
|--------------------------------------------------------------------------
|
| Search GitHub for Telegram, WhatsApp and Discord bots (by their GitHub topics)
| and, when enabled, deploy one to a new server with a single click.
|
| Searching needs nothing. Deploying needs an egg that can run code straight from
| a Git repository (the community "generic Node.js" and "generic Python" eggs do):
| import them, then put their ids in .env (see the README, "Bot Hub").
*/
return [
    // Turn the whole Bot Hub off with JOYTREE_BOTS_ENABLED=false.
    'enabled' => env('JOYTREE_BOTS_ENABLED', true),

    // GitHub allows 10 searches a minute without a token and 30 with one. A token with NO scopes (a
    // fine-grained token with only public read access) is enough and is strongly recommended.
    'github_token' => env('JOYTREE_BOTS_GITHUB_TOKEN'),

    'user_agent' => env('JOYTREE_BOTS_USER_AGENT', 'joytree-host/joytree-panel (https://joytree.site)'),

    // Seconds a GitHub answer is cached for. Searches are shared between all visitors.
    'cache_ttl' => (int) env('JOYTREE_BOTS_CACHE_TTL', 600),
    'http_timeout' => (int) env('JOYTREE_BOTS_HTTP_TIMEOUT', 10),
    'page_size' => 18,

    'deploy' => [
        // Deploying creates real servers, so it is off until an administrator turns it on.
        'enabled' => env('JOYTREE_BOTS_DEPLOY', false),

        // Locations (ids from Admin > Locations) a deployed bot may be placed in. Empty = every location.
        'locations' => array_values(array_filter(array_map('intval', explode(',', (string) env('JOYTREE_BOTS_LOCATIONS', ''))))),

        // What each deployed bot gets (MB; cpu is a percentage of one core, 0 = unlimited).
        'limits' => [
            'memory' => (int) env('JOYTREE_BOTS_MEMORY', 512),
            'swap' => 0,
            'disk' => (int) env('JOYTREE_BOTS_DISK', 1024),
            'io' => 500,
            'cpu' => (int) env('JOYTREE_BOTS_CPU', 50),
        ],
        'backups' => (int) env('JOYTREE_BOTS_BACKUPS', 1),

        // What deploying a bot costs, in coins, taken like any other server and refunded if it cannot be created.
        // 0 makes it free. The default matches the Starter plan, the same size a deployed bot gets.
        'price' => (int) env('JOYTREE_BOTS_PRICE', 10),

        // How many bot servers one person may have deployed from the Hub at the same time.
        'max_per_user' => (int) env('JOYTREE_BOTS_MAX_PER_USER', 2),

        // Repositories bigger than this (KB, as reported by GitHub) are refused: they would fill the disk limit.
        'max_repo_kb' => (int) env('JOYTREE_BOTS_MAX_REPO_KB', 200 * 1024),

        /*
         * One entry per kind of bot. "variables" says which egg variable receives what: the keys are fixed, the
         * values are the egg's variable names (the defaults match the community generic eggs). A key left null means
         * the egg has no such variable and that feature is switched off for the runtime.
         */
        'runtimes' => [
            'node' => [
                'label' => 'Node.js',
                'egg' => env('JOYTREE_BOTS_NODE_EGG') ? (int) env('JOYTREE_BOTS_NODE_EGG') : null,
                'default_main' => 'index.js',
                'variables' => [
                    'repo' => env('JOYTREE_BOTS_NODE_VAR_REPO', 'GIT_ADDRESS'),
                    'branch' => env('JOYTREE_BOTS_NODE_VAR_BRANCH', 'BRANCH'),
                    'main' => env('JOYTREE_BOTS_NODE_VAR_MAIN', 'JS_FILE'),
                    'auto_update' => env('JOYTREE_BOTS_NODE_VAR_AUTOUPDATE', 'AUTO_UPDATE'),
                    // a single text variable that holds "NAME=value;NAME2=value2" (set to null if the egg has none)
                    'env' => env('JOYTREE_BOTS_NODE_VAR_ENV', 'CUSTOM_ENVIRONMENT_VARIABLES'),
                ],
                'env_separator' => ';',
            ],
            'python' => [
                'label' => 'Python',
                'egg' => env('JOYTREE_BOTS_PYTHON_EGG') ? (int) env('JOYTREE_BOTS_PYTHON_EGG') : null,
                'default_main' => 'main.py',
                'variables' => [
                    'repo' => env('JOYTREE_BOTS_PYTHON_VAR_REPO', 'GIT_ADDRESS'),
                    'branch' => env('JOYTREE_BOTS_PYTHON_VAR_BRANCH', 'BRANCH'),
                    'main' => env('JOYTREE_BOTS_PYTHON_VAR_MAIN', 'PY_FILE'),
                    'auto_update' => env('JOYTREE_BOTS_PYTHON_VAR_AUTOUPDATE', 'AUTO_UPDATE'),
                    'env' => env('JOYTREE_BOTS_PYTHON_VAR_ENV') ?: null,
                ],
                'env_separator' => ';',
            ],
        ],
    ],
];
