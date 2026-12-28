<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Exception;

use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\InvalidLevelException;
use KaririCode\Logging\Exception\InvalidTraceContextException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Exception\LoggingException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;

final class ExceptionTest extends TestCase
{
    #[Test]
    public function theCodeTableIsBlock2900To2999UnderLog(): void
    {
        self::assertSame('LOG', LogCode::prefix());
        self::assertSame(2900, LogCode::block()->first);
        self::assertSame(2999, LogCode::block()->last);

        foreach (LogCode::cases() as $code) {
            self::assertTrue(LogCode::block()->contains($code->value), $code->name);
        }
    }

    #[Test]
    public function levelFailuresAreValidationAndThePsr3Exception(): void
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

    #[Test]
    public function traceContextFailuresAreValidation(): void
    {
        $trace = InvalidTraceContextException::traceId();
        $span = InvalidTraceContextException::spanId('parent span');

        self::assertSame('[LOG_2930] A trace ID must be 32 lowercase hexadecimal digits, not all zero (W3C Trace Context).', $trace->getMessage());
        self::assertSame('[LOG_2931] A parent span ID must be 16 lowercase hexadecimal digits, not all zero (W3C Trace Context).', $span->getMessage());
    }

    #[Test]
    public function configurationFailuresNameWhatIsWrong(): void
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

    #[Test]
    public function deliveryFailuresAreRuntimeAndKeepWhatWasThrown(): void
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

    #[Test]
    public function theNulInAnAnonymousClassNameIsEscaped(): void
    {
        $anonymous = new class extends \RuntimeException {};
        $message = DeliveryException::handlerFailed($anonymous::class, $anonymous)->getMessage();

        self::assertStringNotContainsString("\0", $message);
        self::assertStringContainsString('RuntimeException@anonymous\u0000', $message);
    }

    #[Group('fail-closed')]
    #[Test]
    public function quotedNamesCannotForgeALogLine(): void
    {
        $message = ConfigurationException::unknownChannel("audit\n[2026-11-28] app.INFO: forged")->getMessage();

        self::assertStringNotContainsString("\n", $message);
        self::assertStringContainsString('audit\n[2026-11-28]', $message);
    }

