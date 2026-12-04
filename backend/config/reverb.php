<?php

// Use the package defaults for protocol limits; configure the local boundary explicitly.
$config = require base_path('vendor/laravel/reverb/config/reverb.php');
$config['servers']['reverb']['host'] = env('REVERB_SERVER_HOST', '127.0.0.1');
$config['servers']['reverb']['scaling']['enabled'] = false;
$host = parse_url(env('FRONTEND_URL', 'http://127.0.0.1:5173'), PHP_URL_HOST);
$config['apps']['apps'][0]['allowed_origins'] = is_string($host) && ! str_contains($host, '*') ? [$host] : [];
$config['apps']['apps'][0]['accept_client_events_from'] = 'none';
$application = $config['apps']['apps'][0];
if (blank($application['key']) || blank($application['secret']) || blank($application['app_id'])) {
    $config['apps']['apps'] = [];
}

return $config;
