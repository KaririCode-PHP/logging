<?php

declare(strict_types=1);

namespace KaririCode\Logging\Sink;

use KaririCode\Logging\Contract\Sink;

/**
 * Null sink — discards all data.
 *
 * Use for benchmarks (measuring pipeline overhead without I/O),
 * tests (verifying handler behavior without side effects), and
 * disabling logging in specific channels.
 *
 * @package KaririCode\Logging\Sink
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class NullSink implements Sink
{
    public function write(string $data): bool
    {
        return true;
    }

    public function flush(): void
    {
    }

    public function close(): void
    {
    }
}
