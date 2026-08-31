<?php

return [
    'enabled' => (bool) env('WEB_PUSH_ENABLED', false),
    'subject' => env('WEB_PUSH_SUBJECT', 'mailto:admin@example.com'),
    'public_key' => env('WEB_PUSH_PUBLIC_KEY'),
    'private_key' => env('WEB_PUSH_PRIVATE_KEY'),
];
