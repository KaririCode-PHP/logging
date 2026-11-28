<?php

declare(strict_types=1);

namespace KaririCode\Logging\Enum;

/**
 * PSR-3 log levels as PHP 8.4 pure enum.
 *
 * Maps to RFC 5424 syslog severity codes. Pure enum (not backed) per
 * KaririCode Standard — use toPsr3String() for wire serialization and
 * toSeverityCode() for numeric comparison.
 *
 * ## Level Hierarchy (most → least severe)
 *
 * ```
 * Emergency (0) → Alert (1) → Critical (2) → Error (3)
 *   → Warning (4) → Notice (5) → Info (6) → Debug (7)
 * ```
 *
 * ## RFC 5424 Mapping
 *
 * The Syslog Protocol (RFC 5424) defines severity as 0-7 where 0 is
 * the most severe. PSR-3 adopts the same level names but as strings.
 * This enum bridges both representations.
 *
 * ## When to Use Each Level
 *
 * - **Emergency**: System is unusable. Entire service down.
 * - **Alert**: Must be addressed immediately. Database unavailable.
 * - **Critical**: Component failure. Unrecoverable error in subsystem.
 * - **Error**: Runtime error. Caught exception, failed operation.
 * - **Warning**: Unexpected condition that is not an error. Deprecation.
 * - **Notice**: Normal but significant. Successful important operation.
 * - **Info**: Informational. User action, state change, request served.
 * - **Debug**: Detailed diagnostics. Variable values, execution flow.
 *
 * ## References
 *
 * - PSR-3: Logger Interface (https://www.php-fig.org/psr/psr-3/)
 * - RFC 5424: The Syslog Protocol (https://datatracker.ietf.org/doc/html/rfc5424)
 *
 * @package KaririCode\Logging\Enum
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
enum LogLevel
{
    case Emergency;
    case Alert;
    case Critical;
    case Error;
    case Warning;
    case Notice;
    case Info;
    case Debug;

    // ── Serialization ─────────────────────────────────────────────────

    /**
     * RFC 5424 numeric severity (0 = most severe, 7 = least).
     */
    public function toSeverityCode(): int
    {
        return match ($this) {
            self::Emergency => 0,
            self::Alert     => 1,
            self::Critical  => 2,
            self::Error     => 3,
            self::Warning   => 4,
            self::Notice    => 5,
            self::Info      => 6,
            self::Debug     => 7,
        };
    }

    /**
     * PSR-3 lowercase string for structured log output.
     */
    public function toPsr3String(): string
    {
        return match ($this) {
            self::Emergency => 'emergency',
            self::Alert     => 'alert',
            self::Critical  => 'critical',
            self::Error     => 'error',
            self::Warning   => 'warning',
            self::Notice    => 'notice',
            self::Info      => 'info',
            self::Debug     => 'debug',
        };
    }

    // ── Comparison ────────────────────────────────────────────────────

    /**
     * Whether this level is at least as severe as the given minimum.
     *
     * Lower severity codes are more severe, so this checks:
     * $this->toSeverityCode() <= $minimum->toSeverityCode()
     */
    public function isAtLeast(self $minimum): bool
    {
        return $this->toSeverityCode() <= $minimum->toSeverityCode();
    }

    /**
     * Whether this level represents an error condition (Error or above).
     */
    public function isError(): bool
    {
        return $this->toSeverityCode() <= self::Error->toSeverityCode();
    }

    // ── Parsing ───────────────────────────────────────────────────────

    /**
     * Parses a PSR-3 level string (case-insensitive).
     *
     * @throws \ValueError On unknown level string.
     */
    public static function fromPsr3String(string $level): self
    {
        return match (strtolower(trim($level))) {
            'emergency' => self::Emergency,
            'alert'     => self::Alert,
            'critical'  => self::Critical,
            'error'     => self::Error,
            'warning'   => self::Warning,
            'notice'    => self::Notice,
            'info'      => self::Info,
            'debug'     => self::Debug,
            default     => throw new \ValueError(
                "Unknown PSR-3 log level: '{$level}'. "
                . 'Valid levels: emergency, alert, critical, error, warning, notice, info, debug.'
            ),
        };
    }

    /**
     * Parses an RFC 5424 severity code.
     *
     * @throws \ValueError On out-of-range code.
     */
    public static function fromSeverityCode(int $code): self
    {
        return match ($code) {
            0 => self::Emergency,
            1 => self::Alert,
            2 => self::Critical,
            3 => self::Error,
            4 => self::Warning,
            5 => self::Notice,
            6 => self::Info,
            7 => self::Debug,
            default => throw new \ValueError(
                "Unknown RFC 5424 severity code: {$code}. Valid range: 0-7."
            ),
        };
    }
}