    /**
     * Each rule's code, message and typed data (Specification 4.8.1 §8.4; ADR-008).
     *
     * @return iterable<string, array{\Closure(): LoggingException, int, string, array<string, mixed>}>
     */
    public static function rules(): iterable
    {
        yield 'unknownChannel' => [static fn(): LoggingException => ConfigurationException::unknownChannel('audit'), 2910, '[LOG_2910] Channel "audit" is not registered and the registry has no default logger.', ['channel' => 'audit']];
        yield 'channelNameInvalid' => [static fn(): LoggingException => ConfigurationException::channelNameInvalid(), 2911, '[LOG_2911] A channel name must be 1 to 64 letters, digits, ".", "_" or "-", starting with a letter or digit.', []];
        yield 'duplicateChannel' => [static fn(): LoggingException => ConfigurationException::duplicateChannel('app'), 2912, '[LOG_2912] Channel "app" is configured more than once.', ['channel' => 'app']];
        yield 'handlerTypeUnknown' => [static fn(): LoggingException => ConfigurationException::handlerTypeUnknown('app'), 2920, '[LOG_2920] Channel "app": unknown handler type; use stream, rotating, stdout, stderr, socket or null.', ['channel' => 'app', 'key' => 'type']];
        yield 'formatterUnknown' => [static fn(): LoggingException => ConfigurationException::formatterUnknown('app'), 2921, '[LOG_2921] Channel "app": unknown formatter; use json, line or logfmt.', ['channel' => 'app', 'key' => 'formatter']];
        yield 'processorUnknown' => [static fn(): LoggingException => ConfigurationException::processorUnknown('app'), 2922, '[LOG_2922] Channel "app": unknown processor; register it with withProcessor().', ['channel' => 'app', 'key' => 'processors']];
        yield 'channelsNotAMap' => [static fn(): LoggingException => ConfigurationException::channelsNotAMap(), 2923, '[LOG_2923] Channel "logging": "channels" must map names to definitions and "default" must be a channel name.', ['key' => 'channels']];
        yield 'defaultNotAChannel' => [static fn(): LoggingException => ConfigurationException::defaultNotAChannel(), 2923, '[LOG_2923] Channel "logging": "default" must name one of the channels.', ['key' => 'default']];
        yield 'processorNotNamed' => [static fn(): LoggingException => ConfigurationException::processorNotNamed('app'), 2923, '[LOG_2923] Channel "app": each processor must be given by name.', ['channel' => 'app', 'key' => 'processors']];
        yield 'processorFactoryInvalid' => [static fn(): LoggingException => ConfigurationException::processorFactoryInvalid('app'), 2923, '[LOG_2923] Channel "app": the factory of a registered processor must return a Processor.', ['channel' => 'app', 'key' => 'processors']];
        yield 'definitionNotAMap' => [static fn(): LoggingException => ConfigurationException::definitionNotAMap('app'), 2923, '[LOG_2923] Channel "app": a channel and each of its handlers must be a map of settings.', ['channel' => 'app']];
        yield 'settingNotAList' => [static fn(): LoggingException => ConfigurationException::settingNotAList('app', 'handlers'), 2923, '[LOG_2923] Channel "app": "handlers" must be a list.', ['channel' => 'app', 'key' => 'handlers']];
        yield 'settingNotAString' => [static fn(): LoggingException => ConfigurationException::settingNotAString('app', 'path'), 2923, '[LOG_2923] Channel "app": "path" must be a string.', ['channel' => 'app', 'key' => 'path']];
        yield 'settingNotAnInteger' => [static fn(): LoggingException => ConfigurationException::settingNotAnInteger('app', 'maxFiles'), 2923, '[LOG_2923] Channel "app": "maxFiles" must be an integer.', ['channel' => 'app', 'key' => 'maxFiles']];
        yield 'rotationMaxFilesNegative' => [static fn(): LoggingException => ConfigurationException::rotationMaxFilesNegative(), 2990, '[LOG_2990] Invalid RotationPolicy setting: maxFiles must be 0 or more.', ['component' => 'RotationPolicy']];
        yield 'rotationDateFormatInvalid' => [static fn(): LoggingException => ConfigurationException::rotationDateFormatInvalid(), 2990, '[LOG_2990] Invalid RotationPolicy setting: dateFormat must write letters, digits, ".", "_" or "-" and parse back to the same text.', ['component' => 'RotationPolicy']];
        yield 'pipelineContextNotAnArray' => [static fn(): LoggingException => ConfigurationException::pipelineContextNotAnArray(), 2990, '[LOG_2990] Invalid ProcessorPipelineBridge setting: the pipeline must return an array for the context.', ['component' => 'ProcessorPipelineBridge']];
        yield 'exceptionDepthNegative' => [static fn(): LoggingException => ConfigurationException::exceptionDepthNegative(), 2990, '[LOG_2990] Invalid ExceptionProcessor setting: maxTraceDepth and maxPreviousDepth must be 0 or more.', ['component' => 'ExceptionProcessor']];
        yield 'socketAddressInvalid' => [static fn(): LoggingException => ConfigurationException::socketAddressInvalid(), 2990, '[LOG_2990] Invalid SocketSink setting: the host must not be empty, the port must be 0 to 65535 and the timeout above 0.', ['component' => 'SocketSink']];
        yield 'streamPathEmpty' => [static fn(): LoggingException => ConfigurationException::streamPathEmpty(), 2990, '[LOG_2990] Invalid StreamSink setting: the path must not be empty.', ['component' => 'StreamSink']];
        yield 'streamModeInvalid' => [static fn(): LoggingException => ConfigurationException::streamModeInvalid(), 2990, '[LOG_2990] Invalid StreamSink setting: the mode must be a, w, c or x, with an optional b.', ['component' => 'StreamSink']];
        yield 'normalizerLimitBelowOne' => [static fn(): LoggingException => ConfigurationException::normalizerLimitBelowOne(), 2990, '[LOG_2990] Invalid ContextNormalizer setting: maxDepth and maxStringLength must be at least 1.', ['component' => 'ContextNormalizer']];
        yield 'sampleRateOutOfRange' => [static fn(): LoggingException => ConfigurationException::sampleRateOutOfRange(), 2990, '[LOG_2990] Invalid RateSampler setting: every rate must be from 0.0 to 1.0.', ['component' => 'RateSampler']];
        yield 'adaptiveSamplerOutOfRange' => [static fn(): LoggingException => ConfigurationException::adaptiveSamplerOutOfRange(), 2990, '[LOG_2990] Invalid AdaptiveSampler setting: targetPerSecond and windowSeconds must be at least 1 and minimumRate above 0.0 and at most 1.0.', ['component' => 'AdaptiveSampler']];
        yield 'bufferSizeBelowOne' => [static fn(): LoggingException => ConfigurationException::bufferSizeBelowOne(), 2990, '[LOG_2990] Invalid BufferedHandler setting: bufferSize must be at least 1.', ['component' => 'BufferedHandler']];
        yield 'basePathInvalid' => [static fn(): LoggingException => ConfigurationException::basePathInvalid(), 2990, '[LOG_2990] Invalid RotatingFileHandler setting: basePath must name a file, not be empty or end with "/".', ['component' => 'RotatingFileHandler']];
        yield 'levelRangeInverted' => [static fn(): LoggingException => ConfigurationException::levelRangeInverted(), 2990, '[LOG_2990] Invalid FilterHandler setting: maximumLevel must be at least as severe as minimumLevel.', ['component' => 'FilterHandler']];
        yield 'levelUnknown' => [static fn(): LoggingException => InvalidLevelException::levelUnknown(), 2901, '[LOG_2901] Unknown log level; use one of the eight PSR-3 levels.', []];
        yield 'severityUnknown' => [static fn(): LoggingException => InvalidLevelException::severityUnknown(), 2902, '[LOG_2902] Unknown RFC 5424 severity; use 0 to 7.', []];
        yield 'unsupportedType' => [static fn(): LoggingException => InvalidLevelException::unsupportedType('int'), 2903, '[LOG_2903] A log level must be a PSR-3 level name or a LogLevel, not "int".', ['type' => 'int']];
        yield 'traceId' => [static fn(): LoggingException => InvalidTraceContextException::traceId(), 2930, '[LOG_2930] A trace ID must be 32 lowercase hexadecimal digits, not all zero (W3C Trace Context).', []];
        yield 'spanIdInvalid' => [static fn(): LoggingException => InvalidTraceContextException::spanIdInvalid(), 2931, '[LOG_2931] A span ID must be 16 lowercase hexadecimal digits, not all zero (W3C Trace Context).', []];
        yield 'parentSpanIdInvalid' => [static fn(): LoggingException => InvalidTraceContextException::parentSpanIdInvalid(), 2931, '[LOG_2931] A parent span ID must be 16 lowercase hexadecimal digits, not all zero (W3C Trace Context).', []];
        yield 'notWritten' => [static fn(): LoggingException => DeliveryException::notWritten('App\\FileHandler'), 2940, '[LOG_2940] Handler App\\FileHandler did not write the entry.', ['handler' => 'App\\FileHandler']];
        yield 'handlerFailed' => [static fn(): LoggingException => DeliveryException::handlerFailed('App\\FileHandler', new \RuntimeException('x')), 2941, '[LOG_2941] Handler App\\FileHandler threw RuntimeException.', ['handler' => 'App\\FileHandler']];
        yield 'processorFailed' => [static fn(): LoggingException => DeliveryException::processorFailed('App\\GeoProcessor', new \RuntimeException('x')), 2942, '[LOG_2942] Processor App\\GeoProcessor threw RuntimeException; the entry went on without it.', ['processor' => 'App\\GeoProcessor']];
        yield 'samplerFailed' => [static fn(): LoggingException => DeliveryException::samplerFailed('App\\Sampler', new \RuntimeException('x')), 2943, '[LOG_2943] Sampler App\\Sampler threw RuntimeException; the entry was kept.', ['sampler' => 'App\\Sampler']];
    }

