<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: ConfigurationException ────────────────────────────────
// The deployment is wrong: channels, definitions, settings.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports what the application set up wrong: a channel the registry does
 * not hold, a channel name that would not survive in a log line, a logger
 * definition with an unknown handler type, formatter or processor, or a
 * setting out of range. It is thrown while loggers are built, never while
 * they log; an operator fixes it, and retrying never helps.
 *
 * Preconditions: built only through its named constructors; channel names,
 * types and processor names go through quote().
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelRegistry;
 * use KaririCode\Logging\Exception\ConfigurationException;
 * use KaririCode\Logging\Exception\LogCode;
 *
 * try {
 *     new ChannelRegistry()->get('audit');
 * } catch (ConfigurationException $refused) {
 *     assert($refused->channel === 'audit');
 *     assert($refused->errorCode === LogCode::UnknownChannel);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-004; Spec V4.3.3 §8.4 (Configuration family). ARFA 1.3
 * P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class ConfigurationException extends ConfigurationBase implements LoggingException
{
    /** The channel the failure concerns. */
    public private(set) ?string $channel = null;

    /** The key of a logger definition that holds the wrong value: "channels", "default", "processors"… */
    public private(set) ?string $key = null;

    /** The class whose setting is out of range, by its short name. */
    public private(set) ?string $component = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-008).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function unknownChannel(string $channel): self
    {
        $unknown = new self(LogCode::UnknownChannel, 'Channel ' . self::quote($channel) . ' is not registered and the registry has no default logger.');
        $unknown->channel = $channel;

        return $unknown;
    }

    public static function channelNameInvalid(): self
    {
        return new self(LogCode::InvalidChannelName, 'A channel name must be 1 to 64 letters, digits, ".", "_" or "-", starting with a letter or digit.');
    }

    public static function duplicateChannel(string $channel): self
    {
        $duplicate = new self(LogCode::DuplicateChannel, 'Channel ' . self::quote($channel) . ' is configured more than once.');
        $duplicate->channel = $channel;

        return $duplicate;
    }

    public static function handlerTypeUnknown(string $channel): self
    {
        $unknown = new self(LogCode::UnknownHandlerType, 'Channel ' . self::quote($channel) . ': unknown handler type; use stream, rotating, stdout, stderr, socket or null.');
        $unknown->channel = $channel;
        $unknown->key = 'type';

        return $unknown;
    }

    public static function formatterUnknown(string $channel): self
    {
        $unknown = new self(LogCode::UnknownFormatter, 'Channel ' . self::quote($channel) . ': unknown formatter; use json, line or logfmt.');
        $unknown->channel = $channel;
        $unknown->key = 'formatter';

        return $unknown;
    }

    public static function processorUnknown(string $channel): self
    {
        $unknown = new self(LogCode::UnknownProcessor, 'Channel ' . self::quote($channel) . ': unknown processor; register it with withProcessor().');
        $unknown->channel = $channel;
        $unknown->key = 'processors';

        return $unknown;
    }

    public static function channelsNotAMap(): self
    {
        $invalid = new self(LogCode::InvalidDefinition, 'Channel "logging": "channels" must map names to definitions and "default" must be a channel name.');
        $invalid->key = 'channels';

        return $invalid;
    }

    public static function defaultNotAChannel(): self
    {
        $invalid = new self(LogCode::InvalidDefinition, 'Channel "logging": "default" must name one of the channels.');
        $invalid->key = 'default';

        return $invalid;
    }

    public static function processorNotNamed(string $channel): self
    {
        $invalid = new self(LogCode::InvalidDefinition, 'Channel ' . self::quote($channel) . ': each processor must be given by name.');
        $invalid->channel = $channel;
        $invalid->key = 'processors';

        return $invalid;
    }

    public static function processorFactoryInvalid(string $channel): self
    {
        $invalid = new self(LogCode::InvalidDefinition, 'Channel ' . self::quote($channel) . ': the factory of a registered processor must return a Processor.');
        $invalid->channel = $channel;
        $invalid->key = 'processors';

        return $invalid;
    }

    public static function definitionNotAMap(string $channel): self
    {
        $invalid = new self(LogCode::InvalidDefinition, 'Channel ' . self::quote($channel) . ': a channel and each of its handlers must be a map of settings.');
        $invalid->channel = $channel;

        return $invalid;
    }

    public static function settingNotAList(string $channel, string $key): self
    {
        $invalid = new self(LogCode::InvalidDefinition, 'Channel ' . self::quote($channel) . ': ' . self::quote($key) . ' must be a list.');
        $invalid->channel = $channel;
        $invalid->key = $key;

        return $invalid;
    }

    public static function settingNotAString(string $channel, string $key): self
    {
        $invalid = new self(LogCode::InvalidDefinition, 'Channel ' . self::quote($channel) . ': ' . self::quote($key) . ' must be a string.');
        $invalid->channel = $channel;
        $invalid->key = $key;

        return $invalid;
    }

    public static function settingNotAnInteger(string $channel, string $key): self
    {
        $invalid = new self(LogCode::InvalidDefinition, 'Channel ' . self::quote($channel) . ': ' . self::quote($key) . ' must be an integer.');
        $invalid->channel = $channel;
        $invalid->key = $key;

        return $invalid;
    }

    /** $channel is where the unknown level name was given, for the channel or for one of its handlers. */
    public static function levelNotAPsr3Name(string $channel, InvalidLevelException $previous): self
    {
        $unknown = new self(errorCode: LogCode::InvalidDefinition, message: 'Channel ' . self::quote($channel) . ': "level" must be a PSR-3 level: emergency, alert, critical, error, warning, notice, info or debug.', previous: $previous);
        $unknown->channel = $channel;
        $unknown->key = 'level';

        return $unknown;
    }

    public static function rotationMaxFilesNegative(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid RotationPolicy setting: maxFiles must be 0 or more.');
        $invalid->component = 'RotationPolicy';

        return $invalid;
    }

    public static function rotationDateFormatInvalid(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid RotationPolicy setting: dateFormat must write letters, digits, ".", "_" or "-" and parse back to the same text.');
        $invalid->component = 'RotationPolicy';

        return $invalid;
    }

    public static function pipelineContextNotAnArray(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid ProcessorPipelineBridge setting: the pipeline must return an array for the context.');
        $invalid->component = 'ProcessorPipelineBridge';

        return $invalid;
    }

    public static function exceptionDepthNegative(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid ExceptionProcessor setting: maxTraceDepth and maxPreviousDepth must be 0 or more.');
        $invalid->component = 'ExceptionProcessor';

        return $invalid;
    }

    public static function socketAddressInvalid(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid SocketSink setting: the host must not be empty, the port must be 0 to 65535 and the timeout above 0.');
        $invalid->component = 'SocketSink';

        return $invalid;
    }

    public static function streamPathEmpty(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid StreamSink setting: the path must not be empty.');
        $invalid->component = 'StreamSink';

        return $invalid;
    }

    public static function streamModeInvalid(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid StreamSink setting: the mode must be a, w, c or x, with an optional b.');
        $invalid->component = 'StreamSink';

        return $invalid;
    }

    public static function normalizerLimitBelowOne(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid ContextNormalizer setting: maxDepth and maxStringLength must be at least 1.');
        $invalid->component = 'ContextNormalizer';

        return $invalid;
    }

    public static function sampleRateOutOfRange(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid RateSampler setting: every rate must be from 0.0 to 1.0.');
        $invalid->component = 'RateSampler';

        return $invalid;
    }

    public static function adaptiveSamplerOutOfRange(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid AdaptiveSampler setting: targetPerSecond and windowSeconds must be at least 1 and minimumRate above 0.0 and at most 1.0.');
        $invalid->component = 'AdaptiveSampler';

        return $invalid;
    }

    public static function bufferSizeBelowOne(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid BufferedHandler setting: bufferSize must be at least 1.');
        $invalid->component = 'BufferedHandler';

        return $invalid;
    }

    public static function basePathInvalid(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid RotatingFileHandler setting: basePath must name a file, not be empty or end with "/".');
        $invalid->component = 'RotatingFileHandler';

        return $invalid;
    }

    public static function levelRangeInverted(): self
    {
        $invalid = new self(LogCode::InvalidSetting, 'Invalid FilterHandler setting: maximumLevel must be at least as severe as minimumLevel.');
        $invalid->component = 'FilterHandler';

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use channelNameInvalid(), which does not repeat the rejected name (Specification 4.8.1 §8.4, E-047; ADR-008).
     */
    public static function invalidChannelName(string $channel): self
    {
        return new self(LogCode::InvalidChannelName, 'Channel name ' . self::quote($channel) . ' must be 1 to 64 letters, digits, ".", "_" or "-", starting with a letter or digit.');
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use handlerTypeUnknown(), which does not repeat the rejected type (Specification 4.8.1 §8.4, E-047; ADR-008).
     */
    public static function unknownHandlerType(string $channel, string $type): self
    {
        $unknown = new self(LogCode::UnknownHandlerType, 'Channel ' . self::quote($channel) . ': unknown handler type ' . self::quote($type) . '; use stream, rotating, stdout, stderr, socket or null.');
        $unknown->channel = $channel;

        return $unknown;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use formatterUnknown(), which does not repeat the rejected name (Specification 4.8.1 §8.4, E-047; ADR-008).
     */
    public static function unknownFormatter(string $channel, string $formatter): self
    {
        $unknown = new self(LogCode::UnknownFormatter, 'Channel ' . self::quote($channel) . ': unknown formatter ' . self::quote($formatter) . '; use json, line or logfmt.');
        $unknown->channel = $channel;

        return $unknown;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use processorUnknown(), which does not repeat the rejected name (Specification 4.8.1 §8.4, E-047; ADR-008).
     */
    public static function unknownProcessor(string $channel, string $processor): self
    {
        $unknown = new self(LogCode::UnknownProcessor, 'Channel ' . self::quote($channel) . ': unknown processor ' . self::quote($processor) . '; register it with withProcessor().');
        $unknown->channel = $channel;

        return $unknown;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, such as settingNotAList() (Specification 4.8.1 §8.4; ADR-008).
     */
    public static function invalidDefinition(string $channel, string $reason): self
    {
        $invalid = new self(LogCode::InvalidDefinition, 'Channel ' . self::quote($channel) . ": {$reason}.");
        $invalid->channel = $channel;

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, such as bufferSizeBelowOne() (Specification 4.8.1 §8.4; ADR-008).
     */
    public static function invalidSetting(string $component, string $reason): self
    {
        $invalid = new self(LogCode::InvalidSetting, "Invalid {$component} setting: {$reason}.");
        $invalid->component = $component;

        return $invalid;
    }
}
