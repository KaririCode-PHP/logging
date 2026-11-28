<?php

declare(strict_types=1);

namespace KaririCode\Logging\Processor;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Processor;

/**
 * Enriches log entries with host infrastructure metadata.
 *
 * Adds hostname, process ID, and PHP runtime version to the entry's
 * extra data. Values are cached at construction time to avoid repeated
 * system calls on the hot path.
 *
 * @package KaririCode\Logging\Processor
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class HostProcessor implements Processor
{
    private readonly string $hostname;
    private readonly int $pid;
    private readonly string $phpVersion;
    private readonly string $sapi;

    public function __construct()
    {
        $this->hostname = gethostname() ?: 'unknown';
        $this->pid = getmypid() ?: 0;
        $this->phpVersion = PHP_VERSION;
        $this->sapi = PHP_SAPI;
    }

    public function process(LogEntry $entry): LogEntry
    {
        return $entry->withExtra([
            'hostname' => $this->hostname,
            'pid' => $this->pid,
            'php_version' => $this->phpVersion,
            'sapi' => $this->sapi,
        ]);
    }
}
