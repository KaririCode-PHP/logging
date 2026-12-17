<?php

declare(strict_types=1);

/*
 * The workload of the lane logging-log, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application logs on the requests it
 * serves. Devkit passes the number of passes in $argv[1] and counts the
 * instructions of one steady pass. A pass logs 1,000 entries with a context
 * of three keys through the README's channel: the trace, sanitization and
 * exception processors, and a JSON handler. The sink counts the bytes it is
 * given (E-094), and a run whose count of written entries differs from the
 * expected one fails (ADR-008).
 */

use KaririCode\Logging\Contract\Sink;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Core\Processor\ExceptionProcessor;
use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Core\Processor\TraceContextProcessor;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// logger, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_ENTRIES = 1_000;

/** Counts what the handler writes instead of writing it. */
final class LaneSink implements Sink
{
    public int $entries = 0;

    public int $bytes = 0;

    #[\Override]
    public function write(string $data): bool
    {
        ++$this->entries;
        $this->bytes += strlen($data);

        return true;
    }

    #[\Override]
    public function flush(): void {}

    #[\Override]
    public function close(): void {}
}

$passes = (int) ($argv[1] ?? 1);
$sink = new LaneSink();
$logger = new ChannelLogger(
    channel: 'payments',
    handlers: [new StreamHandler(sink: $sink, formatter: new JsonFormatter())],
    processors: [new TraceContextProcessor(), new SanitizationProcessor(), new ExceptionProcessor()],
);

for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < LANE_ENTRIES; ++$i) {
        $logger->info('Charged {amount}', ['amount' => '10.00', 'order' => 4217, 'card_number' => '4111 1111 1111 1111']);
    }
}

if ($sink->entries !== $passes * LANE_ENTRIES || $sink->bytes < $sink->entries) {
    fwrite(STDERR, sprintf("The lane wrote %d of %d entries.\n", $sink->entries, $passes * LANE_ENTRIES));
    exit(1);
}
