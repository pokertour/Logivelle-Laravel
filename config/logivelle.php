<?php

$streams = [];
foreach (['app', 'security', 'schedule'] as $name) {
    $suffix = strtoupper($name);
    $streams[$name] = [
        'key' => env('LOGIVELLE_KEY_'.$suffix),
        'mode' => env('LOGIVELLE_MODE_'.$suffix, 'standard'),
        'dir' => env('LOGIVELLE_DIR_'.$suffix),
    ];
}

return [
    'enabled' => env('LOGIVELLE_ENABLED', true),
    'url' => env('LOGIVELLE_URL'),
    'streams' => $streams,
    'channels' => ['security' => 'security', 'schedule' => 'schedule'],
    'default_stream' => 'app',
    'release' => env('LOGIVELLE_RELEASE'),
    'queue' => env('LOGIVELLE_QUEUE'),
    'batch' => (int) env('LOGIVELLE_BATCH', 1),
    'slow_ms' => (int) env('LOGIVELLE_SLOW_MS', 0),
    'repeats' => (int) env('LOGIVELLE_SQL_REPEATS', 0),
    'failures' => env('LOGIVELLE_FAILURES', false),
    'propagate' => env('LOGIVELLE_PROPAGATE', false),
    'hosts' => array_filter(array_map('trim', explode(',', (string) env('LOGIVELLE_HOSTS', '')))),
    'mask' => [],
    'timeout_ms' => (int) env('LOGIVELLE_TIMEOUT_MS', 1500),
    'buffer' => env('LOGIVELLE_BUFFER'),
];
