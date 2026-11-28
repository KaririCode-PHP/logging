<?php

declare(strict_types=1);

namespace KaririCode\Logging\ValueObject;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Enum\LogLevel;

/**
 * Per-channel logger configuration.
 *
 * Immutable configuration object that defines the complete behavior of
 * a logging channel: minimum level, processors, handlers, and sampler.
 *
 * @package KaririCode\Logging\ValueObject
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final readonly class ChannelConfig
{
    /**
     * @param list<Handler>   $handlers   Ordered list of handlers
     * @param list<Processor> $processors Ordered enrichment pipeline
     */
    public function __construct(
        public string $name = 'default',
        public LogLevel $minimumLevel = LogLevel::Debug,
        public array $handlers = [],
        public array $processors = [],
        public ?Sampler $sampler = null,
    ) {
    }
}
