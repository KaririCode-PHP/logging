<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sink;

use KaririCode\Logging\Contract\Sink;
use KaririCode\Logging\Exception\ConfigurationException;

// ── Sink: StreamSink ─────────────────────────────────────────────────
// A file or stream wrapper, opened lazily, written under a lock.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes records to a file or any writable stream wrapper (`php://stderr`,
 * `php://memory`). It opens the stream on the first write, creates the
 * directory of a plain file path when `directoryPermissions` is set, and
 * holds an exclusive lock while it writes when `useLocking` is on, so the
 * records of several processes appending to one file do not interleave. A
 * failure to open or write returns false and adds to failures(). When a
 * record is written in part (a full disk), the next one starts with a line
 * break, so the broken record does not spoil it.
 *
 * Preconditions: `path` is not empty; `mode` is a writing mode: a, w, c
 * or x, with an optional b. ConfigurationException otherwise.
 *
 * Thread-safety: holds one stream; one instance per process or worker.
 *
 * Side effects: creates directories; opens, locks and writes the file.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Sink\StreamSink;
 *
 * $file = tempnam(sys_get_temp_dir(), 'log');
 * $sink = new StreamSink($file);
 *
 * assert($sink->write("one record\n"));
 * $sink->close();
 *
 * assert(file_get_contents($file) === "one record\n" && $sink->failures() === 0);
 * unlink($file);
 * ```
 *
 * References: ADR-002; PHP manual, flock() and fopen() modes.
 *
 * @see https://www.php.net/manual/en/function.flock.php
 *
 * @api
 */
final class StreamSink implements Sink
{
    private const array MODES = ['a', 'ab', 'w', 'wb', 'c', 'cb', 'x', 'xb'];

    /** @var resource|null */
    private mixed $handle = null;

    private int $failures = 0;

    /** Whether the last record reached the file in part: the next one must start with a line break. */
    private bool $broken = false;

    public function __construct(
        private readonly string $path,
        private readonly bool $useLocking = true,
        private readonly ?int $directoryPermissions = 0o755,
        private readonly string $mode = 'a',
    ) {
        if ($path === '') {
            throw ConfigurationException::streamPathEmpty();
        }

        if (!in_array(needle: $mode, haystack: self::MODES, strict: true)) {
            throw ConfigurationException::streamModeInvalid();
        }
    }

    #[\Override]
    public function write(string $data): bool
    {
        $handle = $this->open();

        if ($handle === null) {
            ++$this->failures;

            return false;
        }

        $locked = $this->useLocking && flock($handle, LOCK_EX);
        $record = $this->broken ? "\n" . $data : $data;
        $bytes = StreamWriter::write($handle, $record);
        $written = $bytes === strlen($record);

        if ($bytes > 0) {
            $this->broken = !$written && $record[$bytes - 1] !== "\n";
        }

        if ($locked) {
            flock($handle, LOCK_UN);
        }

        if (!$written) {
            ++$this->failures;
        }

        return $written;
    }

    #[\Override]
    public function flush(): void
    {
        if ($this->handle !== null) {
            fflush($this->handle);
        }
    }

    #[\Override]
    public function close(): void
    {
        $handle = $this->handle;
        $this->handle = null;

        if ($handle !== null) {
            fflush($handle);
            fclose($handle);
        }
    }

    /** Writes that failed since the sink was built, opening failures included. */
    public function failures(): int
    {
        return $this->failures;
    }

    /** @return resource|null */
    private function open(): mixed
    {
        if ($this->handle !== null) {
            return $this->handle;
        }

        $this->createDirectory();
        $handle = @fopen($this->path, $this->mode);
        $this->handle = $handle === false ? null : $handle;

        return $this->handle;
    }

    private function createDirectory(): void
    {
        $directory = dirname($this->path);

        if ($this->directoryPermissions === null || str_contains($this->path, '://') || is_dir($directory)) {
            return;
        }

        @mkdir(directory: $directory, permissions: $this->directoryPermissions, recursive: true);
    }
}
