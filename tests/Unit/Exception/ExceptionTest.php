<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Exception;

use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\FormatterException;
use KaririCode\Logging\Exception\HandlerException;
use KaririCode\Logging\Exception\LoggingException;
use KaririCode\Logging\Exception\SinkException;
use PHPUnit\Framework\TestCase;

final class ExceptionTest extends TestCase
{
    public function testLoggingExceptionIsRuntimeException(): void
    {
        $exception = new LoggingException('test');
        self::assertInstanceOf(\RuntimeException::class, $exception);
    }

    public function testHandlerExceptionWriteFailed(): void
    {
        $exception = HandlerException::writeFailed('StreamHandler', 'disk full');
        self::assertStringContainsString('StreamHandler', $exception->getMessage());
        self::assertStringContainsString('disk full', $exception->getMessage());
        self::assertInstanceOf(LoggingException::class, $exception);
    }

    public function testHandlerExceptionCloseFailed(): void
    {
        $exception = HandlerException::closeFailed('StreamHandler', 'handle invalid');
        self::assertStringContainsString('close failed', $exception->getMessage());
    }

    public function testFormatterExceptionEncodingFailed(): void
    {
        $exception = FormatterException::encodingFailed('JsonFormatter', 'invalid UTF-8');
        self::assertStringContainsString('JsonFormatter', $exception->getMessage());
        self::assertStringContainsString('invalid UTF-8', $exception->getMessage());
    }

    public function testConfigurationExceptionUnknownChannel(): void
    {
        $exception = ConfigurationException::unknownChannel('nonexistent');
        self::assertStringContainsString('nonexistent', $exception->getMessage());
    }

    public function testConfigurationExceptionInvalidLevel(): void
    {
        $exception = ConfigurationException::invalidLevel('fatal');
        self::assertStringContainsString('fatal', $exception->getMessage());
    }

    public function testConfigurationExceptionMissingHandler(): void
    {
        $exception = ConfigurationException::missingHandler('app');
        self::assertStringContainsString('app', $exception->getMessage());
    }

    public function testSinkExceptionOpenFailed(): void
    {
        $exception = SinkException::openFailed('/var/log/app.log', 'permission denied');
        self::assertStringContainsString('/var/log/app.log', $exception->getMessage());
        self::assertStringContainsString('permission denied', $exception->getMessage());
    }

    public function testSinkExceptionWriteFailed(): void
    {
        $exception = SinkException::writeFailed('tcp://syslog:514', 'connection refused');
        self::assertStringContainsString('tcp://syslog:514', $exception->getMessage());
    }
}