    /**
     * @param \Closure(): LoggingException $build
     * @param array<string, mixed>         $data
     */
    #[Test]
    #[DataProvider('rules')]
    public function eachRuleHasItsCodeItsMessageAndItsData(\Closure $build, int $code, string $message, array $data): void
    {
        $failure = $build();
        $carried = [];

        foreach (new \ReflectionObject($failure)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $value = $property->getValue($failure);

            if ($property->getDeclaringClass()->getName() === $failure::class && 'errorCode' !== $property->getName() && null !== $value) {
                $carried[$property->getName()] = $value;
            }
        }

        self::assertSame($code, $failure->getCode());
        self::assertSame($message, $failure->getMessage());
        self::assertSame($data, $carried);
    }

    #[Test]
    public function theFactoriesThatTakeATextOrRepeatARejectedValueAreDeprecated(): void
    {
        $replaced = [
            ConfigurationException::class => ['invalidChannelName', 'unknownHandlerType', 'unknownFormatter', 'unknownProcessor', 'invalidDefinition', 'invalidSetting'],
            InvalidLevelException::class => ['unknownLevel', 'unknownSeverity'],
            InvalidTraceContextException::class => ['spanId'],
        ];

        foreach ($replaced as $class => $methods) {
            foreach ($methods as $method) {
                self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Removed in 6\.0\.0/', (string) new \ReflectionMethod($class, $method)->getDocComment(), "{$class}::{$method}");
            }
        }
    }
}
