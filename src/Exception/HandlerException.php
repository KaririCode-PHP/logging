<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

/**
 * Handler I/O or processing failure.
 *
 * @package KaririCode\Logging\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class HandlerException extends LoggingException
{
    public static function writeFailed(string $handlerClass, string $reason): self
    {
        return new self("Handler [{$handlerClass}] write failed: {$reason}");
    }

    public static function closeFailed(string $handlerClass, string $reason): self
    {
        return new self("Handler [{$handlerClass}] close failed: {$reason}");
    }
}
