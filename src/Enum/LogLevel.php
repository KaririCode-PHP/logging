<?php

declare(strict_types=1);

namespace KaririCode\Logging\Enum;

use KaririCode\Logging\Exception\InvalidLevelException;

// ── Enum: LogLevel ───────────────────────────────────────────────────
// The eight severities of RFC 5424, named as in PSR-3.
// ─────────────────────────────────────────────────────────────────────

/**
 * Orders log entries by severity: the eight levels of RFC 5424 §6.2.1,
 * from Emergency (0) to Debug (7), with the lowercase names PSR-3 uses.
 * "At least" compares severity, so Error is at least Warning. A pure enum
 * (ARFA 1.3 E-003): the PSR-3 name and the RFC 5424 code are methods, not
 * a backing value.
 *
 * Preconditions: fromPsr3String() takes a PSR-3 name in any case and
 * fromSeverityCode() a code from 0 to 7; anything else throws
 * InvalidLevelException, the Psr\Log\InvalidArgumentException PSR-3 asks
 * for.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Enum\LogLevel;
 *
 * $level = LogLevel::fromPsr3String('warning');
 *
 * assert($level->isAtLeast(LogLevel::Notice) && !$level->isError());
 * assert($level->toSeverityCode() === 4);
 * ```
 *
 * References: RFC 5424 §6.2.1; PSR-3 §1.1; ADR-001.
 *
 * @see https://www.rfc-editor.org/rfc/rfc5424#section-6.2.1
 *
 * @api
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

    public static function fromPsr3String(string $level): self
    {
        $name = trim($level);

        foreach (self::cases() as $case) {
            if (strcasecmp($case->name, $name) === 0) {
                return $case;
            }
        }

        throw InvalidLevelException::levelUnknown();
    }

    public static function fromSeverityCode(int $code): self
    {
        foreach (self::cases() as $case) {
            if ($case->toSeverityCode() === $code) {
                return $case;
            }
        }

        throw InvalidLevelException::severityUnknown();
    }

    /** The RFC 5424 code: 0 for Emergency to 7 for Debug. */
    public function toSeverityCode(): int
    {
        return match ($this) {
            self::Emergency => 0,
            self::Alert => 1,
            self::Critical => 2,
            self::Error => 3,
            self::Warning => 4,
            self::Notice => 5,
            self::Info => 6,
            self::Debug => 7,
        };
    }

    /** The PSR-3 name: "emergency" to "debug". */
    public function toPsr3String(): string
    {
        return strtolower($this->name);
    }

    /** True when this level is as severe as $minimum or more. */
    public function isAtLeast(self $minimum): bool
    {
        return $this->toSeverityCode() <= $minimum->toSeverityCode();
    }

    /** True for Error and the levels above it. */
    public function isError(): bool
    {
        return $this->isAtLeast(self::Error);
    }
}
