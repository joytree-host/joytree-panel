<?php

/*
|--------------------------------------------------------------------------
| Joytree plugin & modpack store
|--------------------------------------------------------------------------
|
| Browse Modrinth and SpigotMC (through the community Spiget mirror) from the
| server page and install with one click. Nothing here needs an API key.
*/
return [
    // Turn the whole store off with JOYTREE_STORE_ENABLED=false.
    'enabled' => env('JOYTREE_STORE_ENABLED', true),

    // Modrinth asks every integration to identify itself with a descriptive user agent.
    'user_agent' => env('JOYTREE_STORE_USER_AGENT', 'joytree-host/joytree-panel (https://joytree.site)'),

    'modrinth_api' => 'https://api.modrinth.com/v2',
    'spiget_api' => 'https://api.spiget.org/v2',

    // Seconds search results and version lists are cached for, to stay friendly to the APIs.
    'cache_ttl' => (int) env('JOYTREE_STORE_CACHE_TTL', 300),
    'http_timeout' => (int) env('JOYTREE_STORE_HTTP_TIMEOUT', 10),
    'page_size' => 20,

    // The only hosts the panel will ever tell a node to download from.
    'download_hosts' => ['cdn.modrinth.com', 'api.spiget.org'],

    // A single plugin/mod jar larger than this (bytes) is refused.
    'max_file_bytes' => 250 * 1024 * 1024,

    'modpack' => [
        // Hosts modrinth.index.json may point at (this is the list the .mrpack format allows).
        'download_hosts' => ['cdn.modrinth.com', 'github.com', 'raw.githubusercontent.com', 'gitlab.com'],
        // Folders a pack may write into on the server; anything else in the pack is skipped.
        'allowed_roots' => ['mods', 'config', 'defaultconfigs', 'kubejs', 'scripts', 'datapacks', 'resourcepacks', 'plugins'],
        'max_files' => 1500,
        'max_pack_bytes' => 300 * 1024 * 1024,
        'max_override_file_bytes' => 25 * 1024 * 1024,
        'max_override_total_bytes' => 150 * 1024 * 1024,
        'pull_retries' => 3,
    ],
];
