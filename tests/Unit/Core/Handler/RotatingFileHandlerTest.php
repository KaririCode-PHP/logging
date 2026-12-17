<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Handler;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Formatter\LineFormatter;
use KaririCode\Logging\Core\Handler\RotatingFileHandler;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\Temporary;
use KaririCode\Logging\ValueObject\RotationPolicy;
use PHPUnit\Framework\TestCase;

final class RotatingFileHandlerTest extends TestCase
{
    private string $directory;

    private string $now = '2026-11-28T10:00:00+00:00';

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = Temporary::directory();
    }

    #[\Override]
    protected function tearDown(): void
    {
        Temporary::remove($this->directory);
    }

    public function testWritesToTheFileOfTheDay(): void
    {
        $handler = $this->handler(maxFiles: 5);

        self::assertTrue($handler->handle(Entries::at(message: 'one')));
        self::assertTrue($handler->handle(Entries::at(message: 'two')));
        $handler->close();

        self::assertSame(['app-2026-11-28.log'], Temporary::listing($this->directory));
        self::assertSame(
            "[2026-11-28T13:14:15.123+00:00] app.INFO: one\n[2026-11-28T13:14:15.123+00:00] app.INFO: two\n",
            file_get_contents($this->directory . '/app-2026-11-28.log'),
        );
        self::assertSame($this->directory . '/app-2026-11-28.log', $handler->currentPath());
    }

    public function testStartsANewFileWhenTheDateChanges(): void
    {
        $handler = $this->handler(maxFiles: 5);
        $handler->handle(Entries::at(message: 'before midnight'));

        $this->now = '2026-11-29T00:00:01+00:00';
        $handler->handle(Entries::at(message: 'after midnight'));
        $handler->close();

        self::assertSame(['app-2026-11-28.log', 'app-2026-11-29.log'], Temporary::listing($this->directory));
        self::assertStringContainsString('after midnight', (string) file_get_contents($this->directory . '/app-2026-11-29.log'));
        self::assertStringNotContainsString('after midnight', (string) file_get_contents($this->directory . '/app-2026-11-28.log'));
    }

    public function testKeepsAtMostMaxFilesCountingTheCurrentOne(): void
    {
        foreach (['2026-11-20', '2026-11-25', '2026-11-21', '2026-11-27'] as $day) {
            touch($this->directory . "/app-{$day}.log");
        }

        $handler = $this->handler(maxFiles: 3);
        $handler->handle(Entries::at());
        $handler->close();

        self::assertSame(['app-2026-11-25.log', 'app-2026-11-27.log', 'app-2026-11-28.log'], Temporary::listing($this->directory));
    }

    public function testDeletesOnlyFilesItWrites(): void
    {
        $others = ['app-2026-11-01.txt', 'app-notadate.log', 'other-2026-11-01.log', 'app-2026-11-1.log', 'xapp-2026-11-01.log', 'app-2026-13-01.log'];

        foreach (['app-2026-11-01.log', ...$others] as $name) {
            touch($this->directory . '/' . $name);
        }

        $handler = $this->handler(maxFiles: 1);
        $handler->handle(Entries::at());
        $handler->close();

        $expected = [...$others, 'app-2026-11-28.log'];
        sort($expected);
        self::assertSame($expected, Temporary::listing($this->directory));
    }

    public function testZeroMaxFilesKeepsEveryFile(): void
    {
        foreach (['2026-01-01', '2026-02-01'] as $day) {
            touch($this->directory . "/app-{$day}.log");
        }

        $handler = $this->handler(maxFiles: 0);
        $handler->handle(Entries::at());
        $handler->close();

        self::assertCount(3, Temporary::listing($this->directory));
    }

    public function testTheCurrentFileIsKeptWhenItAlreadyExists(): void
    {
        file_put_contents($this->directory . '/app-2026-11-28.log', "earlier\n");
        touch($this->directory . '/app-2026-11-27.log');

        $handler = $this->handler(maxFiles: 1);
        $handler->handle(Entries::at(message: 'later'));
        $handler->close();

        self::assertSame(['app-2026-11-28.log'], Temporary::listing($this->directory));
        self::assertStringStartsWith("earlier\n", (string) file_get_contents($this->directory . '/app-2026-11-28.log'));
    }

    public function testCreatesTheDirectoryAndToleratesAMissingOneWhilePruning(): void
    {
        $handler = new RotatingFileHandler(basePath: $this->directory . '/logs/app', policy: $this->policy(maxFiles: 2));

        self::assertTrue($handler->handle(Entries::at()));
        $handler->close();
        self::assertSame(['app-2026-11-28.log'], Temporary::listing($this->directory . '/logs'));
    }

    public function testCloseThenWriteReopensTheFile(): void
    {
        $handler = $this->handler(maxFiles: 5);
        $handler->handle(Entries::at(message: 'one'));
        $handler->close();
        $handler->close();
        $handler->handle(Entries::at(message: 'two'));
        $handler->close();

        self::assertSame(2, substr_count((string) file_get_contents($this->directory . '/app-2026-11-28.log'), "\n"));
    }

    public function testEntriesBelowTheMinimumAreNotWritten(): void
    {
        $handler = new RotatingFileHandler(basePath: $this->directory . '/app', minimumLevel: LogLevel::Error, policy: $this->policy(maxFiles: 5));

        self::assertFalse($handler->handle(Entries::at(level: LogLevel::Warning)));
        self::assertFalse($handler->isHandling(Entries::at(level: LogLevel::Warning)));
        self::assertTrue($handler->isHandling(Entries::at(level: LogLevel::Critical)));
        self::assertSame([], Temporary::listing($this->directory));
    }

    public function testJsonIsTheDefaultFormat(): void
    {
        $handler = new RotatingFileHandler(basePath: $this->directory . '/app', policy: $this->policy(maxFiles: 5));
        $handler->handle(Entries::at());
        $handler->close();

        self::assertStringStartsWith('{"timestamp":', (string) file_get_contents($this->directory . '/app-2026-11-28.log'));
    }

    public function testRejectsABasePathThatNamesNoFile(): void
    {
        foreach (['', $this->directory . '/'] as $basePath) {
            try {
                new RotatingFileHandler(basePath: $basePath);
                self::fail('expected ConfigurationException');
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
            }
        }
    }

    public function testTheOldestFilesGoFirstWhatEverTheirNamesSortLike(): void
    {
        foreach (['25-11-2026', '30-11-2026', '01-12-2026'] as $day) {
            touch($this->directory . "/app-{$day}.log");
        }

        $this->now = '2026-12-02T08:00:00+00:00';
        $handler = new RotatingFileHandler(
            basePath: $this->directory . '/app',
            policy: new RotationPolicy(maxFiles: 2, dateFormat: 'd-m-Y', clock: fn(): \DateTimeImmutable => new \DateTimeImmutable($this->now)),
        );
        $handler->handle(Entries::at());
        $handler->close();

        self::assertSame(['app-01-12-2026.log', 'app-02-12-2026.log'], Temporary::listing($this->directory));
    }

    public function testFewerFilesThanTheLimitAreAllKept(): void
    {
        foreach (['2026-11-26', '2026-11-27'] as $day) {
            touch($this->directory . "/app-{$day}.log");
        }

        $handler = $this->handler(maxFiles: 5);
        $handler->handle(Entries::at());
        $handler->close();

        self::assertSame(['app-2026-11-26.log', 'app-2026-11-27.log', 'app-2026-11-28.log'], Temporary::listing($this->directory));
    }

    public function testPruningHappensWhenAFileStartsNotOnEveryWrite(): void
    {
        $handler = $this->handler(maxFiles: 2);
        $handler->handle(Entries::at(message: 'first'));

        foreach (['2026-11-26', '2026-11-27'] as $day) {
            touch($this->directory . "/app-{$day}.log");
        }

        $handler->handle(Entries::at(message: 'second'));
        $handler->close();

        self::assertCount(3, Temporary::listing($this->directory), 'the same day keeps its file and prunes nothing');
    }

    private function handler(int $maxFiles): RotatingFileHandler
    {
        return new RotatingFileHandler(basePath: $this->directory . '/app', formatter: new LineFormatter(), policy: $this->policy($maxFiles));
    }

    private function policy(int $maxFiles): RotationPolicy
    {
        return new RotationPolicy(maxFiles: $maxFiles, clock: fn(): \DateTimeImmutable => new \DateTimeImmutable($this->now));
    }
}
