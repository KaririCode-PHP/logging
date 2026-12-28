<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core;

use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\InvalidLevelException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel as PsrLevel;

final class ChannelLoggerTest extends TestCase
{
    /** @var list<array{DeliveryException, ?LogEntry}> */
    private array $failures = [];

    #[Test]
    public function eachPsr3MethodLogsAtItsLevel(): void
    {
        $handler = new RecordingHandler();
        $logger = new ChannelLogger(channel: 'app', handlers: [$handler]);

        $logger->emergency('m');
        $logger->alert('m');
        $logger->critical('m');
        $logger->error('m');
        $logger->warning('m');
        $logger->notice('m');
        $logger->info('m');
        $logger->debug('m');

        self::assertSame(LogLevel::cases(), array_map(static fn(LogEntry $entry): LogLevel => $entry->level, $handler->entries));
    }

    #[Test]
    public function anEntryCarriesTheChannelMessageAndContext(): void
    {
        $handler = new RecordingHandler();
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'from a Stringable';
            }
        };

        new ChannelLogger(channel: 'billing.v2', handlers: [$handler])->log(PsrLevel::NOTICE, $stringable, ['order' => 42]);

        $entry = $handler->entries[0];
        self::assertSame('billing.v2', $entry->channel);
        self::assertSame('from a Stringable', $entry->message);
        self::assertSame(['order' => 42], $entry->context);
        self::assertSame(LogLevel::Notice, $entry->level);
        self::assertSame('UTC', $entry->timestamp->getTimezone()->getName());
    }

    #[Test]
    public function levelsMayBeNamesInAnyCaseEnumCasesOrStringable(): void
    {
        $handler = new RecordingHandler();
        $logger = new ChannelLogger(channel: 'app', handlers: [$handler]);
        $name = new class implements \Stringable {
            public function __toString(): string
            {
                return 'critical';
            }
        };

        $logger->log('WARNING', 'a');
        $logger->log(LogLevel::Alert, 'b');
        $logger->log($name, 'c');

        self::assertSame([LogLevel::Warning, LogLevel::Alert, LogLevel::Critical], array_map(static fn(LogEntry $entry): LogLevel => $entry->level, $handler->entries));
    }

    #[Test]
    public function anUnknownLevelThrowsThePsr3Exception(): void
    {
        $logger = new ChannelLogger(channel: 'app', handlers: [new RecordingHandler()]);

        try {
            $logger->log('verbose', 'x');
            self::fail('expected InvalidLevelException');
        } catch (InvalidArgumentException $e) {
            self::assertInstanceOf(InvalidLevelException::class, $e);
            self::assertSame(LogCode::UnknownLevel->value, $e->getCode());
        }

        try {
            $logger->log(400, 'x');
            self::fail('expected InvalidLevelException');
        } catch (InvalidLevelException $e) {
            self::assertSame(LogCode::UnsupportedLevelType, $e->errorCode);
            self::assertStringContainsString('not "int"', $e->getMessage());
        }
    }

    #[Test]
    public function entriesBelowTheMinimumAreDropped(): void
    {
        $handler = new RecordingHandler();
        $logger = new ChannelLogger(channel: 'app', handlers: [$handler], minimumLevel: LogLevel::Warning);

        $logger->notice('dropped');
        $logger->warning('kept');
        $logger->error('kept too');

        self::assertSame(['kept', 'kept too'], $handler->messages());
    }

    #[Test]
    public function processorsRunInOrderBeforeTheHandlers(): void
    {
        $handler = new RecordingHandler();
        $logger = new ChannelLogger(channel: 'app', handlers: [$handler], processors: [$this->tag('first'), $this->tag('second')]);

        $logger->info('x');

        self::assertSame(['tags' => 'first,second'], $handler->entries[0]->extra);
    }

    #[Test]
    public function aProcessorThatThrowsIsSkippedAndReported(): void
    {
        $handler = new RecordingHandler();
        $thrown = new \RuntimeException('geo lookup failed');
        $broken = new class ($thrown) implements Processor {
            public function __construct(private \Throwable $thrown) {}

            #[\Override]
            public function process(LogEntry $entry): LogEntry
            {
                throw $this->thrown;
            }
        };
        $logger = new ChannelLogger(channel: 'app', handlers: [$handler], processors: [$this->tag('before'), $broken, $this->tag('after')], onFailure: $this->recordFailure(...));

        $logger->info('x');

        self::assertSame(['tags' => 'before,after'], $handler->entries[0]->extra);
        self::assertCount(1, $this->failures);
        [$failure, $entry] = $this->failures[0];
        self::assertSame(LogCode::ProcessorFailed, $failure->errorCode);
        self::assertSame($thrown, $failure->getPrevious());
        self::assertSame(['tags' => 'before'], $entry?->extra);
    }

    #[Test]
    public function theSamplerDecidesWhatReachesTheHandlers(): void
    {
        $handler = new RecordingHandler();
        $logger = new ChannelLogger(channel: 'app', handlers: [$handler], sampler: $this->sampler(static fn(LogEntry $entry): bool => $entry->message !== 'dropped'));

        $logger->info('dropped');
        $logger->info('kept');

        self::assertSame(['kept'], $handler->messages());
    }

    #[Test]
    public function aSamplerThatThrowsKeepsTheEntryAndIsReported(): void
    {
        $handler = new RecordingHandler();
        $logger = new ChannelLogger(
            channel: 'app',
            handlers: [$handler],
            sampler: $this->sampler(static fn(LogEntry $entry): bool => throw new \LogicException('broken sampler')),
            onFailure: $this->recordFailure(...),
        );

        $logger->info('kept');

        self::assertSame(['kept'], $handler->messages());
        self::assertSame(LogCode::SamplerFailed, $this->failures[0][0]->errorCode);
        self::assertSame('kept', $this->failures[0][1]?->message);
    }

    #[Test]
    public function everyHandlerThatWantsTheEntryGetsIt(): void
    {
        $all = new RecordingHandler();
        $errors = new RecordingHandler(minimumLevel: LogLevel::Error);
        $logger = new ChannelLogger(channel: 'app', handlers: [$all, $errors], onFailure: $this->recordFailure(...));

        $logger->info('routine');
        $logger->error('serious');

        self::assertSame(['routine', 'serious'], $all->messages());
        self::assertSame(['serious'], $errors->messages());
        self::assertSame([], $this->failures, 'a handler that does not want an entry is not a failure');
    }

    #[Test]
    public function anEntryAHandlerDoesNotWriteIsReported(): void
    {
        $failing = new RecordingHandler(result: false);
        $healthy = new RecordingHandler();
        $logger = new ChannelLogger(channel: 'app', handlers: [$failing, $healthy], onFailure: $this->recordFailure(...));

        $logger->warning('x');

        self::assertSame(['x'], $healthy->messages());
        self::assertCount(1, $this->failures);
        self::assertSame(LogCode::EntryNotWritten, $this->failures[0][0]->errorCode);
        self::assertStringContainsString(RecordingHandler::class, $this->failures[0][0]->getMessage());
        self::assertSame('x', $this->failures[0][1]?->message);
    }

    #[Test]
    public function aHandlerThatThrowsDoesNotStopTheOthersAndIsReported(): void
    {
        $thrown = new \RuntimeException('disk full');
        $healthy = new RecordingHandler();
        $logger = new ChannelLogger(channel: 'app', handlers: [new RecordingHandler(failure: $thrown), $healthy], onFailure: $this->recordFailure(...));

        $logger->error('x');

        self::assertSame(['x'], $healthy->messages());
        self::assertSame(LogCode::HandlerFailed, $this->failures[0][0]->errorCode);
        self::assertSame($thrown, $this->failures[0][0]->getPrevious());
    }

    #[Test]
    public function withoutACallbackFailuresAreSilent(): void
    {
        $logger = new ChannelLogger(channel: 'app', handlers: [new RecordingHandler(failure: new \RuntimeException()), new RecordingHandler(result: false)]);

        $logger->error('x');
        $logger->close();

        self::assertSame([], $this->failures);
    }

    #[Test]
    public function aCallbackThatThrowsDoesNotReachTheCaller(): void
    {
        $healthy = new RecordingHandler();
        $logger = new ChannelLogger(
            channel: 'app',
            handlers: [new RecordingHandler(result: false), $healthy],
            onFailure: static fn(DeliveryException $failure): never => throw new \RuntimeException('callback broke'),
        );

        $logger->info('x');

        self::assertSame(['x'], $healthy->messages());
    }

    #[Test]
    public function closeClosesEveryHandlerAndReportsFailures(): void
    {
        $first = new RecordingHandler(closeFailure: new \RuntimeException('cannot flush'));
        $second = new RecordingHandler();
        $logger = new ChannelLogger(channel: 'app', handlers: [$first, $second], onFailure: $this->recordFailure(...));

        $logger->close();

        self::assertSame(1, $first->closed);
        self::assertSame(1, $second->closed);
        self::assertSame(LogCode::HandlerFailed, $this->failures[0][0]->errorCode);
        self::assertNull($this->failures[0][1]);
    }

    #[Test]
    public function aLoggerWithoutHandlersAcceptsCalls(): void
    {
        $logger = new ChannelLogger(channel: 'quiet', onFailure: $this->recordFailure(...));
        $logger->info('nothing happens');
        $logger->close();

        self::assertSame([], $this->failures);
    }

    /** @return iterable<string, array{string}> */
    public static function validNames(): iterable
    {
        yield 'word' => ['app'];
        yield 'dotted' => ['billing.v2'];
        yield 'dashes and underscores' => ['my-app_1'];
        yield 'digit first' => ['9lives'];
        yield 'one character' => ['a'];
        yield '64 characters' => [str_repeat('a', 64)];
    }

    #[DataProvider('validNames')]
    #[Test]
    public function acceptsNamesThatSurviveALogLine(string $name): void
    {
        $handler = new RecordingHandler();
        new ChannelLogger(channel: $name, handlers: [$handler])->info('x');

        self::assertSame($name, $handler->entries[0]->channel);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'space' => ['my app'];
        yield 'leading dot' => ['.app'];
        yield 'leading dash' => ['-app'];
        yield 'line break' => ["app\n"];
        yield '65 characters' => [str_repeat('a', 65)];
        yield 'colon' => ['app:1'];
    }

    #[DataProvider('invalidNames')]
    #[Group('fail-closed')]
    #[Test]
    public function rejectsNamesThatCouldBreakALogLine(string $name): void
    {
        try {
            new ChannelLogger(channel: $name);
            self::fail('expected ConfigurationException');
        } catch (ConfigurationException $e) {
            self::assertSame(LogCode::InvalidChannelName, $e->errorCode);
        }
    }

    private function recordFailure(DeliveryException $failure, ?LogEntry $entry): void
    {
        $this->failures[] = [$failure, $entry];
    }

    private function tag(string $tag): Processor
    {
        return new class ($tag) implements Processor {
            public function __construct(private string $tag) {}

            #[\Override]
            public function process(LogEntry $entry): LogEntry
            {
                $tags = $entry->extra['tags'] ?? null;

                return $entry->withExtra(['tags' => is_string($tags) ? $tags . ',' . $this->tag : $this->tag]);
            }
        };
    }

    /** @param \Closure(LogEntry): bool $decision */
    private function sampler(\Closure $decision): Sampler
    {
        return new class ($decision) implements Sampler {
            /** @param \Closure(LogEntry): bool $decision */
            public function __construct(private \Closure $decision) {}

            #[\Override]
            public function shouldSample(LogEntry $entry): bool
            {
                return ($this->decision)($entry);
            }
        };
    }
}
