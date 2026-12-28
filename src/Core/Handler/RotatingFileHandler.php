<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Sink\StreamSink;
use KaririCode\Logging\ValueObject\LogEntry;
use KaririCode\Logging\ValueObject\RotationPolicy;

// ── Handler: RotatingFileHandler ─────────────────────────────────────
// One file per day (or per policy period), old files pruned.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes entries to `<basePath>-<date>.log`, starting a new file when the
 * date of the policy changes, and deletes the oldest files beyond
 * `maxFiles`. Only names this handler would write count: the base name,
 * "-", a date the policy parses back to the same text and ".log". Files
 * with another name are never deleted (ADR-005); one with such a name is,
 * whoever wrote it, because a file does not say who did (ADR-010).
 *
 * Preconditions: `basePath` is not empty and does not end with "/";
 * ConfigurationException otherwise. Give each handler a directory or a
 * base name that nothing else uses. The directory is created on the first
 * write.
 *
 * Thread-safety: holds the current file; one instance per process or
 * worker. Several processes may write one file; the sink locks it.
 *
 * Side effects: creates, writes and deletes files in the directory of
 * `basePath`.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Handler\RotatingFileHandler;
 * use KaririCode\Logging\ValueObject\RotationPolicy;
 *
 * $base = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(4));
 * $clock = static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-28 10:00:00 UTC');
 * $handler = new RotatingFileHandler($base, policy: new RotationPolicy(maxFiles: 14, clock: $clock));
 *
 * new ChannelLogger('app', [$handler])->info('Order placed');
 * $handler->close();
 *
 * assert($handler->currentPath() === $base . '-2026-11-28.log' && is_file($handler->currentPath()));
 * unlink($handler->currentPath());
 * ```
 *
 * References: ADR-002, ADR-005, ADR-010.
 *
 * @see https://www.php.net/manual/en/function.scandir.php
 *
 * @api
 */
final class RotatingFileHandler implements Handler
{
    private ?StreamSink $sink = null;

    private string $period = '';

    public function __construct(
        private readonly string $basePath,
        private readonly Formatter $formatter = new JsonFormatter(),
        private readonly LogLevel $minimumLevel = LogLevel::Debug,
        private readonly RotationPolicy $policy = new RotationPolicy(),
    ) {
        if ($basePath === '' || str_ends_with($basePath, '/')) {
            throw ConfigurationException::basePathInvalid();
        }
    }

    #[\Override]
    public function handle(LogEntry $entry): bool
    {
        return $this->isHandling($entry) && $this->current()->write($this->formatter->format($entry));
    }

    #[\Override]
    public function isHandling(LogEntry $entry): bool
    {
        return $entry->level->isAtLeast($this->minimumLevel);
    }

    #[\Override]
    public function close(): void
    {
        $this->sink?->close();
        $this->sink = null;
        $this->period = '';
    }

    /** The file the handler writes now. */
    public function currentPath(): string
    {
        return $this->basePath . '-' . $this->policy->now()->format($this->policy->dateFormat) . '.log';
    }

    private function current(): StreamSink
    {
        $period = $this->policy->now()->format($this->policy->dateFormat);

        if ($this->sink !== null && $period === $this->period) {
            return $this->sink;
        }

        $this->sink?->close();
        $sink = new StreamSink($this->basePath . '-' . $period . '.log');
        $this->sink = $sink;
        $this->period = $period;
        $this->prune();

        return $sink;
    }

    /** Deletes the oldest files beyond maxFiles, counting the current one. */
    private function prune(): void
    {
        if ($this->policy->maxFiles === 0) {
            return;
        }

        $directory = dirname($this->basePath);
        $current = basename($this->basePath) . '-' . $this->period . '.log';
        $listing = @scandir($directory);
        $dated = [];

        foreach ($listing === false ? [] : $listing as $name) {
            $date = $this->dateOf($name);

            if ($date !== null && $name !== $current) {
                $dated[$name] = $date;
            }
        }

        asort($dated);
        $excess = count($dated) - ($this->policy->maxFiles - 1);

        foreach (array_slice(array: array_keys($dated), offset: 0, length: max(0, $excess)) as $name) {
            @unlink($directory . '/' . $name);
        }
    }

    /** The date in a name that this handler would write, or null for any other name. */
    private function dateOf(string $name): ?int
    {
        $prefix = basename($this->basePath) . '-';

        if (!str_starts_with($name, $prefix) || !str_ends_with($name, '.log')) {
            return null;
        }

        return $this->policy->parse(substr(string: $name, offset: strlen($prefix), length: -4))?->getTimestamp();
    }
}
