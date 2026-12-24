<?php

// Error pages (resources/views/errors/minimal.blade.php), by HTTP status.
return [
    'home' => 'Home page',
    'products' => 'Our products',

    '403' => ['title' => 'This page is not open to you', 'text' => 'Your account does not have permission to open it.'],
    '404' => ['title' => 'We could not find this page', 'text' => 'Its address may have changed, or the link has a mistake.'],
    '419' => ['title' => 'This page has expired', 'text' => 'It was open for a long time. Go back, refresh it and try again.'],
    '429' => ['title' => 'Too many attempts', 'text' => 'Wait a minute, then try again.'],
    '500' => ['title' => 'Something went wrong on our side', 'text' => 'The problem is ours, not yours. Try again in a little while.'],
    '503' => ['title' => 'We are updating the site', 'text' => 'We will be back in a few minutes.'],
    'other' => ['title' => 'The page could not be opened', 'text' => 'Try again in a little while.'],
];
