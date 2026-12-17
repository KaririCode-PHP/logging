<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** StdoutSink writes to the process's own standard output and error, so it runs in a child PHP process. */
final class StdoutSinkTest extends TestCase
{
    #[Test]
    public function writesToStandardOutput(): void
    {
        [$stdout, $stderr] = $this->child('$sink = new StdoutSink(); var_export($sink->write("out\n")); $sink->flush(); $sink->close(); $sink->write("again\n");');

        self::assertSame("out\ntrueagain\n", $stdout);
        self::assertSame('', $stderr);
    }

    #[Test]
    public function writesToStandardErrorWhenAsked(): void
    {
        [$stdout, $stderr] = $this->child('$sink = new StdoutSink(useStderr: true); $sink->write("err\n"); $sink->flush(); $sink->close();');

        self::assertSame('', $stdout);
        self::assertSame("err\n", $stderr);
    }

    #[Test]
    public function flushAndCloseBeforeAnyWriteDoNothing(): void
    {
        [$stdout, $stderr] = $this->child('$sink = new StdoutSink(); $sink->flush(); $sink->close(); echo "done";');

        self::assertSame('done', $stdout);
        self::assertSame('', $stderr);
    }

    /** @return array{string, string} standard output and error of the child */
    private function child(string $code): array
    {
        $script = 'require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . '; use KaririCode\Logging\Core\Sink\StdoutSink; ' . $code;
        $process = proc_open([\PHP_BINARY, '-d', 'display_errors=stderr', '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $stderr);

        return [$stdout, $stderr];
    }
}
