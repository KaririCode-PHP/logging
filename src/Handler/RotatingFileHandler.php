<?php

declare(strict_types=1);

namespace KaririCode\Logging\Handler;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Formatter\JsonFormatter;
use KaririCode\Logging\Sink\StreamSink;

/**
 * Rotating file handler — date-based log file rotation.
 *
 * Creates daily log files with the format: `{basePath}-{Y-m-d}.log`.
 * Automatically prunes old files beyond maxFiles retention.
 *
 * ## File Naming
 *
 * ```
 * basePath = /var/log/app
 * → /var/log/app-2026-02-28.log
 * → /var/log/app-2026-02-27.log
 * → /var/log/app-2026-02-26.log  (pruned if maxFiles = 3)
 * ```
 *
 * ## Rotation Strategy
 *
 * Rotation occurs on the first write after midnight UTC. The handler
 * closes the current sink and opens a new one with the new date suffix.
 *
 * @package KaririCode\Logging\Handler
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class RotatingFileHandler implements Handler
{
    private ?StreamSink $currentSink = null;
    private string $currentDate = '';

    public function __construct(
        private readonly string $basePath,
        private readonly Formatter $formatter = new JsonFormatter(),
        private readonly LogLevel $minimumLevel = LogLevel::Debug,
        private readonly int $maxFiles = 30,
        private readonly string $dateFormat = 'Y-m-d',
        private readonly \DateTimeZone $timezone = new \DateTimeZone('UTC'),
    ) {
    }

    public function handle(LogEntry $entry): bool
    {
        if (!$this->isHandling($entry)) {
            return false;
        }

        $this->rotateIfNeeded();

        $formatted = $this->formatter->format($entry);

        return $this->currentSink?->write($formatted) ?? false;
    }

    public function isHandling(LogEntry $entry): bool
    {
        return $entry->getLevel()->isAtLeast($this->minimumLevel);
    }

    public function close(): void
    {
        $this->currentSink?->close();
        $this->currentSink = null;
    }

    // ── Rotation ──────────────────────────────────────────────────────

    private function rotateIfNeeded(): void
    {
        $today = (new \DateTimeImmutable('now', $this->timezone))
            ->format($this->dateFormat);

        if ($today === $this->currentDate && null !== $this->currentSink) {
            return;
        }

        $this->currentSink?->close();

        $this->currentDate = $today;
        $filePath = $this->basePath . '-' . $today . '.log';

        $this->currentSink = new StreamSink($filePath);

        $this->pruneOldFiles();
    }

    private function pruneOldFiles(): void
    {
        if ($this->maxFiles <= 0) {
            return;
        }

        $directory = dirname($this->basePath);
        $baseName = basename($this->basePath);
        $pattern = $directory . '/' . $baseName . '-*.log';

        $files = glob($pattern);
        if (false === $files || count($files) <= $this->maxFiles) {
            return;
        }

        // Sort ascending by filename (date-based names sort chronologically)
        sort($files);

        $toDelete = array_slice($files, 0, count($files) - $this->maxFiles);
        foreach ($toDelete as $file) {
            @unlink($file);
        }
    }
}
