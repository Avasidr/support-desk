<?php

return [
    'frontend' => env('FRONTEND_URL', 'http://127.0.0.1:5173'),
    'mail' => env('TICKET_MAIL_ENABLED', false),
    'realtime' => env('BROADCAST_CONNECTION', 'null') === 'reverb',
];
