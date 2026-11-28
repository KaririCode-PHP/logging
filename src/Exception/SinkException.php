<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

/**
 * I/O transport failure.
 *
 * @package KaririCode\Logging\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class SinkException extends LoggingException
{
    public static function openFailed(string $target, string $reason): self
    {
        return new self("Cannot open sink '{$target}': {$reason}");
    }

    public static function writeFailed(string $target, string $reason): self
    {
        return new self("Cannot write to sink '{$target}': {$reason}");
    }
}
