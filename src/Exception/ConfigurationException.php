<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ConfigurationException ────────────────────────────────
// The deployment is wrong: channels, definitions, settings.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports what the application set up wrong: a channel the registry does
 * not hold, a channel name that would not survive in a log line, a logger
 * definition with an unknown handler type, formatter or processor, or a
 * setting out of range. It is thrown while loggers are built, never while
 * they log; an operator fixes it, and retrying never helps.
 *
 * Preconditions: built only through its named constructors; channel names,
 * types and processor names go through quote().
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $audit = $registry->get('audit');
 *     } catch (ConfigurationException $e) {
 *         $message = $e->getMessage(); // [LOG_2910] Channel "audit" is not registered …
 *     }
 *
 * References: ADR-004; Spec V4.3.3 §8.4 (Configuration family). ARFA 1.3
 * P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class ConfigurationException extends ConfigurationBase implements LoggingException
{
    public static function unknownChannel(string $channel): self
    {
        return new self(LogCode::UnknownChannel, 'Channel ' . self::quote($channel) . ' is not registered and the registry has no default logger.');
    }

    public static function invalidChannelName(string $channel): self
    {
        return new self(LogCode::InvalidChannelName, 'Channel name ' . self::quote($channel) . ' must be 1 to 64 letters, digits, ".", "_" or "-", starting with a letter or digit.');
    }

    public static function duplicateChannel(string $channel): self
    {
        return new self(LogCode::DuplicateChannel, 'Channel ' . self::quote($channel) . ' is configured more than once.');
    }

    public static function unknownHandlerType(string $channel, string $type): self
    {
        return new self(LogCode::UnknownHandlerType, 'Channel ' . self::quote($channel) . ': unknown handler type ' . self::quote($type) . '; use stream, rotating, stdout, stderr, socket or null.');
    }

    public static function unknownFormatter(string $channel, string $formatter): self
    {
        return new self(LogCode::UnknownFormatter, 'Channel ' . self::quote($channel) . ': unknown formatter ' . self::quote($formatter) . '; use json, line or logfmt.');
    }

    public static function unknownProcessor(string $channel, string $processor): self
    {
        return new self(LogCode::UnknownProcessor, 'Channel ' . self::quote($channel) . ': unknown processor ' . self::quote($processor) . '; register it with withProcessor().');
    }

    /** $reason says which key is wrong and what it must hold. */
    public static function invalidDefinition(string $channel, string $reason): self
    {
        return new self(LogCode::InvalidDefinition, 'Channel ' . self::quote($channel) . ": {$reason}.");
    }

    /** $component names the class whose setting is wrong; $reason says which setting and why. */
    public static function invalidSetting(string $component, string $reason): self
    {
        return new self(LogCode::InvalidSetting, "Invalid {$component} setting: {$reason}.");
    }
}
