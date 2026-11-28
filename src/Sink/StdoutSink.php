<?php

declare(strict_types=1);

namespace KaririCode\Logging\Sink;

use KaririCode\Logging\Contract\Sink;

/**
 * Standard output/error sink — writes to php://stdout or php://stderr.
 *
 * Primary sink for containerized (Docker/Kubernetes) and 12-factor
 * applications where logs are captured by the container runtime.
 *
 * ## Container Best Practices
 *
 * - INFO and below → stdout (container runtime captures as "normal")
 * - WARNING and above → stderr (container runtime captures as "error")
 *
 * @package KaririCode\Logging\Sink
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class StdoutSink implements Sink
{
    /** @var resource */
    private readonly mixed $stream;

    public function __construct(
        private readonly bool $useStderr = false,
    ) {
        $this->stream = $this->useStderr
            ? \STDERR
            : \STDOUT;
    }

    public function write(string $data): bool
    {
        $written = @fwrite($this->stream, $data);

        return false !== $written;
    }

    public function flush(): void
    {
        fflush($this->stream);
    }

    public function close(): void
    {
        // Do not close STDOUT/STDERR — they belong to the process
    }
}
