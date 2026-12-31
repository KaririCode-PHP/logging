<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Sink;

use KaririCode\Logging\Core\Sink\SocketSink;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Tests\Unit\Double\Temporary;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SocketSinkTest extends TestCase
{
    /** @var resource|null */
    private mixed $server = null;

    private int $port = 0;

    #[\Override]
    protected function setUp(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        self::assertIsResource($server, (string) $errorMessage);
        $this->server = $server;
        $this->port = (int) substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1);
    }

    #[\Override]
    protected function tearDown(): void
    {
        if ($this->server !== null) {
            fclose($this->server);
        }
    }

    #[Test]
    public function writesRecordsToTheCollector(): void
    {
        $sink = new SocketSink(host: '127.0.0.1', port: $this->port, timeout: 2.5, persistent: false);

        self::assertTrue($sink->write("one\n"));
        self::assertTrue($sink->write("two\n"));
        $sink->flush();

        self::assertSame("one\ntwo\n", $this->receive(8));
        self::assertSame(0, $sink->failures());
        $sink->close();
        $sink->close();
    }

    #[Test]
    public function aHostMayNameItsTransport(): void
    {
        $sink = new SocketSink(host: 'tcp://127.0.0.1', port: $this->port, persistent: false);

        self::assertTrue($sink->write("x\n"));
        self::assertSame("x\n", $this->receive(2));
        $sink->close();
    }

    #[Test]
    public function writesRecordsOverUdp(): void
    {
        $collector = stream_socket_server('udp://127.0.0.1:0', $errorCode, $errorMessage, STREAM_SERVER_BIND);
        self::assertIsResource($collector, (string) $errorMessage);
        stream_set_timeout($collector, 2);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($collector, false), ':'), 1);
        $sink = new SocketSink(host: 'udp://127.0.0.1', port: $port, timeout: 1.0, persistent: false);

        self::assertTrue($sink->write("one\n"));
        self::assertTrue($sink->write("two\n"));

        // One datagram for each record.
        self::assertSame(["one\n", "two\n"], [fread($collector, 100), fread($collector, 100)]);
        $sink->close();
        fclose($collector);
    }

    #[Test]
    public function writesRecordsToAUnixSocket(): void
    {
        $directory = Temporary::directory();
        $collector = stream_socket_server('unix://' . $directory . '/log.sock', $errorCode, $errorMessage);
        self::assertIsResource($collector, (string) $errorMessage);
        $sink = new SocketSink(host: 'unix://' . $directory . '/log.sock', port: 0, timeout: 1.0, persistent: false);

        self::assertTrue($sink->write("one\n"));
        $connection = stream_socket_accept($collector, 2.0);
        self::assertIsResource($connection);

        self::assertSame("one\n", fgets($connection));
        $sink->close();
        fclose($connection);
        fclose($collector);
        Temporary::remove($directory);
    }

    #[Test]
    public function aPersistentSocketWorksTheSame(): void
    {
        $sink = new SocketSink(host: '127.0.0.1', port: $this->port, timeout: 1.0);

        self::assertTrue($sink->write("kept\n"));
        self::assertSame("kept\n", $this->receive(5));
        $sink->close();
    }

    #[Test]
    public function noCollectorIsAFailureAndTheNextWriteTriesAgain(): void
    {
        self::assertNotNull($this->server);
        fclose($this->server);
        $this->server = null;
        $sink = new SocketSink(host: '127.0.0.1', port: $this->port, timeout: 0.5, persistent: false);

        self::assertFalse($sink->write("lost\n"));
        self::assertFalse($sink->write("lost\n"));
        self::assertSame(2, $sink->failures());
    }

    #[Test]
    public function rejectsAnUnusableAddressOrTimeout(): void
    {
        $cases = [['', 514, 1.0], ['127.0.0.1', -1, 1.0], ['127.0.0.1', 65_536, 1.0], ['127.0.0.1', 514, 0.0], ['127.0.0.1', 514, -1.0]];

        foreach ($cases as [$host, $port, $timeout]) {
            try {
                new SocketSink(host: $host, port: $port, timeout: $timeout);
                self::fail("expected ConfigurationException for {$host}:{$port} {$timeout}");
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
                self::assertSame('SocketSink', $e->component);
            }
        }

        self::assertSame(0, new SocketSink(host: 'unix:///run/log.sock', port: 0)->failures());
        self::assertSame(0, new SocketSink(host: 'collector', port: 65_535, timeout: 0.001)->failures());
    }

    private function receive(int $bytes): string
    {
        self::assertNotNull($this->server);
        $connection = stream_socket_accept($this->server, 2.0);
        self::assertIsResource($connection);
        stream_set_timeout($connection, 2);
        $data = '';

        while (strlen($data) < $bytes && !feof($connection)) {
            $chunk = fread($connection, max(1, $bytes - strlen($data)));

            if ($chunk === false || $chunk === '') {
                break;
            }

            $data .= $chunk;
        }

        fclose($connection);

        return $data;
    }


    #[Test]
    public function aFailedWriteClosesTheSocketSoTheNextOneReconnects(): void
    {
        self::assertNotNull($this->server);
        $sink = new SocketSink(host: '127.0.0.1', port: $this->port, timeout: 1.0, persistent: false);
        self::assertTrue($sink->write("first\n"));
        $first = stream_socket_accept($this->server, 2.0);
        self::assertIsResource($first);
        fclose($first);

        $failed = false;

        for ($i = 0; $i < 200 && !$failed; ++$i) {
            $failed = !$sink->write(str_repeat('x', 8_192));
            usleep(1_000);
        }

        self::assertTrue($failed, 'a write to the closed connection failed');
        self::assertSame(1, $sink->failures());
        self::assertTrue($sink->write("reconnected\n"));
        self::assertSame("reconnected\n", $this->receive(12));
        $sink->close();
    }
}
