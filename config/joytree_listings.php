<?php

/*
|--------------------------------------------------------------------------
| Joytree community listings
|--------------------------------------------------------------------------
|
| People can publish their own bot or game in the store. By default an admin has to approve each listing before
| anyone else sees it (images and links come from users, so they are reviewed).
*/
return [
    // Show new listings straight away. Leave this off unless you trust everybody who can sign up.
    // Listings made by an administrator are always shown at once.
    'auto_approve' => (bool) env('JOYTREE_LISTINGS_AUTO_APPROVE', false),

    // Listings one person can have at the same time (pending, approved or rejected).
    'max_per_user' => (int) env('JOYTREE_LISTINGS_MAX_PER_USER', 5),

    // Screenshots per listing.
    'max_screenshots' => 6,
];
