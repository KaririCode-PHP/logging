<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

/**
 * Log entry serialization failure.
 *
 * @package KaririCode\Logging\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class FormatterException extends LoggingException
{
    public static function encodingFailed(string $formatterClass, string $reason): self
    {
        return new self("Formatter [{$formatterClass}] encoding failed: {$reason}");
    }
}
