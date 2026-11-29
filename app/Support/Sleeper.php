<?php

declare(strict_types=1);

namespace App\Support;

/** Pauses the current process. Bound in the container so tests can record pauses instead of waiting. */
class Sleeper
{
    public function sleep(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) round($seconds * 1_000_000));
        }
    }
}
