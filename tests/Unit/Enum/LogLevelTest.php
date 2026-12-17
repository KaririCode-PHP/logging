<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Enum;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\InvalidLevelException;
use KaririCode\Logging\Exception\LogCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel as PsrLevel;

final class LogLevelTest extends TestCase
{
    #[Test]
    public function severityCodesFollowRfc5424(): void
    {
        $codes = [];

        foreach (LogLevel::cases() as $level) {
            $codes[$level->name] = $level->toSeverityCode();
        }

        self::assertSame(['Emergency' => 0, 'Alert' => 1, 'Critical' => 2, 'Error' => 3, 'Warning' => 4, 'Notice' => 5, 'Info' => 6, 'Debug' => 7], $codes);
    }

    #[Test]
    public function namesAreThoseOfPsr3(): void
    {
        self::assertSame(
            [PsrLevel::EMERGENCY, PsrLevel::ALERT, PsrLevel::CRITICAL, PsrLevel::ERROR, PsrLevel::WARNING, PsrLevel::NOTICE, PsrLevel::INFO, PsrLevel::DEBUG],
            array_map(static fn(LogLevel $level): string => $level->toPsr3String(), LogLevel::cases()),
        );
    }

    #[Test]
    public function namesAreReadInAnyCaseAndWithoutSurroundingSpace(): void
    {
        self::assertSame(LogLevel::Warning, LogLevel::fromPsr3String('WARNING'));
        self::assertSame(LogLevel::Info, LogLevel::fromPsr3String(' info '));
        self::assertSame(LogLevel::Emergency, LogLevel::fromPsr3String('Emergency'));

        foreach (LogLevel::cases() as $level) {
            self::assertSame($level, LogLevel::fromPsr3String($level->toPsr3String()));
        }
    }

    #[Test]
    public function anUnknownNameThrowsThePsr3Exception(): void
    {
        try {
            LogLevel::fromPsr3String('verbose');
            self::fail('expected InvalidLevelException');
        } catch (InvalidArgumentException $e) {
            self::assertInstanceOf(InvalidLevelException::class, $e);
            self::assertSame(LogCode::UnknownLevel, $e->errorCode);
            // The rejected level stays out of the message (E-047; ADR-008).
            self::assertSame('[LOG_2901] Unknown log level; use one of the eight PSR-3 levels.', $e->getMessage());
        }
    }

    #[Test]
    public function severityCodesRoundTrip(): void
    {
        foreach (LogLevel::cases() as $level) {
            self::assertSame($level, LogLevel::fromSeverityCode($level->toSeverityCode()));
        }
    }

    #[Test]
    public function codesOutsideZeroToSevenAreRejected(): void
    {
        foreach ([-1, 8] as $code) {
            try {
                LogLevel::fromSeverityCode($code);
                self::fail("expected InvalidLevelException for {$code}");
            } catch (InvalidLevelException $e) {
                self::assertSame(LogCode::UnknownSeverity, $e->errorCode);
                self::assertSame('[LOG_2902] Unknown RFC 5424 severity; use 0 to 7.', $e->getMessage());
            }
        }
    }

    #[Test]
    public function atLeastComparesSeverity(): void
    {
        self::assertTrue(LogLevel::Error->isAtLeast(LogLevel::Warning));
        self::assertTrue(LogLevel::Error->isAtLeast(LogLevel::Error));
        self::assertFalse(LogLevel::Warning->isAtLeast(LogLevel::Error));
        self::assertTrue(LogLevel::Emergency->isAtLeast(LogLevel::Debug));
        self::assertFalse(LogLevel::Debug->isAtLeast(LogLevel::Info));
    }

    #[Test]
    public function errorsAreErrorAndTheLevelsAboveIt(): void
    {
        $errors = array_filter(LogLevel::cases(), static fn(LogLevel $level): bool => $level->isError());

        self::assertSame([LogLevel::Emergency, LogLevel::Alert, LogLevel::Critical, LogLevel::Error], array_values($errors));
    }
}
