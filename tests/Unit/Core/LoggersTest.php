<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core;

use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\ChannelRegistry;
use KaririCode\Logging\Core\Logger;
use KaririCode\Logging\Core\LoggerFactory;
use KaririCode\Logging\Core\NullLogger;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Sampler\RateSampler;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use KaririCode\Logging\ValueObject\ChannelConfig;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LoggersTest extends TestCase
{
    #[Test]
    public function loggerWritesToItsDefaultChannel(): void
    {
        $handler = new RecordingHandler();
        $logger = Logger::withHandler($handler, channel: 'web', minimumLevel: LogLevel::Notice);

        $logger->info('dropped');
        $logger->warning('kept {n}', ['n' => 1]);

        self::assertSame(['kept {n}'], $handler->messages());
        self::assertSame('web', $handler->entries[0]->channel);
        self::assertSame(['n' => 1], $handler->entries[0]->context);
    }

    #[Test]
    public function withHandlerDefaults(): void
    {
        $handler = new RecordingHandler();
        Logger::withHandler($handler)->debug('x');

        self::assertSame('default', $handler->entries[0]->channel);
    }

    #[Test]
    public function loggerHandsOutRegisteredChannelsAndFallsBackToTheDefault(): void
    {
        $default = new ChannelLogger(channel: 'app', handlers: [new RecordingHandler()]);
        $audit = new ChannelLogger(channel: 'audit', handlers: [new RecordingHandler()]);
        $registry = new ChannelRegistry();
        $registry->register('audit', $audit);
        $logger = new Logger(defaultChannel: $default, registry: $registry);

        self::assertSame($audit, $logger->channel('audit'));
        self::assertSame($default, $logger->channel('unknown'));
        self::assertSame($default, new Logger($default)->channel('audit'), 'without a registry every name is the default');
    }

    #[Test]
    public function loggerCloseClosesEveryChannelLogger(): void
    {
        $defaultHandler = new RecordingHandler();
        $auditHandler = new RecordingHandler();
        $registry = new ChannelRegistry();
        $registry->register('audit', new ChannelLogger(channel: 'audit', handlers: [$auditHandler]));
        $registry->register('other', new NullLogger());
        $logger = new Logger(defaultChannel: new ChannelLogger(channel: 'app', handlers: [$defaultHandler]), registry: $registry);

        $logger->close();

        self::assertSame(1, $defaultHandler->closed);
        self::assertSame(1, $auditHandler->closed);
    }

    #[Test]
    public function loggerCloseWithoutRegistryOrChannelLoggers(): void
    {
        $handler = new RecordingHandler();
        new Logger(new ChannelLogger(channel: 'app', handlers: [$handler]))->close();
        new Logger(new NullLogger())->close();

        self::assertSame(1, $handler->closed);
    }

    #[Test]
    public function registryHoldsLoggersByName(): void
    {
        $registry = new ChannelRegistry();
        $first = new NullLogger();
        $second = new NullLogger();

        $registry->register('http', $first);
        $registry->register('7', $second);
        $registry->register('http', $second);

        self::assertSame($second, $registry->get('http'));
        self::assertSame($second, $registry->get('7'));
        self::assertTrue($registry->has('7'));
        self::assertFalse($registry->has('cli'));
        self::assertSame(['http', '7'], $registry->channels());
    }

    #[Test]
    public function registryFallsBackToItsDefaultLogger(): void
    {
        $default = new NullLogger();

        self::assertSame($default, new ChannelRegistry($default)->get('anything'));
        self::assertFalse(new ChannelRegistry($default)->has('anything'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function registryWithoutDefaultRejectsUnknownNames(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::UnknownChannel->value);
        $this->expectExceptionMessage('Channel "audit" is not registered');

        new ChannelRegistry()->get('audit');
    }

    #[Test]
    public function factoryBuildsEachChannelOnceFromItsConfiguration(): void
    {
        $handler = new RecordingHandler();
        $default = new RecordingHandler();
        $factory = new LoggerFactory([new ChannelConfig(name: 'default', handlers: [$default]), new ChannelConfig(name: 'http', minimumLevel: LogLevel::Warning, handlers: [$handler])]);

        $logger = $factory->create('http');
        $logger->info('dropped');
        $logger->error('kept');

        self::assertSame($logger, $factory->create('http'));
        self::assertSame(['kept'], $handler->messages());
        self::assertSame('http', $handler->entries[0]->channel);
        self::assertSame([], $default->entries, 'a channel with its own configuration does not use the default');
    }

    #[Test]
    public function factoryUsesTheDefaultConfigurationUnderTheAskedName(): void
    {
        $handler = new RecordingHandler();
        $factory = new LoggerFactory([new ChannelConfig(name: 'default', handlers: [$handler])]);

        $factory->create('payments')->info('x');
        $factory->create()->info('y');

        self::assertSame(['payments', 'default'], array_map(static fn($entry): string => $entry->channel, $handler->entries));
    }

    #[Test]
    public function factoryWithoutAConfigurationReturnsANullLogger(): void
    {
        self::assertInstanceOf(NullLogger::class, new LoggerFactory()->create('anything'));
        self::assertInstanceOf(NullLogger::class, new LoggerFactory([new ChannelConfig(name: 'http')])->create('cli'));
    }

    #[Test]
    public function factoryPassesTheSamplerAndTheFailureCallback(): void
    {
        $failures = [];
        $handler = new RecordingHandler(result: false);
        $factory = new LoggerFactory(
            channels: [new ChannelConfig(name: 'default', handlers: [$handler], sampler: new RateSampler(levelRates: ['debug' => 0.0]))],
            onFailure: static function (DeliveryException $failure) use (&$failures): void {
                $failures[] = $failure->errorCode;
            },
        );

        $factory->create()->debug('sampled out');
        $factory->create()->info('not written');

        self::assertSame(['not written'], $handler->messages());
        self::assertSame([LogCode::EntryNotWritten], $failures);
    }

    #[Group('fail-closed')]
    #[Test]
    public function factoryRejectsAChannelConfiguredTwice(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::DuplicateChannel->value);

        new LoggerFactory([new ChannelConfig(name: 'http'), new ChannelConfig(name: 'cli'), new ChannelConfig(name: 'http')]);
    }

    #[Test]
    public function nullLoggerAcceptsAnything(): void
    {
        $this->expectNotToPerformAssertions();

        $logger = new NullLogger();
        $logger->log('not even a level', 'x');
        $logger->emergency('x', ['a' => 1]);
    }
}
