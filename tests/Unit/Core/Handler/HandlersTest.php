<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Handler;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Formatter\LineFormatter;
use KaririCode\Logging\Core\Handler\FallbackHandler;
use KaririCode\Logging\Core\Handler\FilterHandler;
use KaririCode\Logging\Core\Handler\NullHandler;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use KaririCode\Logging\Tests\Unit\Double\RecordingSink;
use PHPUnit\Framework\TestCase;

final class HandlersTest extends TestCase
{
    public function testStreamHandlerFormatsAndWritesWhatItWants(): void
    {
        $sink = new RecordingSink();
        $handler = new StreamHandler(sink: $sink, formatter: new LineFormatter(), minimumLevel: LogLevel::Warning);

        self::assertTrue($handler->handle(Entries::at(level: LogLevel::Error)));
        self::assertFalse($handler->handle(Entries::at(level: LogLevel::Info)));
        self::assertTrue($handler->isHandling(Entries::at(level: LogLevel::Warning)));
        self::assertFalse($handler->isHandling(Entries::at(level: LogLevel::Notice)));
        self::assertSame(['[2026-11-28T13:14:15.123+00:00] app.ERROR: Paid' . "\n"], $sink->writes);
    }

    public function testStreamHandlerReportsTheSinkResultAndWritesJsonByDefault(): void
    {
        $failing = new RecordingSink(result: false);

        self::assertFalse(new StreamHandler(sink: $failing)->handle(Entries::at(level: LogLevel::Debug)));
        self::assertStringStartsWith('{"timestamp":', $failing->writes[0]);
    }

    public function testStreamHandlerCloseFlushesAndClosesTheSink(): void
    {
        $sink = new RecordingSink();
        new StreamHandler(sink: $sink)->close();

        self::assertSame(1, $sink->flushes);
        self::assertSame(1, $sink->closes);
    }

    public function testFilterHandlerPassesOnlyItsBand(): void
    {
        $inner = new RecordingHandler();
        $filter = new FilterHandler(inner: $inner, minimumLevel: LogLevel::Info, maximumLevel: LogLevel::Warning);

        foreach (LogLevel::cases() as $level) {
            $filter->handle(Entries::at(level: $level, message: $level->name));
        }

        self::assertSame(['Warning', 'Notice', 'Info'], $inner->messages());
        self::assertFalse($filter->isHandling(Entries::at(level: LogLevel::Error)));
        self::assertTrue($filter->isHandling(Entries::at(level: LogLevel::Warning)));
    }

    public function testFilterHandlerWithoutAMaximumPassesEverythingAboveTheMinimum(): void
    {
        $inner = new RecordingHandler();
        $filter = new FilterHandler(inner: $inner, minimumLevel: LogLevel::Error);

        foreach (LogLevel::cases() as $level) {
            $filter->handle(Entries::at(level: $level, message: $level->name));
        }

        self::assertSame(['Emergency', 'Alert', 'Critical', 'Error'], $inner->messages());
        self::assertTrue(new FilterHandler(inner: $inner)->isHandling(Entries::at(level: LogLevel::Debug)));
    }

    public function testFilterHandlerAsksTheInnerHandlerAndReturnsItsResult(): void
    {
        $picky = new RecordingHandler(minimumLevel: LogLevel::Error);
        $failing = new RecordingHandler(result: false);

        self::assertFalse(new FilterHandler(inner: $picky)->isHandling(Entries::at(level: LogLevel::Info)));
        self::assertFalse(new FilterHandler(inner: $picky)->handle(Entries::at(level: LogLevel::Info)));
        self::assertSame([], $picky->entries);
        self::assertFalse(new FilterHandler(inner: $failing)->handle(Entries::at()));
        self::assertCount(1, $failing->entries);
    }

