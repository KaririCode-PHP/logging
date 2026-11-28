<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Exception;

use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\InvalidLevelException;
use KaririCode\Logging\Exception\InvalidTraceContextException;
use KaririCode\Logging\Exception\LogCode;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;

final class ExceptionTest extends TestCase
{
    public function testTheCodeTableIsBlock2900To2999UnderLog(): void
    {
        self::assertSame('LOG', LogCode::prefix());
        self::assertSame(2900, LogCode::block()->first);
        self::assertSame(2999, LogCode::block()->last);

        foreach (LogCode::cases() as $code) {
            self::assertTrue(LogCode::block()->contains($code->value), $code->name);
        }
    }

    public function testLevelFailuresAreValidationAndThePsr3Exception(): void
    {
        $unknown = InvalidLevelException::unknownLevel('verbose');
        $severity = InvalidLevelException::unknownSeverity(9);
        $type = InvalidLevelException::unsupportedType('int');

        foreach ([$unknown, $severity, $type] as $exception) {
            self::assertTrue(new \ReflectionClass($exception)->isSubclassOf(InvalidArgumentException::class), 'the exception PSR-3 asks for');
            self::assertSame($exception->errorCode->value, $exception->getCode());
        }

        self::assertSame(2901, $unknown->getCode());
        self::assertSame(2902, $severity->getCode());
        self::assertSame('[LOG_2903] A log level must be a PSR-3 level name or a LogLevel, not "int".', $type->getMessage());
    }

    public function testTraceContextFailuresAreValidation(): void
    {
        $trace = InvalidTraceContextException::traceId();
        $span = InvalidTraceContextException::spanId('parent span');

        self::assertSame('[LOG_2930] A trace ID must be 32 lowercase hexadecimal digits, not all zero (W3C Trace Context).', $trace->getMessage());
        self::assertSame('[LOG_2931] A parent span ID must be 16 lowercase hexadecimal digits, not all zero (W3C Trace Context).', $span->getMessage());
    }

    public function testConfigurationFailuresNameWhatIsWrong(): void
    {
        $cases = [
            [ConfigurationException::unknownChannel('audit'), 2910, '[LOG_2910] Channel "audit" is not registered and the registry has no default logger.'],
            [ConfigurationException::invalidChannelName('a b'), 2911, '[LOG_2911] Channel name "a b" must be 1 to 64 letters, digits, ".", "_" or "-", starting with a letter or digit.'],
            [ConfigurationException::duplicateChannel('app'), 2912, '[LOG_2912] Channel "app" is configured more than once.'],
            [ConfigurationException::unknownHandlerType('app', 'kafka'), 2920, '[LOG_2920] Channel "app": unknown handler type "kafka"; use stream, rotating, stdout, stderr, socket or null.'],
            [ConfigurationException::unknownFormatter('app', 'xml'), 2921, '[LOG_2921] Channel "app": unknown formatter "xml"; use json, line or logfmt.'],
            [ConfigurationException::unknownProcessor('app', 'geo'), 2922, '[LOG_2922] Channel "app": unknown processor "geo"; register it with withProcessor().'],
            [ConfigurationException::invalidDefinition('app', '"handlers" must be a list'), 2923, '[LOG_2923] Channel "app": "handlers" must be a list.'],
            [ConfigurationException::invalidSetting('BufferedHandler', 'bufferSize must be at least 1'), 2990, '[LOG_2990] Invalid BufferedHandler setting: bufferSize must be at least 1.'],
        ];

        foreach ($cases as [$exception, $code, $message]) {
            self::assertSame($code, $exception->getCode());
            self::assertSame($message, $exception->getMessage());
        }
    }

    public function testDeliveryFailuresAreRuntimeAndKeepWhatWasThrown(): void
    {
        $thrown = new \RuntimeException('disk full while writing card 4111 1111 1111 1111');
        $handler = DeliveryException::handlerFailed('App\FileHandler', $thrown);
        $processor = DeliveryException::processorFailed('App\GeoProcessor', $thrown);
        $sampler = DeliveryException::samplerFailed('App\Sampler', $thrown);
        $notWritten = DeliveryException::notWritten('App\FileHandler');

        foreach ([$handler, $processor, $sampler] as $exception) {
            self::assertSame($thrown, $exception->getPrevious());
            self::assertStringNotContainsString('4111', $exception->getMessage(), 'the message of what was thrown stays out');
        }

        self::assertSame('[LOG_2941] Handler App\FileHandler threw RuntimeException.', $handler->getMessage());
        self::assertSame('[LOG_2942] Processor App\GeoProcessor threw RuntimeException; the entry went on without it.', $processor->getMessage());
        self::assertSame('[LOG_2943] Sampler App\Sampler threw RuntimeException; the entry was kept.', $sampler->getMessage());
        self::assertSame('[LOG_2940] Handler App\FileHandler did not write the entry.', $notWritten->getMessage());
        self::assertNull($notWritten->getPrevious());
    }

    public function testTheNulInAnAnonymousClassNameIsEscaped(): void
    {
        $anonymous = new class extends \RuntimeException {};
        $message = DeliveryException::handlerFailed($anonymous::class, $anonymous)->getMessage();

        self::assertStringNotContainsString("\0", $message);
        self::assertStringContainsString('RuntimeException@anonymous\u0000', $message);
    }

    public function testQuotedNamesCannotForgeALogLine(): void
    {
        $message = ConfigurationException::unknownChannel("audit\n[2026-11-28] app.INFO: forged")->getMessage();

        self::assertStringNotContainsString("\n", $message);
        self::assertStringContainsString('audit\n[2026-11-28]', $message);
    }
}
