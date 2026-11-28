<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Sink;

use KaririCode\Logging\Sink\StreamSink;
use PHPUnit\Framework\TestCase;

final class StreamSinkTest extends TestCase
{
    private string $tempFile;

    protected function setUp(): void
    {
        $this->tempFile = tempnam(sys_get_temp_dir(), 'klog_');
    }

    protected function tearDown(): void
    {
        if (file_exists($this->tempFile)) {
            @unlink($this->tempFile);
        }
    }

    public function testWriteCreatesAndWritesToFile(): void
    {
        $sink = new StreamSink($this->tempFile);

        self::assertTrue($sink->write("test line\n"));
        $sink->close();

        self::assertSame("test line\n", file_get_contents($this->tempFile));
    }

    public function testMultipleWritesAppend(): void
    {
        $sink = new StreamSink($this->tempFile);

        $sink->write("line 1\n");
        $sink->write("line 2\n");
        $sink->close();

        self::assertSame("line 1\nline 2\n", file_get_contents($this->tempFile));
    }

    public function testWriteToMemoryStream(): void
    {
        $sink = new StreamSink('php://memory', useLocking: false, directoryPermissions: null, mode: 'w+');

        self::assertTrue($sink->write('data'));
        $sink->close();
    }

    public function testWriteToInvalidPathReturnsFalse(): void
    {
        $sink = new StreamSink('/nonexistent/path/file.log', directoryPermissions: null);

        self::assertFalse($sink->write('test'));
    }

    public function testErrorCountIncrements(): void
    {
        $sink = new StreamSink('/nonexistent/path/file.log', directoryPermissions: null);

        $sink->write('a');
        $sink->write('b');

        self::assertSame(2, $sink->getErrorCount());
    }

    public function testFlushDoesNotThrow(): void
    {
        $sink = new StreamSink($this->tempFile);
        $sink->write('data');
        $sink->flush();
        $sink->close();

        self::assertSame('data', file_get_contents($this->tempFile));
    }

    public function testCloseIsIdempotent(): void
    {
        $sink = new StreamSink($this->tempFile);
        $sink->write('data');
        $sink->close();
        $sink->close(); // Should not throw

        self::assertSame('data', file_get_contents($this->tempFile));
    }

    public function testCreatesDirectoryAutomatically(): void
    {
        $dir = sys_get_temp_dir() . '/klog_test_' . uniqid();
        $file = $dir . '/app.log';

        try {
            $sink = new StreamSink($file);
            $sink->write('test');
            $sink->close();

            self::assertFileExists($file);
            self::assertSame('test', file_get_contents($file));
        } finally {
            @unlink($file);
            @rmdir($dir);
        }
    }

    public function testLazyInitialization(): void
    {
        $file = sys_get_temp_dir() . '/klog_lazy_' . uniqid() . '.log';

        try {
            $sink = new StreamSink($file);

            // File should not exist yet — lazy init
            self::assertFileDoesNotExist($file);

            $sink->write('triggered');
            $sink->close();

            self::assertFileExists($file);
        } finally {
            @unlink($file);
        }
    }
}
