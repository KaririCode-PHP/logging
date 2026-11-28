<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LoggerFactory as LoggerFactoryContract;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\ValueObject\ChannelConfig;
use Psr\Log\LoggerInterface;

/**
 * Builds logger instances from ChannelConfig value objects.
 *
 * ## Usage
 *
 * ```php
 * $factory = new LoggerFactory([
 *     new ChannelConfig(
 *         name: 'http',
 *         minimumLevel: LogLevel::Info,
 *         handlers: [$streamHandler],
 *         processors: [new HostProcessor(), new TraceContextProcessor()],
 *     ),
 *     new ChannelConfig(
 *         name: 'security',
 *         minimumLevel: LogLevel::Warning,
 *         handlers: [$fileHandler],
 *         processors: [new SanitizationProcessor()],
 *     ),
 * ]);
 *
 * $httpLogger = $factory->create('http');
 * $securityLogger = $factory->create('security');
 * ```
 *
 * @package KaririCode\Logging\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class LoggerFactory implements LoggerFactoryContract
{
    /** @var array<string, ChannelConfig> */
    private readonly array $configs;

    /** @var array<string, LoggerInterface> */
    private array $cache = [];

    /** @param list<ChannelConfig> $channelConfigs */
    public function __construct(array $channelConfigs = [])
    {
        $configs = [];
        foreach ($channelConfigs as $config) {
            $configs[$config->name] = $config;
        }
        $this->configs = $configs;
    }

    public function create(string $channel = 'default'): LoggerInterface
    {
        if (isset($this->cache[$channel])) {
            return $this->cache[$channel];
        }

        $config = $this->configs[$channel] ?? $this->configs['default'] ?? null;

        if (null === $config) {
            return $this->cache[$channel] = new NullLogger();
        }

        $logger = new ChannelLogger(
            channel: $config->name,
            handlers: $config->handlers,
            processors: $config->processors,
            minimumLevel: $config->minimumLevel,
            sampler: $config->sampler,
        );

        return $this->cache[$channel] = $logger;
    }
}
