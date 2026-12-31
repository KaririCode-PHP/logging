# SPEC-001: KaririCode\Logging 5.x

- **Version:** 5.4.0
- **Standards:** KaririCode Specification 4.12.0; ARFA 1.3 level 1 (Core); OWASP ASVS 5.0 level 2; PSR-3
- **Error code block:** LOG 2900–2999 (ADR-004)

## 1. Purpose

Structured logging behind PSR-3: each call becomes an immutable entry
that processors enrich or redact, a sampler admits and handlers format
and write, without ever failing the code that logs and without letting
any value forge a record.

## 2. Architecture

```
src/
├── Attribute/     SensitiveField
├── Contract/      7 interfaces: Formatter, Handler, Processor, Sampler, Sink, ChannelRegistry, LoggerFactory
├── Core/          ChannelLogger, Logger, ChannelRegistry, LoggerFactory, NullLogger
│   ├── Formatter/ JsonFormatter, LineFormatter, LogfmtFormatter, ContextNormalizer; ContextReader, Escaper and StackFrame (internal)
│   ├── Handler/   StreamHandler, RotatingFileHandler, FilterHandler, BufferedHandler, FallbackHandler, NullHandler; DeferredHandler, Delivery, EntryCopier and EntrySize (internal)
│   ├── Processor/ TraceContext, Timestamp, Host, Memory, Exception, Sanitization
│   ├── Redaction/ SensitiveNames, ContextRedactor and ContextStart (internal)
│   ├── Sampler/   AlwaysSampler, RateSampler, AdaptiveSampler; AlwaysKept (internal)
│   └── Sink/      StreamSink, SocketSink, StdoutSink, NullSink; StreamWriter (internal)
├── Enum/          LogLevel (pure)
├── Exception/     LogCode, the marker LoggingException and four final exceptions
├── Integration/   ConfiguratorBridge, LoggingConfigProvider, ObservabilityBridge, ProcessorPipelineBridge
└── ValueObject/   LogEntry, TraceContext, ChannelConfig, RotationPolicy, HandlerMetrics
```

## 3. Contracts

| Contract | Method | Implementations |
|---|---|---|
| Contract\Handler | `handle(LogEntry): bool`, `isHandling(LogEntry): bool`, `close()` | the six handlers, ObservabilityBridge |
| Contract\Formatter | `format(LogEntry): string`, `formatBatch(list<LogEntry>): string` | Json, Line, Logfmt |
| Contract\Processor | `process(LogEntry): LogEntry` | the six processors, ProcessorPipelineBridge |
| Contract\Sampler | `shouldSample(LogEntry): bool` | Always, Rate, Adaptive |
| Contract\Sink | `write(string): bool`, `flush()`, `close()` | Stream, Socket, Stdout, Null |
| Contract\ChannelRegistry | `register()`, `get()`, `has()`, `channels()` | ChannelRegistry |
| Contract\LoggerFactory | `create(string): LoggerInterface` | LoggerFactory |

## 4. The Log Call

`ChannelLogger::log($level, $message, $context)`:

1. The level is a PSR-3 name in any case, a `LogLevel` case or a
   Stringable name; anything else throws `InvalidLevelException` (2901,
   2903). An entry below `minimumLevel` is dropped.
2. `LogEntry::now()` builds the entry: level, message (placeholders
   kept), channel, the time in UTC, the context as given.
3. The processors run in order; one that throws is skipped (2942).
4. The sampler decides; one that throws keeps the entry (2943).
5. Each handler whose `isHandling()` accepts the entry gets it; a
   `false` result (2940) or an exception (2941) loses it for that handler.
6. Failures in steps 3–5 and in `close()` reach `onFailure`, if given,
   as `DeliveryException` with the entry; nothing reaches the caller. An
   entry that `BufferedHandler` held is reported when the write fails, by
   a later call, `close()` or the destructor.

## 5. Values

- `LogEntry`: final readonly; `withContext()`/`withExtra()` merge (new
  keys win), `withReplacedContext()`/`withReplacedExtra()` replace,
  `withTrace()` sets the trace; `interpolatedMessage()` fills `{key}`
  placeholders with context values cast to string (strings, numbers,
  booleans, null, Stringable), the first 100 that have a value, and cuts
  each value at 10,000 characters; an object gives its text at most once
  for each name.
