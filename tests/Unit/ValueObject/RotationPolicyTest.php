<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\ValueObject;

use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\ValueObject\RotationPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RotationPolicyTest extends TestCase
{
    #[Test]
    public function defaults(): void
    {
        $policy = new RotationPolicy();

        self::assertSame(30, $policy->maxFiles);
        self::assertSame('Y-m-d', $policy->dateFormat);
        self::assertSame('UTC', $policy->timezone->getName());
        self::assertNull($policy->clock);
    }

    #[Test]
    public function zeroFilesMeansKeepEveryFile(): void
    {
        self::assertSame(0, new RotationPolicy(maxFiles: 0)->maxFiles);
    }

    #[Test]
    public function rejectsANegativeFileCount(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::InvalidSetting->value);
        $this->expectExceptionMessage('maxFiles must be 0 or more');

        new RotationPolicy(maxFiles: -1);
    }

    /** @return iterable<string, array{string}> */
    public static function unusableFormats(): iterable
    {
        yield 'spaces and colons' => ['Y-m-d H:i'];
        yield 'a slash' => ['Y/m/d'];
        yield 'not parsed back' => ['N'];
        yield 'parsed back differently' => ['S'];
        yield 'empty' => [''];
    }

    #[DataProvider('unusableFormats')]
    #[Group('fail-closed')]
    #[Test]
    public function rejectsFormatsThatCannotNameAFileOrBeReadBack(string $format): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('dateFormat must write letters, digits');

        new RotationPolicy(dateFormat: $format);
    }

    #[Test]
    public function nowFollowsTheClockInThePolicyTimeZone(): void
    {
        $policy = new RotationPolicy(
            timezone: new \DateTimeZone('America/Fortaleza'),
            clock: static fn(): \DateTimeImmutable => new \DateTimeImmutable('2026-11-29T01:30:00+00:00'),
        );

        self::assertSame('2026-11-28T22:30:00-03:00', $policy->now()->format(\DATE_ATOM));
    }

    #[Test]
    public function nowReadsTheSystemClockWithoutOne(): void
    {
        $now = new RotationPolicy()->now();

        self::assertSame('UTC', $now->getTimezone()->getName());
        self::assertLessThan(5, abs($now->getTimestamp() - time()));
    }

    #[Test]
    public function parseReadsOnlyWhatTheFormatWrites(): void
    {
        $policy = new RotationPolicy(dateFormat: 'Ymd');

        self::assertSame('2026-11-28 00:00:00', $policy->parse('20261128')?->format('Y-m-d H:i:s'));
        self::assertNull($policy->parse('2026-11-28'));
        self::assertNull($policy->parse('20261128x'));
        self::assertNull($policy->parse('20261332'), 'month 13 rolls over, so it does not read back');
    }
}
