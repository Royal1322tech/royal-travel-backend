<?php

// Health of the default queue worker. Never emit Redis errors or credentials in Docker health logs.
use Illuminate\Contracts\Console\Kernel;

try {
    require __DIR__.'/../../vendor/autoload.php';
    $app = require __DIR__.'/../../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (config('queue.default') !== 'redis' || config('queue.connections.redis.queue') !== 'default') {
        exit(1);
    }

    // Read-only check of the actual queue Redis connection, including DB and ACL.
    $app->make('queue')->connection('redis')->pendingSize('default');

    $argv1 = explode("\0", file_get_contents('/proc/1/cmdline'));
    exit(in_array('queue:work', $argv1, true) && in_array('--queue=default', $argv1, true)
        && (int) config('queue.connections.redis.retry_after') > 120 ? 0 : 1);
} catch (Throwable) {
    exit(1);
}