- `TraceContext`: W3C IDs (32 and 16 lowercase hex digits, not all
  zero), validated (2930, 2931); `generate()`; `fromTraceparent()` returns
  a child span of the header's span, or null for an unusable header
  (version ff, version 00 with more fields, zero IDs, malformed).
- `RotationPolicy`: `maxFiles` ≥ 0 (0 keeps all), a `dateFormat` that
  writes `[0-9A-Za-z._-]` and parses back, a time zone, an optional clock.
- `ChannelConfig`, `HandlerMetrics`: plain values.

## 6. Output

| Formatter | Record |
|---|---|
| JsonFormatter | `{"timestamp","level","level_code","channel","message","context"?,"trace_id"?,"span_id"?,"parent_span_id"?,"extra"?}` and "\n"; invalid UTF-8 → U+FFFD; an encoding failure replaces context and extra with `{"__encoding_error": …}` |
| LineFormatter | `[Y-m-d\TH:i:s.vP] channel.LEVEL: message {context} {extra} [trace:id]` and "\n" |
| LogfmtFormatter | `ts=… level=… channel=… msg=… trace_id=… span_id=…`, then context and extra as dotted keys; a map under a key longer than 1,000 bytes becomes JSON; colliding keys become `context.<key>`/`extra.<key>`, then `context.<key>.2` |

Every text field passes `Escaper` (ADR-005). `ContextNormalizer` turns
values into JSON-safe data: exceptions (class, message, code,
file:line, frames, previous), dates (RFC 3339 with milliseconds), enums,
Stringable objects, other objects by public properties with
`#[SensitiveField]` replaced, cycles named, strings cut at
`maxStringLength`, nesting cut at `maxDepth`, array elements, properties,
frames and causes cut at 10,000 for one value, INF and NaN as strings. The
value under `exception` has 10,000 of its own where the others leave too
few. The first item over the limit reads `[max items reached]`; where that
is the exception, the field after it does.
Inside an object it writes `***` for every property and array key with a
sensitive name. An array with a class under `__class` stands for an object
that a processor or a buffer read, and is written like it: the class is no
item and has no level. `SanitizationProcessor` redacts the arrays of context and
extra and, when it was given additional names, the objects in them: one
that holds a sensitive name is replaced by its redacted public data. It
reads 10,000 items of each and replaces later nested values with its
marker; an array, or an object that it reads, is cut after 10,003 items; the
value under `exception` always goes on, with items of its own as above; an
array found below itself through a reference is named.

## 7. Handlers and Sinks

| Type | Behaviour |
|---|---|
| StreamHandler | formats entries at or above its level and writes them to its sink |
| RotatingFileHandler | `<base>-<date>.log`; on a new date closes the old file and deletes the oldest files of that name pattern beyond `maxFiles`, counting the current one (ADR-010) |
| FilterHandler | a band `[minimumLevel, maximumLevel]`; an empty band is rejected (2990) |
| BufferedHandler | flushes at `bufferSize`, once its entries take about 8 MB, on an entry at `flushLevel` or above, on `close()` and on destruction; `flush()` writes all and reports loss; each entry it could not write reaches `onFailure`; the target gets the data of the log call: values for PHP references, text or redacted public properties for objects, exceptions, enums and dates as they are (ADR-011) |
| FallbackHandler | the fallback writes what the primary does not want, does not write or throws on; not what a `BufferedHandler` as primary loses later |
| StreamSink | lazy open, directory creation for plain paths, exclusive lock per write, writing modes a, w, c, x (with b) |
| SocketSink | lazy connect with timeout, optional persistence, reconnect after a failed write |
| StdoutSink | `php://stdout` or `php://stderr`, opened lazily |

Sinks complete partial writes (`StreamWriter`) and return false on
failure. After a record written in part, `StreamSink` starts the next one
with a line break.

## 8. Error Model

