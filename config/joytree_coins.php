<?php

/*
|--------------------------------------------------------------------------
| Joytree coins & public signup
|--------------------------------------------------------------------------
|
| Every account has a coin balance. New accounts that sign up themselves get
| the starting coins; more can be bought or granted by an admin.
*/
return [
    // Let visitors create their own account at /auth/register. Turn it off with JOYTREE_SIGNUP_ENABLED=false.
    'signup_enabled' => env('JOYTREE_SIGNUP_ENABLED', true),

    // Coins a brand-new account starts with.
    'starting_coins' => (int) env('JOYTREE_STARTING_COINS', 10),

    // Accounts created through signup have no real email address. Pterodactyl needs a unique one, so they get
    // "<username>@<this domain>". Nothing is ever sent to it. The ".invalid" TLD can never be registered.
    'placeholder_email_domain' => env('JOYTREE_PLACEHOLDER_EMAIL_DOMAIN', 'users.joytree.invalid'),

    // Usernames nobody can sign up with, so nobody can pose as staff.
    'reserved_usernames' => [
        'admin', 'administrator', 'root', 'support', 'staff', 'joytree', 'system', 'moderator', 'owner', 'help',
    ],

    // Accounts one IP address can create per hour, to slow down free-coin farming. Many phones share one address
    // on mobile networks, so keep this generous.
    'signup_per_hour' => (int) env('JOYTREE_SIGNUPS_PER_HOUR', 10),

    // Servers one account can own at the same time through self-service, so a handful of coins cannot fill a node
    // with tiny servers. Admins can still create more for anyone from the admin area.
    'max_servers_per_user' => (int) env('JOYTREE_MAX_SERVERS_PER_USER', 3),

    // The largest amount an admin can add or remove in a single adjustment.
    'max_adjustment' => 1_000_000,
];
