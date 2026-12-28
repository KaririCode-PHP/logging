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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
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

    #[Test]
    public function appendsRecordsToAFile(): void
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

    #[Test]
    public function createsTheDirectoryOnTheFirstWrite(): void
    {
        $path = $this->directory . '/nested/deeper/app.log';
        $sink = new StreamSink(path: $path, directoryPermissions: 0o750);

        self::assertFileDoesNotExist(dirname($path));
        self::assertTrue($sink->write("x\n"));
        self::assertSame(0o750 & ~umask(), fileperms(dirname($path)) & 0o777);
        self::assertSame("x\n", file_get_contents($path));
        $sink->close();
    }

    #[Test]
    public function withoutDirectoryPermissionsNoDirectoryIsCreated(): void
    {
        $sink = new StreamSink(path: $this->directory . '/missing/app.log', directoryPermissions: null);

        self::assertFalse($sink->write("x\n"));
        self::assertSame(1, $sink->failures());
        self::assertDirectoryDoesNotExist($this->directory . '/missing');
    }

    #[Test]
    public function streamWrappersAreUsedAsTheyAre(): void
    {
        $sink = new StreamSink(path: 'php://memory', useLocking: false);

        self::assertTrue($sink->write("x\n"));
        self::assertDirectoryDoesNotExist('php:');
        $sink->close();
    }

    #[Test]
    public function aFailureToOpenIsCountedAndReported(): void
    {
        $file = $this->directory . '/a-file';
        file_put_contents($file, '');
        $sink = new StreamSink($file . '/below/app.log');

        self::assertFalse($sink->write("x\n"));
        self::assertFalse($sink->write("y\n"));
        self::assertSame(2, $sink->failures());
    }

    #[Test]
    public function aWriteThatFailsIsCountedAndReported(): void
    {
        if (!is_writable('/dev/full')) {
            self::markTestSkipped('/dev/full, which fails every write, is not available');
        }

        $sink = new StreamSink('/dev/full');

        self::assertFalse($sink->write("x\n"));
        self::assertSame(1, $sink->failures());
        $sink->close();
    }

    #[Test]
    public function closeReleasesTheFileAndTheNextWriteReopensIt(): void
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

    #[Test]
    public function rejectsAnEmptyPathOrAReadingMode(): void
    {
        foreach ([['', 'a'], ['/tmp/x.log', 'r'], ['/tmp/x.log', 'a+'], ['/tmp/x.log', '']] as [$path, $mode]) {
            try {
                new StreamSink(path: $path, mode: $mode);
                self::fail("expected ConfigurationException for '{$path}' '{$mode}'");
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
                self::assertSame('StreamSink', $e->component);
            }
        }

        foreach (['a', 'ab', 'w', 'wb', 'c', 'cb', 'x', 'xb'] as $mode) {
            self::assertSame(0, new StreamSink(path: $this->directory . '/m.log', mode: $mode)->failures());
        }
    }

    #[Test]
    public function streamWriterWritesEveryByteOrTellsHowManyWentThrough(): void
    {
        $memory = fopen('php://memory', 'w+');
        $readOnly = fopen('php://memory', 'r');
        self::assertIsResource($memory);
        self::assertIsResource($readOnly);

        self::assertSame(100_000, StreamWriter::write($memory, str_repeat('a', 100_000)));
        self::assertSame(0, StreamWriter::write($memory, ''));
        rewind($memory);
        self::assertSame(100_000, strlen((string) stream_get_contents($memory)));
        self::assertSame(0, StreamWriter::write($readOnly, 'x'));

        fclose($memory);
        fclose($readOnly);
    }

    #[Test]
    public function nullSinkAcceptsEverything(): void
    {
        $sink = new NullSink();

        self::assertTrue($sink->write('anything'));
        $sink->flush();
        $sink->close();
        self::assertTrue($sink->write('still'));
    }


    #[Test]
    public function theDefaultDirectoryPermissionsAre0755(): void
    {
        $path = $this->directory . '/created/app.log';
        $sink = new StreamSink($path);

        self::assertTrue($sink->write("x\n"));
        self::assertSame(0o755 & ~umask(), fileperms(dirname($path)) & 0o777);
        $sink->close();
    }

    #[Test]
    public function theStreamOpensOnceForManyWrites(): void
    {
        $path = $this->directory . '/app.log';
        $sink = new StreamSink(path: $path, mode: 'w');

        $sink->write("one\n");
        $sink->write("two\n");
        $sink->close();

        self::assertSame("one\ntwo\n", file_get_contents($path), 'a second open with mode w would have truncated the file');
    }

    #[Test]
    public function theLockIsReleasedAfterEachWrite(): void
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

    #[Test]
    public function aWriteWaitsForAnotherProcessHoldingTheLock(): void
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

    #[Test]
    public function withoutLockingAWriteDoesNotWait(): void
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

    #[Test]
    public function streamWriterCompletesPartialWrites(): void
    {
        ChunkedStream::register(chunk: 3);
        $stream = fopen('chunked://sink', 'w');
        self::assertIsResource($stream);

        self::assertSame(29, StreamWriter::write($stream, 'one record, written in pieces'));
        self::assertSame('one record, written in pieces', ChunkedStream::$written);
        fclose($stream);
    }

    #[Test]
    public function streamWriterGivesUpOnAStreamThatStopsAcceptingData(): void
    {
        ChunkedStream::register(chunk: 3, stalled: true);
        $stream = fopen('chunked://sink', 'w');
        self::assertIsResource($stream);

        self::assertSame(0, StreamWriter::write($stream, 'nothing goes through'));
        self::assertSame('', ChunkedStream::$written);
        fclose($stream);
    }

    #[Test]
    public function flushAndCloseBeforeAnyWriteDoNothing(): void
    {
        $sink = new StreamSink($this->directory . '/never.log');
        $sink->flush();
        $sink->close();

        self::assertFileDoesNotExist($this->directory . '/never.log');
        self::assertSame(0, $sink->failures());
    }

    /** @return iterable<string, array{int, string}> the bytes that fit before the disk is full, and what the stream holds in the end */
    public static function fullDisks(): iterable
    {
        yield 'half a record' => [4, "firs\nthird\n"];
        yield 'nothing' => [0, "third\n"];
        yield 'a whole line of two' => [6, "first\nthird\n"];
        yield 'a break and part of the second record' => [8, "first\nse\nthird\n"];
    }

    #[DataProvider('fullDisks')]
    #[Group('fail-closed')]
    #[Test]
    public function aRecordAfterABrokenOneStartsOnItsOwnLine(int $space, string $written): void
    {
        ChunkedStream::register(chunk: 100, space: $space);
        $sink = new StreamSink(path: 'chunked://sink', useLocking: false);

        self::assertFalse($sink->write("first\nsecond\n"));
        ChunkedStream::leave(0);
        self::assertFalse($sink->write("lost\n"));
        ChunkedStream::leave(100);
        self::assertTrue($sink->write("third\n"));

        self::assertSame($written, ChunkedStream::$written);
        self::assertSame(2, $sink->failures());
        ChunkedStream::leave(100);
        self::assertTrue($sink->write("fourth\n"));
        self::assertSame($written . "fourth\n", ChunkedStream::$written);
    }

    #[Test]
    public function aLineBreakThatAloneFitEndsTheBrokenRecord(): void
    {
        ChunkedStream::register(chunk: 100, space: 4);
        $sink = new StreamSink(path: 'chunked://sink', useLocking: false);
        $sink->write("first\n");
        ChunkedStream::leave(1);

        self::assertFalse($sink->write("second\n"));
        ChunkedStream::leave(100);
        self::assertTrue($sink->write("third\n"));

        self::assertSame("firs\nthird\n", ChunkedStream::$written);
    }
}
