<?php

declare(strict_types=1);

namespace KaririCode\Logging\Sink;

use KaririCode\Logging\Contract\Sink;
use KaririCode\Logging\Exception\SinkException;

/**
 * Stream-based sink — writes log data via fopen/fwrite.
 *
 * Supports any PHP stream wrapper: local files, php://memory,
 * php://temp, compress.zlib://, etc.
 *
 * ## File Locking
 *
 * When writing to local files, uses LOCK_EX to prevent concurrent
 * write corruption in multi-process environments. Locking can be
 * disabled for non-file streams.
 *
 * ## Lazy Initialization
 *
 * The file handle is opened on first write(), not at construction.
 * This avoids unnecessary I/O when loggers are bootstrapped but
 * never used (e.g., debug channel in production).
 *
 * @package KaririCode\Logging\Sink
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class StreamSink implements Sink
{
    /** @var resource|null */
    private mixed $handle = null;

    private int $errorCount = 0;

    public function __construct(
        private readonly string $path,
        private readonly bool $useLocking = true,
        private readonly ?int $directoryPermissions = 0o755,
        private readonly string $mode = 'a',
    ) {
    }

    public function write(string $data): bool
    {
        $handle = $this->acquireHandle();
        if (null === $handle) {
            return false;
        }

        try {
            if ($this->useLocking) {
                flock($handle, LOCK_EX);
            }

            $written = fwrite($handle, $data);

            if ($this->useLocking) {
                flock($handle, LOCK_UN);
            }

            if (false === $written) {
                ++$this->errorCount;

                return false;
            }

            return true;
        } catch (\Throwable) {
            ++$this->errorCount;

            return false;
        }
    }

    public function flush(): void
    {
        if (null !== $this->handle && is_resource($this->handle)) {
            fflush($this->handle);
        }
    }

    public function close(): void
    {
        if (null !== $this->handle && is_resource($this->handle)) {
            $this->flush();
            fclose($this->handle);
            $this->handle = null;
        }
    }

    public function getErrorCount(): int
    {
        return $this->errorCount;
    }

    // ── Handle Management ─────────────────────────────────────────────

    /** @return resource|null */
    private function acquireHandle(): mixed
    {
        if (null !== $this->handle && is_resource($this->handle)) {
            return $this->handle;
        }

        $this->ensureDirectoryExists();

        $handle = @fopen($this->path, $this->mode);
        if (false === $handle) {
            ++$this->errorCount;

            return null;
        }

        $this->handle = $handle;

        return $this->handle;
    }

    private function ensureDirectoryExists(): void
    {
        if (null === $this->directoryPermissions) {
            return;
        }

        $directory = dirname($this->path);
        if ('' === $directory || is_dir($directory)) {
            return;
        }

        @mkdir($directory, $this->directoryPermissions, recursive: true);
    }
}
