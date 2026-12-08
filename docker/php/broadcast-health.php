<?php

// Executed inside the release image. Never emit Redis errors or credentials in Docker health logs.
use Illuminate\Contracts\Console\Kernel;

try {
    require __DIR__.'/../../vendor/autoload.php';
    $app = require __DIR__.'/../../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $mode = $argv[1] ?? '';
    $cfg = config('broadcasting.connections.reverb');
    $configured = config('broadcasting.default') === 'reverb'
        && config('queue.default') === 'redis'
        && config('queue.connections.redis.queue') !== 'broadcasts'
        && filled($cfg['app_id']) && filled($cfg['secret']) && filled($cfg['key'])
        && $cfg['options']['host'] === 'reverb'
        && (int) $cfg['options']['port'] === 8080
        && $cfg['options']['scheme'] === 'http';

    if (! $configured) {
        exit(1);
    }

    if ($mode === 'config' || $mode === 'worker') {
        // Read-only check of the actual queue Redis connection, including DB and ACL.
        $app->make('queue')->connection('redis')->pendingSize('broadcasts');
        if ($mode === 'config') {
            $app->make('cache')->get('laravel:reverb:restart');
            exit(0);
        }

        $argv1 = explode("\0", file_get_contents('/proc/1/cmdline'));
        exit(in_array('queue:work', $argv1, true) && in_array('--queue=broadcasts', $argv1, true)
            && (int) config('queue.connections.redis.retry_after') > 30 ? 0 : 1);
    }

    exit(1);
} catch (Throwable) {
    exit(1);
}
