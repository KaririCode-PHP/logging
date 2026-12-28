<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use KaririCode\Logging\Contract\ChannelRegistry;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Enum\LogLevel;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Stringable;

// ── Core: Logger ─────────────────────────────────────────────────────
// A default channel plus named channels behind one PSR-3 logger.
// ─────────────────────────────────────────────────────────────────────

/**
 * Gives an application one PSR-3 logger that writes to its default
 * channel and hands out the other channels by name: `$logger->info()`
 * goes to the default, `$logger->channel('audit')->notice()` to the audit
 * channel. A name the registry does not hold returns the default channel,
 * so a component asking for an optional channel keeps logging.
 *
 * Preconditions: withHandler() takes a channel name that ChannelLogger
 * accepts; ConfigurationException otherwise.
 *
 * Thread-safety: immutable; the channels keep their own state.
 *
 * Side effects: the channels'.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\ChannelRegistry;
 * use KaririCode\Logging\Core\Handler\StreamHandler;
 * use KaririCode\Logging\Core\Logger;
 * use KaririCode\Logging\Core\NullLogger;
 * use KaririCode\Logging\Core\Sink\StreamSink;
 *
 * $file = tempnam(sys_get_temp_dir(), 'log');
 * $channels = new ChannelRegistry();
 * $channels->register('audit', new NullLogger());
 * $default = new ChannelLogger('app', [new StreamHandler(new StreamSink($file))]);
 * $logger = new Logger($default, $channels);
 *
 * $logger->warning('Disk at {percent}%', ['percent' => 91]);
 *
 * assert($logger->channel('audit') !== $default && $logger->channel('unknown') === $default);
 * assert(str_contains((string) file_get_contents($file), '"percent":91'));
 * unlink($file);
 * ```
 *
 * References: PSR-3; ADR-001.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final readonly class Logger implements LoggerInterface
{
    use LoggerTrait;

    public function __construct(
        private LoggerInterface $defaultChannel,
        private ?ChannelRegistry $registry = null,
    ) {}

    /** A logger whose default channel writes to one handler. */
    public static function withHandler(Handler $handler, string $channel = 'default', LogLevel $minimumLevel = LogLevel::Debug): self
    {
        return new self(new ChannelLogger(channel: $channel, handlers: [$handler], minimumLevel: $minimumLevel));
    }

    /** The logger of `$name`, or the default channel when the registry does not hold it. */
    public function channel(string $name): LoggerInterface
    {
        return $this->registry !== null && $this->registry->has($name) ? $this->registry->get($name) : $this->defaultChannel;
    }

    /** @param array<mixed> $context */
    #[\Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->defaultChannel->log(level: $level, message: $message, context: $context);
    }

    /** Closes the default channel and every registered channel that is a ChannelLogger. */
    public function close(): void
    {
        $loggers = [$this->defaultChannel];

        foreach ($this->registry?->channels() ?? [] as $name) {
            $loggers[] = $this->channel($name);
        }

        foreach ($loggers as $logger) {
            if ($logger instanceof ChannelLogger) {
                $logger->close();
            }
        }
    }
}