| Code | Class | Family | Meaning |
|---|---|---|---|
| 2901 | InvalidLevelException | Validation (Psr\Log\InvalidArgumentException) | unknown level name |
| 2902 | InvalidLevelException | Validation | RFC 5424 severity outside 0–7 |
| 2903 | InvalidLevelException | Validation | level of an unsupported type |
| 2910 | ConfigurationException | Configuration | channel not registered and no default |
| 2911 | ConfigurationException | Configuration | invalid channel name |
| 2912 | ConfigurationException | Configuration | channel configured twice |
| 2920 | ConfigurationException | Configuration | unknown handler type |
| 2921 | ConfigurationException | Configuration | unknown formatter |
| 2922 | ConfigurationException | Configuration | unknown processor |
| 2923 | ConfigurationException | Configuration | malformed definition |
| 2930 | InvalidTraceContextException | Validation | invalid trace ID |
| 2931 | InvalidTraceContextException | Validation | invalid span or parent span ID |
| 2940 | DeliveryException | Runtime | a handler did not write the entry |
| 2941 | DeliveryException | Runtime | a handler threw |
| 2942 | DeliveryException | Runtime | a processor threw |
| 2943 | DeliveryException | Runtime | a sampler threw |
| 2990 | ConfigurationException | Configuration | setting out of range |

`DeliveryException` is never thrown at the caller (ADR-002).

Each named constructor states one rule (ADR-008): 2923 has
`channelsNotAMap()`, `defaultNotAChannel()`, `processorNotNamed()`,
`processorFactoryInvalid()`, `definitionNotAMap()`, `settingNotAList()`,
`settingNotAString()` and `settingNotAnInteger()`; 2990 has one per
setting (`bufferSizeBelowOne()`, `streamModeInvalid()`,
`sampleRateOutOfRange()`…), with the class in `$component`; 2911, 2920,
2921, 2922, 2901 and 2902 no longer repeat the rejected name or number
(E-047). The constructors of 5.0 that took a text or repeated a rejected
value are deprecated until 6.0.0.

## 9. Sampling and Configuration

- RateSampler: a rate per PSR-3 level name and a default, each 0.0–1.0;
  random draws from an injectable `Random\Randomizer`.
- AdaptiveSampler: at the end of each window, rate = 1 when the window's
  entries per second are within the target, else max(minimumRate,
  target / observed); within a window, the first of every round(1/rate)
  routine entries is kept.
- Both keep every error (Error and above) and every entry with an
  exception under `exception`: a Throwable, or the structure that
  `ExceptionProcessor` puts in its place.
- ConfiguratorBridge: `registry(['default' => …, 'channels' => [name =>
  ['level', 'handlers' => [['type', 'path', 'formatter', 'level',
  'max_files', 'host', 'port']], 'processors' => [names]]]])`. A `level`
  that is not a PSR-3 name is refused (2901).

## 10. ARFA 1.3 and Specification 4.12.0

| Rule | How |
|---|---|
| P1 immutable state | entries, trace contexts, configs, policies and metrics are final readonly |
| P2 composition | processors, samplers, handlers and sinks compose; bridges wrap contracts |
| P4 protocol independence | formatters return text and sinks carry it; no type of `src/` depends on HTTP or a framework |
| P5 continuous observability | structured entries, trace context, failure callback and ObservabilityBridge |
| Specification §8.4 coded failures | LogCode and exception families |
| E-003 pure enums | LogLevel is pure; LogCode is backed because `getCode()` reads it |
| §13, §17, §29, §30, §32 | checked by the conformance suite and the gates (ADR-003) |

## 11. File Inventory

| Directory | Files |
|---|---|
| src/Attribute | 1 |
| src/Contract | 7 |
| src/Core | 5 |
| src/Enum | 1 |
| src/Exception | 6 |
| src/Core/Formatter | 7 |
| src/Core/Handler | 10 |
| src/Core/Redaction | 3 |
| src/Integration | 4 |
| src/Core/Processor | 6 |
| src/Core/Sampler | 4 |
| src/Core/Sink | 5 |
| src/ValueObject | 5 |
| tests/Unit | 37, of which 9 are doubles |
| tests/Integration | 4 |
| tests/Conformance | 6 |
