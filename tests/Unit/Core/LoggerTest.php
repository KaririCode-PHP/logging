<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core;

use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\ChannelRegistry;
use KaririCode\Logging\Core\Logger;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Handler\NullHandler;
use KaririCode\Logging\Sink\NullSink;
use KaririCode\Logging\Handler\StreamHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class LoggerTest extends TestCase
{
    // ── Delegation ────────────────────────────────────────────────────

    public function testDelegatesToDefaultChannel(): void
    {
        $default = $this->createMock(LoggerInterface::class);
        $default->expects(self::once())->method('log')
            ->with('info', 'test message', ['key' => 'val']);

        $logger = new Logger(defaultChannel: $default);
        $logger->info('test message', ['key' => 'val']);
    }

    public function testImplementsLoggerInterface(): void
    {
        $logger = Logger::withHandler(new NullHandler());
        self::assertInstanceOf(LoggerInterface::class, $logger);
    }

    // ── Static Factories ──────────────────────────────────────────────

    public function testWithHandlerCreatesMinimalLogger(): void
    {
        $logger = Logger::withHandler(
            handler: new NullHandler(),
            channel: 'test',
            minimumLevel: LogLevel::Warning,
        );

        // Should not throw
        $logger->error('test');
        self::assertInstanceOf(Logger::class, $logger);
    }

    public function testCreateCreatesFullLogger(): void
    {
        $logger = Logger::create(
            channel: 'app',
            handlers: [new NullHandler()],
            processors: [],
            minimumLevel: LogLevel::Info,
        );

        $logger->info('test');
        self::assertInstanceOf(Logger::class, $logger);
    }

    // ── Channel Access ────────────────────────────────────────────────

    public function testChannelReturnsDefaultWhenNoRegistry(): void
    {
        $default = $this->createMock(LoggerInterface::class);
        $logger = new Logger(defaultChannel: $default);

        self::assertSame($default, $logger->channel('anything'));
    }

    public function testChannelReturnsRegisteredChannel(): void
    {
        $default = $this->createMock(LoggerInterface::class);
        $security = new ChannelLogger(channel: 'security', handlers: [new NullHandler()]);

        $registry = new ChannelRegistry();
        $registry->register('security', $security);

        $logger = new Logger(defaultChannel: $default, registry: $registry);

        self::assertSame($security, $logger->channel('security'));
    }

    public function testChannelFallsBackToDefaultForUnknownChannel(): void
    {
        $default = $this->createMock(LoggerInterface::class);
        $registry = new ChannelRegistry();

        $logger = new Logger(defaultChannel: $default, registry: $registry);

        self::assertSame($default, $logger->channel('unknown'));
    }

    // ── Lifecycle ─────────────────────────────────────────────────────

    public function testCloseClosesDefaultAndRegisteredChannels(): void
    {
        $defaultChannel = new ChannelLogger(channel: 'default', handlers: [new NullHandler()]);
        $securityChannel = new ChannelLogger(channel: 'security', handlers: [new NullHandler()]);

        $registry = new ChannelRegistry();
        $registry->register('security', $securityChannel);

        $logger = new Logger(defaultChannel: $defaultChannel, registry: $registry);
        $logger->close(); // Should not throw

        self::assertTrue(true);
    }

    // ── PSR-3 Methods ─────────────────────────────────────────────────

    public function testAllPsr3LevelMethods(): void
    {
        $logger = Logger::withHandler(new NullHandler());

        $logger->emergency('e');
        $logger->alert('a');
        $logger->critical('c');
        $logger->error('e');
        $logger->warning('w');
        $logger->notice('n');
        $logger->info('i');
        $logger->debug('d');

        self::assertTrue(true); // No exceptions
    }
}
