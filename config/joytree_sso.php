<?php

/*
|--------------------------------------------------------------------------
| Continue with Joytree
|--------------------------------------------------------------------------
|
| Lets a visitor who is signed in on the Joytree website sign in here with one click. The panel asks the website
| to confirm who they are (a one-time ticket plus a shared secret), creates the panel account the first time, and
| credits the coins that come with each plan they have paid for on the website.
*/
return [
    // e.g. https://joytree.host - the website that owns accounts and takes the Paystack payments.
    'site_url' => rtrim((string) env('JOYTREE_SSO_SITE_URL', ''), '/'),

    // Must be the same value as SSO_SHARED_SECRET on the website's server. Keep it private.
    'shared_secret' => (string) env('JOYTREE_SSO_SHARED_SECRET', ''),

    // Coins granted for each paid month of a website plan. A plan missing here (or 0) grants nothing.
    'plan_coins' => [
        'starter' => (int) env('JOYTREE_COINS_STARTER', 50),
        'pro' => (int) env('JOYTREE_COINS_PRO', 150),
        'growth' => (int) env('JOYTREE_COINS_GROWTH', 400),
        'scale' => (int) env('JOYTREE_COINS_SCALE', 1000),
    ],
];
