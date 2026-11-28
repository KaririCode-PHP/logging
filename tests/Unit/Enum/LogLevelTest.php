<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Enum;

use KaririCode\Logging\Enum\LogLevel;
use PHPUnit\Framework\TestCase;

final class LogLevelTest extends TestCase
{
    // ── Severity Codes ────────────────────────────────────────────────

    public function testSeverityCodesMatchRfc5424(): void
    {
        $expected = [
            LogLevel::Emergency => 0,
            LogLevel::Alert     => 1,
            LogLevel::Critical  => 2,
            LogLevel::Error     => 3,
            LogLevel::Warning   => 4,
            LogLevel::Notice    => 5,
            LogLevel::Info      => 6,
            LogLevel::Debug     => 7,
        ];

        foreach ($expected as $level => $code) {
            self::assertSame($code, $level->toSeverityCode(), $level->name);
        }
    }

    // ── PSR-3 Strings ─────────────────────────────────────────────────

    public function testPsr3StringsAreLowercase(): void
    {
        $expected = [
            LogLevel::Emergency => 'emergency',
            LogLevel::Alert     => 'alert',
            LogLevel::Critical  => 'critical',
            LogLevel::Error     => 'error',
            LogLevel::Warning   => 'warning',
            LogLevel::Notice    => 'notice',
            LogLevel::Info      => 'info',
            LogLevel::Debug     => 'debug',
        ];

        foreach ($expected as $level => $string) {
            self::assertSame($string, $level->toPsr3String(), $level->name);
        }
    }

    // ── isAtLeast ─────────────────────────────────────────────────────

    public function testIsAtLeastReturnsTrueForEqualLevel(): void
    {
        self::assertTrue(LogLevel::Error->isAtLeast(LogLevel::Error));
    }

    public function testIsAtLeastReturnsTrueForMoreSevere(): void
    {
        self::assertTrue(LogLevel::Emergency->isAtLeast(LogLevel::Error));
    }

    public function testIsAtLeastReturnsFalseForLessSevere(): void
    {
        self::assertFalse(LogLevel::Debug->isAtLeast(LogLevel::Error));
    }

    // ── isError ───────────────────────────────────────────────────────

    public function testIsErrorForErrorLevels(): void
    {
        self::assertTrue(LogLevel::Emergency->isError());
        self::assertTrue(LogLevel::Alert->isError());
        self::assertTrue(LogLevel::Critical->isError());
        self::assertTrue(LogLevel::Error->isError());
    }

    public function testIsErrorReturnsFalseForNonErrors(): void
    {
        self::assertFalse(LogLevel::Warning->isError());
        self::assertFalse(LogLevel::Notice->isError());
        self::assertFalse(LogLevel::Info->isError());
        self::assertFalse(LogLevel::Debug->isError());
    }

    // ── fromPsr3String ────────────────────────────────────────────────

    public function testFromPsr3StringRoundTrips(): void
    {
        foreach (LogLevel::cases() as $level) {
            self::assertSame($level, LogLevel::fromPsr3String($level->toPsr3String()));
        }
    }

    public function testFromPsr3StringIsCaseInsensitive(): void
    {
        self::assertSame(LogLevel::Error, LogLevel::fromPsr3String('ERROR'));
        self::assertSame(LogLevel::Info, LogLevel::fromPsr3String('  Info  '));
    }

    public function testFromPsr3StringThrowsOnUnknown(): void
    {
        $this->expectException(\ValueError::class);
        LogLevel::fromPsr3String('fatal');
    }

    // ── fromSeverityCode ──────────────────────────────────────────────

    public function testFromSeverityCodeRoundTrips(): void
    {
        foreach (LogLevel::cases() as $level) {
            self::assertSame($level, LogLevel::fromSeverityCode($level->toSeverityCode()));
        }
    }

    public function testFromSeverityCodeThrowsOnInvalid(): void
    {
        $this->expectException(\ValueError::class);
        LogLevel::fromSeverityCode(99);
    }

    // ── Enum Completeness ─────────────────────────────────────────────

    public function testExactlyEightCases(): void
    {
        self::assertCount(8, LogLevel::cases());
    }
}
