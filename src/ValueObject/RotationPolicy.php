<?php

declare(strict_types=1);

namespace KaririCode\Logging\ValueObject;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use KaririCode\Logging\Exception\ConfigurationException;

// ── Value: RotationPolicy ────────────────────────────────────────────
// When RotatingFileHandler starts a file and how many it keeps.
// ─────────────────────────────────────────────────────────────────────

/**
 * Tells RotatingFileHandler when to start a new file and which old files
 * to delete: one file per value of `dateFormat` in `timezone` (one per day
 * by default), at most `maxFiles` of them (0 keeps every file). The
 * format must survive a round trip through DateTimeImmutable, so the
 * handler can read the date back from a file name and delete only files
 * named as it names them, oldest first, whoever wrote them.
 *
 * Preconditions: `maxFiles` is 0 or more; `dateFormat` writes only
 * letters, digits, ".", "_" and "-" and parses back to the same text;
 * `clock`, when given, returns the current time (tests pass a fixed one).
 * ConfigurationException otherwise.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\ValueObject\RotationPolicy;
 *
 * $policy = new RotationPolicy(
 *     maxFiles: 14,
 *     clock: static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-28 23:30:00 UTC'),
 * );
 *
 * assert($policy->now()->format($policy->dateFormat) === '2026-11-28');
 * assert($policy->parse('2026-13-01') === null);
 * ```
 *
 * References: ADR-005; ARFA 1.3 P2 (immutable values).
 *
 * @see https://www.php.net/manual/en/datetime.format.php
 *
 * @api
 */
final readonly class RotationPolicy
{
    private const string SAFE_NAME = '/\A[0-9A-Za-z._-]+\z/';

    /** @param (Closure(): DateTimeImmutable)|null $clock */
    public function __construct(
        public int $maxFiles = 30,
        public string $dateFormat = 'Y-m-d',
        public DateTimeZone $timezone = new DateTimeZone('UTC'),
        public ?Closure $clock = null,
    ) {
        if ($maxFiles < 0) {
            throw ConfigurationException::rotationMaxFilesNegative();
        }

        $sample = new DateTimeImmutable('2026-11-28 13:14:15', $timezone);
        $text = $sample->format($dateFormat);

        if (preg_match(self::SAFE_NAME, $text) !== 1 || $this->parse($text)?->format($dateFormat) !== $text) {
            throw ConfigurationException::rotationDateFormatInvalid();
        }
    }

    /** The current time in the policy's time zone. */
    public function now(): DateTimeImmutable
    {
        $now = $this->clock === null ? new DateTimeImmutable('now') : ($this->clock)();

        return $now->setTimezone($this->timezone);
    }

    /** The date a file-name part stands for, or null when it is not one this policy writes. */
    public function parse(string $text): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(format: '!' . $this->dateFormat, datetime: $text, timezone: $this->timezone);

        return $date !== false && $date->format($this->dateFormat) === $text ? $date : null;
    }
}