    public function testFilterHandlerAcceptsASingleLevelBandAndRejectsAnEmptyOne(): void
    {
        $inner = new RecordingHandler();
        $single = new FilterHandler(inner: $inner, minimumLevel: LogLevel::Notice, maximumLevel: LogLevel::Notice);

        self::assertTrue($single->isHandling(Entries::at(level: LogLevel::Notice)));
        self::assertFalse($single->isHandling(Entries::at(level: LogLevel::Info)));
        self::assertFalse($single->isHandling(Entries::at(level: LogLevel::Warning)));

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::InvalidSetting->value);

        new FilterHandler(inner: $inner, minimumLevel: LogLevel::Warning, maximumLevel: LogLevel::Info);
    }

    public function testFilterHandlerCloseClosesTheInnerHandler(): void
    {
        $inner = new RecordingHandler();
        new FilterHandler(inner: $inner)->close();

        self::assertSame(1, $inner->closed);
    }

    public function testFallbackHandlerUsesTheFallbackOnlyWhenThePrimaryLosesTheEntry(): void
    {
        $primary = new RecordingHandler();
        $fallback = new RecordingHandler();

        self::assertTrue(new FallbackHandler(primary: $primary, fallback: $fallback)->handle(Entries::at()));
        self::assertCount(1, $primary->entries);
        self::assertSame([], $fallback->entries);
    }

    public function testFallbackHandlerCatchesAFalsePrimary(): void
    {
        $fallback = new RecordingHandler();

        self::assertTrue(new FallbackHandler(primary: new RecordingHandler(result: false), fallback: $fallback)->handle(Entries::at()));
        self::assertCount(1, $fallback->entries);
    }

    public function testFallbackHandlerCatchesAThrowingPrimary(): void
    {
        $fallback = new RecordingHandler();
        $primary = new RecordingHandler(failure: new \RuntimeException('collector down'));

        self::assertTrue(new FallbackHandler(primary: $primary, fallback: $fallback)->handle(Entries::at()));
        self::assertCount(1, $fallback->entries);
    }

    public function testFallbackHandlerSkipsAPrimaryThatDoesNotWantTheEntry(): void
    {
        $primary = new RecordingHandler(minimumLevel: LogLevel::Error);
        $fallback = new RecordingHandler();

        self::assertTrue(new FallbackHandler(primary: $primary, fallback: $fallback)->handle(Entries::at(level: LogLevel::Info)));
        self::assertSame([], $primary->entries);
        self::assertCount(1, $fallback->entries);
    }

    public function testFallbackHandlerLosesTheEntryWhenBothFail(): void
    {
        $unwilling = new RecordingHandler(minimumLevel: LogLevel::Error);

        self::assertFalse(new FallbackHandler(primary: new RecordingHandler(result: false), fallback: new RecordingHandler(result: false))->handle(Entries::at()));
        self::assertFalse(new FallbackHandler(primary: new RecordingHandler(result: false), fallback: $unwilling)->handle(Entries::at()));
        self::assertSame([], $unwilling->entries);
    }

    public function testFallbackHandlerWantsWhatEitherWantsAndClosesBoth(): void
    {
        $primary = new RecordingHandler(minimumLevel: LogLevel::Error);
        $fallback = new RecordingHandler(minimumLevel: LogLevel::Warning);
        $handler = new FallbackHandler(primary: $primary, fallback: $fallback);

        self::assertTrue($handler->isHandling(Entries::at(level: LogLevel::Error)));
        self::assertTrue($handler->isHandling(Entries::at(level: LogLevel::Warning)));
        self::assertFalse($handler->isHandling(Entries::at(level: LogLevel::Notice)));

        $handler->close();
        self::assertSame(1, $primary->closed);
        self::assertSame(1, $fallback->closed);
    }

    public function testNullHandlerAcceptsEverythingAndWritesNothing(): void
    {
        $handler = new NullHandler();

        self::assertTrue($handler->isHandling(Entries::at(level: LogLevel::Debug)));
        self::assertTrue($handler->handle(Entries::at()));
        $handler->close();
        self::assertTrue($handler->handle(Entries::at()));
    }
}
