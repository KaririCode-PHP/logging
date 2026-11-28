<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core;

use KaririCode\Logging\Core\ChannelRegistry;
use KaririCode\Logging\Exception\ConfigurationException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ChannelRegistryTest extends TestCase
{
    public function testRegisterAndGet(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $registry = new ChannelRegistry();

        $registry->register('http', $logger);

        self::assertSame($logger, $registry->get('http'));
    }

    public function testHasReturnsTrueForRegistered(): void
    {
        $registry = new ChannelRegistry();
        $registry->register('http', $this->createMock(LoggerInterface::class));

        self::assertTrue($registry->has('http'));
        self::assertFalse($registry->has('security'));
    }

    public function testChannelsListsAllRegistered(): void
    {
        $registry = new ChannelRegistry();
        $registry->register('http', $this->createMock(LoggerInterface::class));
        $registry->register('security', $this->createMock(LoggerInterface::class));

        self::assertSame(['http', 'security'], $registry->channels());
    }

    public function testGetUnknownChannelWithDefaultFallback(): void
    {
        $default = $this->createMock(LoggerInterface::class);
        $registry = new ChannelRegistry(defaultLogger: $default);

        self::assertSame($default, $registry->get('unknown'));
    }

    public function testGetUnknownChannelWithoutDefaultThrows(): void
    {
        $registry = new ChannelRegistry();

        $this->expectException(ConfigurationException::class);
        $registry->get('unknown');
    }

    public function testOverwriteRegistration(): void
    {
        $first = $this->createMock(LoggerInterface::class);
        $second = $this->createMock(LoggerInterface::class);

        $registry = new ChannelRegistry();
        $registry->register('http', $first);
        $registry->register('http', $second);

        self::assertSame($second, $registry->get('http'));
    }
}
