<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

/**
 * Invalid logger configuration.
 *
 * @package KaririCode\Logging\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class ConfigurationException extends LoggingException
{
    public static function unknownChannel(string $channel): self
    {
        return new self("Unknown logging channel: '{$channel}'");
    }

    public static function invalidLevel(string $level): self
    {
        return new self("Invalid log level: '{$level}'");
    }

    public static function missingHandler(string $channel): self
    {
        return new self("Channel '{$channel}' has no handlers configured");
    }
}
