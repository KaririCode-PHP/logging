<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sink;

// ── Sink: StreamWriter ───────────────────────────────────────────────
// Writes all of a record to a stream, or reports that it could not.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes every byte of a record to an open stream: fwrite() may write
 * part of the data to a socket or a pipe and return the count, so the
 * sinks loop until the record is written, and report false when a write
 * fails or makes no progress (a full disk, a closed peer, a time-out),
 * instead of leaving half a record that the next one would continue.
 *
 * Preconditions: the stream is open for writing.
 *
 * Thread-safety: stateless.
 *
 * Side effects: writes to the stream.
 *
 * Example:
 *
 *     $complete = StreamWriter::writeAll($stream, "one record\n");
 *
 * References: ADR-002; PHP manual, fwrite() (partial writes on network streams).
 *
 * @internal shared by the sinks of this package
 *
 * @see https://www.php.net/manual/en/function.fwrite.php
 */
final readonly class StreamWriter
{
    /** @param resource $stream */
    public static function writeAll(mixed $stream, string $data): bool
    {
        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            $bytes = @fwrite($stream, substr($data, $written));

            if ($bytes === false || $bytes === 0) {
                return false;
            }

            $written += $bytes;
        }

        return true;
    }
}
