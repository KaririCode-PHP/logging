<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry as LogEntryContract;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Handler\NullHandler;
use KaririCode\Logging\Sampler\AlwaysSampler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class ChannelLoggerTest extends TestCase
{
    // ── Level Gate ────────────────────────────────────────────────────

    public function testDiscardsEntriesBelowMinimumLevel(): void
    {
        $handler = $this->createMock(Handler::class);
        $handler->expects(self::never())->method('handle');
        $handler->method('isHandling')->willReturn(true);

        $logger = new ChannelLogger(
            channel: 'test',
            handlers: [$handler],
            minimumLevel: LogLevel::Warning,
        );

        $logger->info('Should be discarded');
    }

    public function testProcessesEntriesAtMinimumLevel(): void
    {
        $handler = $this->createMock(Handler::class);
        $handler->expects(self::once())->method('handle')->willReturn(true);
        $handler->method('isHandling')->willReturn(true);

        $logger = new ChannelLogger(
            channel: 'test',
            handlers: [$handler],
            minimumLevel: LogLevel::Warning,
        );

        $logger->warning('Should be processed');
    }

    // ── Processor Pipeline ────────────────────────────────────────────

    public function testProcessorsEnrichEntries(): void
    {
        $capturedEntry = null;

        $handler = $this->createMock(Handler::class);
        $handler->method('isHandling')->willReturn(true);
        $handler->expects(self::once())->method('handle')
            ->willReturnCallback(function (LogEntryContract $entry) use (&$capturedEntry) {
                $capturedEntry = $entry;
                return true;
            });

        $processor = $this->createMock(Processor::class);
        $processor->expects(self::once())->method('process')
            ->willReturnCallback(function (LogEntryContract $entry) {
                return $entry->withExtra(['enriched' => true]);
            });

        $logger = new ChannelLogger(
            channel: 'test',
            handlers: [$handler],
            processors: [$processor],
        );

        $logger->info('test');

        self::assertNotNull($capturedEntry);
        self::assertTrue($capturedEntry->getExtra()['enriched']);
    }

    public function testFailingProcessorSkipped(): void
    {
        $handler = $this->createMock(Handler::class);
        $handler->method('isHandling')->willReturn(true);
        $handler->expects(self::once())->method('handle')->willReturn(true);

        $failingProcessor = $this->createMock(Processor::class);
        $failingProcessor->method('process')
            ->willThrowException(new \RuntimeException('processor failure'));

        $logger = new ChannelLogger(
            channel: 'test',
            handlers: [$handler],
            processors: [$failingProcessor],
        );

        // Should not throw — processor failure is silent
        $logger->error('test');
    }

    // ── Handler Dispatch ──────────────────────────────────────────────

    public function testDispatchesToMultipleHandlers(): void
    {
        $handler1 = $this->createMock(Handler::class);
        $handler1->method('isHandling')->willReturn(true);
        $handler1->expects(self::once())->method('handle')->willReturn(true);

        $handler2 = $this->createMock(Handler::class);
        $handler2->method('isHandling')->willReturn(true);
        $handler2->expects(self::once())->method('handle')->willReturn(true);

        $logger = new ChannelLogger(
            channel: 'test',
            handlers: [$handler1, $handler2],
        );

        $logger->info('test');
    }

    public function testFailingHandlerDoesNotStopChain(): void
    {
        $failingHandler = $this->createMock(Handler::class);
        $failingHandler->method('isHandling')->willReturn(true);
        $failingHandler->method('handle')
            ->willThrowException(new \RuntimeException('handler failure'));

        $successHandler = $this->createMock(Handler::class);
        $successHandler->method('isHandling')->willReturn(true);
        $successHandler->expects(self::once())->method('handle')->willReturn(true);

        $logger = new ChannelLogger(
            channel: 'test',
            handlers: [$failingHandler, $successHandler],
        );

        // Should not throw — handler failure is silent
        $logger->info('test');
    }

    // ── PSR-3 Compliance ──────────────────────────────────────────────

    public function testAllPsr3MethodsWork(): void
    {
        $handler = $this->createMock(Handler::class);
        $handler->method('isHandling')->willReturn(true);
        $handler->expects(self::exactly(8))->method('handle')->willReturn(true);

        $logger = new ChannelLogger(channel: 'test', handlers: [$handler]);

        $logger->emergency('emergency');
        $logger->alert('alert');
        $logger->critical('critical');
        $logger->error('error');
        $logger->warning('warning');
        $logger->notice('notice');
        $logger->info('info');
        $logger->debug('debug');
    }

    public function testAcceptsStringLevel(): void
    {
        $handler = $this->createMock(Handler::class);
        $handler->method('isHandling')->willReturn(true);
        $handler->expects(self::once())->method('handle')->willReturn(true);

        $logger = new ChannelLogger(channel: 'test', handlers: [$handler]);
        $logger->log('error', 'test');
    }

    // ── Lifecycle ─────────────────────────────────────────────────────

    public function testCloseCallsAllHandlers(): void
    {
        $handler1 = $this->createMock(Handler::class);
        $handler1->expects(self::once())->method('close');

        $handler2 = $this->createMock(Handler::class);
        $handler2->expects(self::once())->method('close');

        $logger = new ChannelLogger(channel: 'test', handlers: [$handler1, $handler2]);
        $logger->close();
    }

    public function testCloseHandlesFailingHandler(): void
    {
        $failingHandler = $this->createMock(Handler::class);
        $failingHandler->method('close')
            ->willThrowException(new \RuntimeException('close failure'));

        $successHandler = $this->createMock(Handler::class);
        $successHandler->expects(self::once())->method('close');

        $logger = new ChannelLogger(channel: 'test', handlers: [$failingHandler, $successHandler]);
        $logger->close(); // Should not throw
    }
}
