<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Sink;

use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Sink\NullSink;
use KaririCode\Logging\Core\Sink\StreamSink;
use KaririCode\Logging\Core\Sink\StreamWriter;
use KaririCode\Logging\Tests\Unit\Double\ChunkedStream;
use KaririCode\Logging\Tests\Unit\Double\Temporary;
use PHPUnit\Framework\TestCase;

final class StreamSinkTest extends TestCase
{
    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = Temporary::directory();
    }

    #[\Override]
    protected function tearDown(): void
    {
        Temporary::remove($this->directory);
    }

    public function testAppendsRecordsToAFile(): void
    {
        $path = $this->directory . '/app.log';
        $first = new StreamSink($path);

        self::assertTrue($first->write("one\n"));
        $first->close();
        $second = new StreamSink($path);
        self::assertTrue($second->write("two\n"));
        $second->flush();

        self::assertSame("one\ntwo\n", file_get_contents($path));
        self::assertSame(0, $second->failures());
        $second->close();
    }

    public function testCreatesTheDirectoryOnTheFirstWrite(): void
    {
        $path = $this->directory . '/nested/deeper/app.log';
        $sink = new StreamSink(path: $path, directoryPermissions: 0o750);

        self::assertFileDoesNotExist(dirname($path));
        self::assertTrue($sink->write("x\n"));
        self::assertSame(0o750 & ~umask(), fileperms(dirname($path)) & 0o777);
        self::assertSame("x\n", file_get_contents($path));
        $sink->close();
    }

    public function testWithoutDirectoryPermissionsNoDirectoryIsCreated(): void
    {
        $sink = new StreamSink(path: $this->directory . '/missing/app.log', directoryPermissions: null);

        self::assertFalse($sink->write("x\n"));
        self::assertSame(1, $sink->failures());
        self::assertDirectoryDoesNotExist($this->directory . '/missing');
    }

    public function testStreamWrappersAreUsedAsTheyAre(): void
    {
        $sink = new StreamSink(path: 'php://memory', useLocking: false);

        self::assertTrue($sink->write("x\n"));
        self::assertDirectoryDoesNotExist('php:');
        $sink->close();
    }

    public function testAFailureToOpenIsCountedAndReported(): void
    {
        $file = $this->directory . '/a-file';
        file_put_contents($file, '');
        $sink = new StreamSink($file . '/below/app.log');

        self::assertFalse($sink->write("x\n"));
        self::assertFalse($sink->write("y\n"));
        self::assertSame(2, $sink->failures());
    }

    public function testAWriteThatFailsIsCountedAndReported(): void
    {
        if (!is_writable('/dev/full')) {
            self::markTestSkipped('/dev/full, which fails every write, is not available');
        }

        $sink = new StreamSink('/dev/full');

        self::assertFalse($sink->write("x\n"));
        self::assertSame(1, $sink->failures());
        $sink->close();
    }

    public function testCloseReleasesTheFileAndTheNextWriteReopensIt(): void
    {
        $path = $this->directory . '/app.log';
        $sink = new StreamSink(path: $path, mode: 'w');

        $sink->write("first\n");
        $sink->close();
        $sink->close();
        $sink->write("second\n");
        $sink->close();

        self::assertSame("second\n", file_get_contents($path), 'mode w truncates on each open');
    }

    public function testRejectsAnEmptyPathOrAReadingMode(): void
    {
        foreach ([['', 'a'], ['/tmp/x.log', 'r'], ['/tmp/x.log', 'a+'], ['/tmp/x.log', '']] as [$path, $mode]) {
            try {
                new StreamSink(path: $path, mode: $mode);
                self::fail("expected ConfigurationException for '{$path}' '{$mode}'");
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
            }
        }

        foreach (['a', 'ab', 'w', 'wb', 'c', 'cb', 'x', 'xb'] as $mode) {
            self::assertSame(0, new StreamSink(path: $this->directory . '/m.log', mode: $mode)->failures());
        }
    }

    public function testStreamWriterWritesEveryByteOrReportsFailure(): void
    {
        $memory = fopen('php://memory', 'w+');
        $readOnly = fopen('php://memory', 'r');
        self::assertIsResource($memory);
        self::assertIsResource($readOnly);

        self::assertTrue(StreamWriter::writeAll($memory, str_repeat('a', 100_000)));
        self::assertTrue(StreamWriter::writeAll($memory, ''));
        rewind($memory);
        self::assertSame(100_000, strlen((string) stream_get_contents($memory)));
        self::assertFalse(StreamWriter::writeAll($readOnly, 'x'));

        fclose($memory);
        fclose($readOnly);
    }

    public function testNullSinkAcceptsEverything(): void
    {
        $sink = new NullSink();

        self::assertTrue($sink->write('anything'));
        $sink->flush();
        $sink->close();
        self::assertTrue($sink->write('still'));
    }


    public function testTheDefaultDirectoryPermissionsAre0755(): void
    {
        $path = $this->directory . '/created/app.log';
        $sink = new StreamSink($path);

        self::assertTrue($sink->write("x\n"));
        self::assertSame(0o755 & ~umask(), fileperms(dirname($path)) & 0o777);
        $sink->close();
    }

    public function testTheStreamOpensOnceForManyWrites(): void
    {
        $path = $this->directory . '/app.log';
        $sink = new StreamSink(path: $path, mode: 'w');

        $sink->write("one\n");
        $sink->write("two\n");
        $sink->close();

        self::assertSame("one\ntwo\n", file_get_contents($path), 'a second open with mode w would have truncated the file');
    }

    public function testTheLockIsReleasedAfterEachWrite(): void
    {
        $path = $this->directory . '/app.log';
        $sink = new StreamSink($path);
        $sink->write("x\n");
        $other = fopen($path, 'a');
        self::assertIsResource($other);

        self::assertTrue(flock($other, LOCK_EX | LOCK_NB), 'the sink still holds the lock');

        flock($other, LOCK_UN);
        fclose($other);
        $sink->close();
    }

    public function testAWriteWaitsForAnotherProcessHoldingTheLock(): void
    {
        $path = $this->directory . '/app.log';
        $script = '$h = fopen(' . var_export($path, true) . ', "a"); flock($h, LOCK_EX); echo "locked\n"; fflush(STDOUT); usleep(400000); flock($h, LOCK_UN);';
        $process = proc_open([\PHP_BINARY, '-r', $script], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        self::assertSame("locked\n", fgets($pipes[1]));

        $start = hrtime(true);
        self::assertTrue(new StreamSink($path)->write("after the lock\n"));
        $waited = (hrtime(true) - $start) / 1e6;

        fclose($pipes[1]);
        proc_close($process);
        self::assertGreaterThan(250.0, $waited, 'the write did not wait for the lock');
        self::assertSame("after the lock\n", file_get_contents($path));
    }

    public function testWithoutLockingAWriteDoesNotWait(): void
    {
        $path = $this->directory . '/app.log';
        touch($path);
        $holder = fopen($path, 'a');
        self::assertIsResource($holder);
        flock($holder, LOCK_EX);

        self::assertTrue(new StreamSink(path: $path, useLocking: false)->write("x\n"));

        flock($holder, LOCK_UN);
        fclose($holder);
    }

    public function testStreamWriterCompletesPartialWrites(): void
    {
        ChunkedStream::register(chunk: 3);
        $stream = fopen('chunked://sink', 'w');
        self::assertIsResource($stream);

        self::assertTrue(StreamWriter::writeAll($stream, 'one record, written in pieces'));
        self::assertSame('one record, written in pieces', ChunkedStream::$written);
        fclose($stream);
    }

    public function testStreamWriterGivesUpOnAStreamThatStopsAcceptingData(): void
    {
        ChunkedStream::register(chunk: 3, stalled: true);
        $stream = fopen('chunked://sink', 'w');
        self::assertIsResource($stream);

        self::assertFalse(StreamWriter::writeAll($stream, 'nothing goes through'));
        self::assertSame('', ChunkedStream::$written);
        fclose($stream);
    }

    public function testFlushAndCloseBeforeAnyWriteDoNothing(): void
    {
        $sink = new StreamSink($this->directory . '/never.log');
        $sink->flush();
        $sink->close();

        self::assertFileDoesNotExist($this->directory . '/never.log');
        self::assertSame(0, $sink->failures());
    }
}
