<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use Closure;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Core\Handler\Delivery;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\InvalidLevelException;
use KaririCode\Logging\Core\Sampler\AlwaysSampler;
use KaririCode\Logging\ValueObject\LogEntry;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Stringable;
use Throwable;

// ── Core: ChannelLogger ──────────────────────────────────────────────
// The PSR-3 logger of one channel: processors, sampler, handlers.
// ─────────────────────────────────────────────────────────────────────

/**
 * Logs for one channel through PSR-3: an entry at or above `minimumLevel`
 * goes through the processors in order, then the sampler, then every
 * handler that wants it. Logging never fails the caller (ADR-002): a
 * processor that throws is skipped, a sampler that throws keeps the entry,
 * a handler that throws or does not write loses the entry for that
 * handler only — and each case reaches `onFailure` as a DeliveryException
 * with the entry, so lost entries can be counted. The one exception
 * thrown to the caller is the one PSR-3 asks for: an unknown level throws
 * InvalidLevelException, a Psr\Log\InvalidArgumentException.
 *
 * Preconditions: `channel` is 1 to 64 letters, digits, ".", "_" or "-",
 * starting with a letter or digit (ConfigurationException otherwise), so
 * it cannot break the records it appears in; levels are PSR-3 names in any
 * case, LogLevel cases or Stringable names.
 *
 * Thread-safety: immutable; handlers and samplers keep their own state,
 * so one instance per process or worker.
 *
 * Side effects: the handlers'; `onFailure` is called on delivery
 * failures, and a failure inside it is ignored.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Formatter\JsonFormatter;
 * use KaririCode\Logging\Core\Handler\StreamHandler;
 * use KaririCode\Logging\Core\Processor\SanitizationProcessor;
 * use KaririCode\Logging\Core\Sink\StreamSink;
 * use KaririCode\Logging\Enum\LogLevel;
 *
 * $file = tempnam(sys_get_temp_dir(), 'log');
 * $logger = new ChannelLogger(
 *     channel: 'payments',
 *     handlers: [new StreamHandler(new StreamSink($file), new JsonFormatter())],
 *     processors: [new SanitizationProcessor()],
 *     minimumLevel: LogLevel::Info,
 * );
 * $logger->info('Charged {amount}', ['amount' => '10.00', 'card_number' => '4111111111111111']);
 * $logger->close();
 *
 * assert(str_contains((string) file_get_contents($file), '"card_number":"***"'));
 * unlink($file);
 * ```
 *
 * References: PSR-3; ADR-001, ADR-002; OWASP ASVS 5.0 V16.3.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final readonly class ChannelLogger implements LoggerInterface
{
    use LoggerTrait;

    private const string NAME = '/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/';

    /**
     * @param list<Handler>                                       $handlers
     * @param list<Processor>                                     $processors
     * @param (Closure(DeliveryException, ?LogEntry): void)|null  $onFailure the entry is null for a failure in close()
     */
    public function __construct(
        private string $channel,
        private array $handlers = [],
        private array $processors = [],
        private LogLevel $minimumLevel = LogLevel::Debug,
        private Sampler $sampler = new AlwaysSampler(),
        private ?Closure $onFailure = null,
    ) {
        if (preg_match(self::NAME, $channel) !== 1) {
            throw ConfigurationException::channelNameInvalid();
        }
    }

    /** @param array<mixed> $context */
    #[\Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $logLevel = self::level($level);

        if (!$logLevel->isAtLeast($this->minimumLevel)) {
            return;
        }

        $entry = $this->process(LogEntry::now(level: $logLevel, message: (string) $message, channel: $this->channel, context: $context));

        if ($this->sampled($entry)) {
            $this->dispatch($entry);
        }
    }

    /** Closes every handler, so buffers are written and streams released. */
    public function close(): void
    {
        foreach ($this->handlers as $handler) {
            try {
                $handler->close();
            } catch (Throwable $exception) {
                $this->report(DeliveryException::handlerFailed($handler::class, $exception), null);
            }
        }
    }

    private static function level(mixed $level): LogLevel
    {
        return match (true) {
            $level instanceof LogLevel => $level,
            is_string($level) => LogLevel::fromPsr3String($level),
            $level instanceof Stringable => LogLevel::fromPsr3String((string) $level),
            default => throw InvalidLevelException::unsupportedType(get_debug_type($level)),
        };
    }

    private function process(LogEntry $entry): LogEntry
    {
        foreach ($this->processors as $processor) {
            try {
                $entry = $processor->process($entry);
            } catch (Throwable $exception) {
                $this->report(DeliveryException::processorFailed($processor::class, $exception), $entry);
            }
        }

        return $entry;
    }

    private function sampled(LogEntry $entry): bool
    {
        try {
            return $this->sampler->shouldSample($entry);
        } catch (Throwable $exception) {
            $this->report(DeliveryException::samplerFailed($this->sampler::class, $exception), $entry);

            return true;
        }
    }

    private function dispatch(LogEntry $entry): void
    {
        $onLoss = $this->onLoss();

        foreach ($this->handlers as $handler) {
            try {
                if ($handler->isHandling($entry) && !Delivery::to(handler: $handler, entry: $entry, onLoss: $onLoss)) {
                    $this->report(DeliveryException::notWritten($handler::class), $entry);
                }
            } catch (Throwable $exception) {
                $this->report(DeliveryException::handlerFailed($handler::class, $exception), $entry);
            }
        }
    }

    /**
     * The report for an entry that a handler holds and loses later. It does
     * not refer to this logger, so a buffer is still destroyed with it.
     *
     * @return (Closure(DeliveryException, LogEntry): void)|null
     */
    private function onLoss(): ?Closure
    {
        $onFailure = $this->onFailure;

        return $onFailure === null ? null : static function (DeliveryException $failure, LogEntry $entry) use ($onFailure): void {
            self::tell(onFailure: $onFailure, failure: $failure, entry: $entry);
        };
    }

    private function report(DeliveryException $failure, ?LogEntry $entry): void
    {
        self::tell(onFailure: $this->onFailure, failure: $failure, entry: $entry);
    }

    /** @param (Closure(DeliveryException, ?LogEntry): void)|null $onFailure */
    private static function tell(?Closure $onFailure, DeliveryException $failure, ?LogEntry $entry): void
    {
        if ($onFailure !== null) {
            try {
                $onFailure($failure, $entry);
            } catch (Throwable) {
                // The failure callback must not fail the code that logs either (ADR-002).
            }
        }
    }
}
