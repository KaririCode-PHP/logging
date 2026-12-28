<?php

declare(strict_types=1);

namespace KaririCode\Logging\ValueObject;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Enum\LogLevel;

// ── Value: ChannelConfig ─────────────────────────────────────────────
// How LoggerFactory builds the logger of one channel.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes the logger of one channel for LoggerFactory: its name, the
 * least severe level it keeps, its handlers and processors in order, and
 * an optional sampler. The factory builds the ChannelLogger on first use,
 * which validates the name and the lists.
 *
 * Preconditions: none here; ChannelLogger rejects an invalid name or a
 * list that holds something other than handlers or processors.
 *
 * Thread-safety: immutable; the handlers it lists keep their own state.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Handler\NullHandler;
 * use KaririCode\Logging\Core\LoggerFactory;
 * use KaririCode\Logging\Core\Processor\TraceContextProcessor;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\ChannelConfig;
 *
 * $http = new ChannelConfig(
 *     name: 'http',
 *     minimumLevel: LogLevel::Info,
 *     handlers: [new NullHandler()],
 *     processors: [new TraceContextProcessor()],
 * );
 * $factory = new LoggerFactory([$http]);
 *
 * assert($factory->create('http') instanceof ChannelLogger && $http->sampler === null);
 * ```
 *
 * References: ADR-001; ARFA 1.3 P2 (immutable values).
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final readonly class ChannelConfig
{
    /**
     * @param list<Handler>   $handlers
     * @param list<Processor> $processors
     */
    public function __construct(
        public string $name = 'default',
        public LogLevel $minimumLevel = LogLevel::Debug,
        public array $handlers = [],
        public array $processors = [],
        public ?Sampler $sampler = null,
    ) {}
}
