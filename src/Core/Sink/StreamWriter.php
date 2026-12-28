<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sink;

// ── Sink: StreamWriter ───────────────────────────────────────────────
// Writes all of a record to a stream, or tells how much of it went through.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes every byte of a record to an open stream: fwrite() may write
 * part of the data to a socket or a pipe and return the count, so it
 * loops until the record is written, and stops when a write fails or makes
 * no progress (a full disk, a closed peer, a time-out). It returns the
 * bytes written: fewer than the record has mean a broken record, which the
 * sink must not let the next one continue.
 *
 * Preconditions: the stream is open for writing.
 *
 * Thread-safety: stateless.
 *
 * Side effects: writes to the stream.
 *
 * Example:
 *
 *     $complete = StreamWriter::write($stream, $record) === strlen($record);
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
    public static function write(mixed $stream, string $data): int
    {
        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            $bytes = @fwrite($stream, substr($data, $written));

            if ($bytes === false || $bytes === 0) {
                break;
            }

            $written += $bytes;
        }

        return $written;
    }
}
