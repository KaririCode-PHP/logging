<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

use KaririCode\Contract\Exception\Validation;
use KaririCode\Exception\CarriesErrorCode;
use Psr\Log\InvalidArgumentException;

// ── Exception: InvalidLevelException ─────────────────────────────────
// A level that is not one of the eight PSR-3 levels.
// ─────────────────────────────────────────────────────────────────────

/**
 * Rejects a log level the package does not know: a name that is not one
 * of the eight PSR-3 levels, an RFC 5424 severity outside 0–7, or a value
 * of another type (Monolog's integer levels, for instance). PSR-3 asks a
 * logger to throw Psr\Log\InvalidArgumentException for an unknown level,
 * so the class extends it and carries its code through CarriesErrorCode
 * instead of extending a kariricode/exception base (ADR-004).
 *
 * Preconditions: built only through its named constructors; the rejected
 * name goes through quote(), so it cannot break the line it is logged on.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $logger->log('verbose', 'Starting');
 *     } catch (InvalidLevelException $e) {
 *         $message = $e->getMessage(); // [LOG_2901] Unknown log level "verbose"; …
 *     }
 *
 * References: PSR-3 §1.1 and §1.4; RFC 5424 §6.2.1; ADR-004; Spec V4.3.3
 * §8.4 (Validation family).
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final class InvalidLevelException extends InvalidArgumentException implements Validation, LoggingException
{
    use CarriesErrorCode;

    public static function unknownLevel(string $level): self
    {
        return new self(LogCode::UnknownLevel, 'Unknown log level ' . self::quote($level) . '; use one of the eight PSR-3 levels.');
    }

    public static function unknownSeverity(int $severity): self
    {
        return new self(LogCode::UnknownSeverity, "Unknown RFC 5424 severity {$severity}; use 0 to 7.");
    }

    /** $type is the debug type of the rejected value, from get_debug_type(). */
    public static function unsupportedType(string $type): self
    {
        return new self(LogCode::UnsupportedLevelType, 'A log level must be a PSR-3 level name or a LogLevel, not ' . self::quote($type) . '.');
    }
}
