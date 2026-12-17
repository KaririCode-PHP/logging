# Upgrading kariricode/logging

## From 4.x to 5.0

5.0 moves the folders of `src/` to the project structure of the
KaririCode Specification (§31). The classes keep their names and their
behaviour; only the imports change:

| 4.x | 5.0 |
|---|---|
| `KaririCode\Logging\Formatter\` | `KaririCode\Logging\Core\Formatter\` |
| `KaririCode\Logging\Handler\` | `KaririCode\Logging\Core\Handler\` |
| `KaririCode\Logging\Processor\` | `KaririCode\Logging\Core\Processor\` |
| `KaririCode\Logging\Sampler\` | `KaririCode\Logging\Core\Sampler\` |
| `KaririCode\Logging\Sink\` | `KaririCode\Logging\Core\Sink\` |

## From 1.x to 4.0

4.0 is a different package under the same name: an immutable entry
travels through processors, a sampler and handlers, and PSR-3 is the
only interface code needs. Nothing of the 1.x classes remains, and 4.0
no longer installs composer/composer, symfony/filesystem or
symfony/process, which 1.x required at run time.

### Code that only logs

Code that types against `Psr\Log\LoggerInterface` keeps working; build
the logger with 4.0 instead:

```php
// 1.x
$logger = (new LoggerFactory(...))->createLogger('app');

// 4.0
$logger = new ChannelLogger(
    channel: 'app',
    handlers: [new StreamHandler(sink: new StreamSink('/var/log/app.log'), formatter: new LineFormatter())],
);
```

### Class by class

| 1.x | 4.0 |
|---|---|
| `LoggerManager`, `LoggerRegistry`, `LoggerFactory`, `LoggerBuilder` | `ChannelLogger`, `Logger` (default channel plus `channel()`), `ChannelRegistry`, `LoggerFactory` with `ChannelConfig` |
| `LoggerConfiguration`, `Util\Config*`, `Util\ComposerScripts`, `config/logging.php` | `ConfiguratorBridge` reading the "logging" namespace; `LoggingConfigProvider` declares its defaults to kariricode/configurator |
| `LogRecord`, `LogLevel` | `ValueObject\LogEntry` (properties, no getters), `Enum\LogLevel` |
| `Handler\FileHandler`, `ConsoleHandler` | `StreamHandler` with `StreamSink` or `StdoutSink` |
| `Handler\RotatingFileHandler`, `Rotator\SizeBasedRotator` | `RotatingFileHandler` with `RotationPolicy` (one file per date; size rotation is left to logrotate) |
| `Handler\SyslogUdpHandler` | `StreamHandler` with `SocketSink(host: 'udp://collector', port: 514)` |
| `Handler\SlackHandler`, `Util\SlackClient`, `Util\CurlClient` | removed: a logger does not make HTTP calls; send alerts from a collector |
| `Handler\NullHandler`, `SilentLogger` | `NullHandler`, `Core\NullLogger` |
| `Formatter\JsonFormatter`, `LineFormatter`, `ElasticFormatter`, `ConsoleColorFormatter` | `JsonFormatter` (Elastic reads JSON Lines), `LineFormatter`, `LogfmtFormatter`; no colours, which are escape sequences in a file |
| `Processor\*Anonymizer*`, `Security\Anonymizer\*` | `SanitizationProcessor` (by key) and `#[SensitiveField]` (by property) |
| `Processor\EncryptionProcessor`, `Security\Encryptor` | removed: encrypt at rest on the storage or the collector |
| `Processor\IntrospectionProcessor`, `WebProcessor` | `ExceptionProcessor`, `HostProcessor`; request data through a processor of yours |
| `Processor\Metric\*`, `Metric\*` | `MemoryProcessor`, `TimestampProcessor`, `ObservabilityBridge` |
| `Decorator\AsyncLogger`, `Processor\AsyncLogProcessor`, `BulkProcessor` | `BufferedHandler` |
| `Decorator\ContextualLogger` | a processor that adds the context, or `LogEntry::withContext()` |
| `Resilience\CircuitBreaker`, `Fallback`, `Retry`, `RateLimiter` | `FallbackHandler`; samplers for volume |
| `Tracing\DistributedTracing`, `Util\ContextPropagator` | `TraceContext`, `TraceContextProcessor` |
| `Exception\*` (uncoded) | `LoggingException` and four coded exceptions (LOG 2900–2999) |

### Behaviour that changed

- An unknown level throws `InvalidLevelException`
  (`Psr\Log\InvalidArgumentException`); 1.x logged it.
- Handler failures no longer reach the caller; pass `onFailure` to see
  them.
- Line breaks and other control characters in messages and values are
  written as escapes.
