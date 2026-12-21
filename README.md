# KaririCode Logging

[![CI](https://github.com/KaririCode-PHP/logging/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/logging/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/logging)](https://packagist.org/packages/kariricode/logging)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Structured PSR-3 logging with channels, processors, sampling and redaction, in output that cannot forge records.

Structured logging behind PSR-3: each call becomes an immutable entry that goes
through processors (trace context, host, memory, redaction, exceptions), an
optional sampler and the handlers that want it, which format it as JSON, a line
for people or logfmt and write it to files, sockets or standard output. Logging
never fails the code that logs, and no field can forge a record.

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Channels](#channels)
- [Processors](#processors)
- [Handlers and sinks](#handlers-and-sinks)
- [Formatters](#formatters)
- [Sampling and configuration](#sampling-and-configuration)
- [Limits](#limits)
- [Architecture](#architecture)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Upgrading](#upgrading)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Features

- PSR-3 loggers per channel, a facade with named channels, a factory
  and a registry; `psr/log-implementation` 3.0.
- Processors: W3C trace context (with `traceparent` parsing), Unix
  milliseconds, host and process, memory, structured exceptions, and
  redaction of secrets and personal data by key name.
- Handlers: stream, daily rotating file with safe pruning, level band
  filter, buffer that writes the context of an error with it, fallback.
- Sinks: files and stream wrappers under a lock, TCP, UDP and Unix
  sockets, standard output or error; partial writes are completed.
- Formatters: JSON Lines, a human line, logfmt — every field escaped so
  a line break or a bidi control in a value cannot start a forged
  record (CWE-117).
- Samplers: per-level rates and an adaptive rate that follows volume;
  errors and exceptions are always kept.
- Bridges: channels from configuration (`ConfigProvider` of
  kariricode/contract), a contract `Core\Processor\Pipeline` over the
  context, handler metrics for an observability system.
- Coded exceptions (LOG 2900–2999); a failure callback for every entry
  a handler loses.

## Requirements

PHP 8.4 or later with ext-mbstring. Runtime dependencies: `psr/log`,
`kariricode/contract` (interfaces only) and `kariricode/exception`.

## Installation

```bash
composer require kariricode/logging
```

## Usage

```php
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Core\Processor\{ExceptionProcessor, SanitizationProcessor, TraceContextProcessor};
use KaririCode\Logging\Core\Sink\StdoutSink;

$logger = new ChannelLogger(
    channel: 'payments',
    handlers: [new StreamHandler(sink: new StdoutSink(), formatter: new JsonFormatter())],
    processors: [new TraceContextProcessor(), new SanitizationProcessor(), new ExceptionProcessor()],
    minimumLevel: LogLevel::Info,
);

$logger->info('Charged {amount}', ['amount' => '10.00', 'card_number' => '4111 1111 1111 1111']);
// {"timestamp":"2026-11-28T13:14:15.123+00:00","level":"info","level_code":6,"channel":"payments",
//  "message":"Charged {amount}","context":{"amount":"10.00","card_number":"***"},"trace_id":"…","span_id":"…"}
```

`$logger` is a `Psr\Log\LoggerInterface`: pass it to anything that logs
through PSR-3.

## Channels

| Type | Role |
|---|---|
| `ChannelLogger` | the PSR-3 logger of one channel: minimum level, processors, sampler, handlers, failure callback |
| `Logger` | a default channel plus `channel('audit')` from a registry; an unknown name returns the default |
| `ChannelRegistry` | loggers by name, with an optional default |
| `LoggerFactory` | builds a channel from its `ChannelConfig` on first use; a channel without one uses the "default" configuration under its own name |
| `NullLogger` | discards everything |

Channel names are 1 to 64 letters, digits, ".", "_" or "-", starting
with a letter or digit, so they cannot break the records they appear in.
Levels are the eight PSR-3 names in any case, `LogLevel` cases or
Stringable names; anything else throws `InvalidLevelException`, the
`Psr\Log\InvalidArgumentException` PSR-3 asks for. That is the only
exception a log call throws:

```php
// illustrative — $fileHandler and the $lost counter are your application's
$logger = new ChannelLogger(
    channel: 'app',
    handlers: [$fileHandler],
    onFailure: static function (DeliveryException $failure, ?LogEntry $entry): void {
        $lost->inc(); // [LOG_2940] Handler … did not write the entry.
    },
);
```

A processor that throws is skipped, a sampler that throws keeps the
entry, a handler that throws or does not write loses the entry for that
handler only — and each case reaches `onFailure`, if given.

### From kariricode/configurator

`LoggingConfigProvider` declares the `logging` namespace and its defaults; the
configurator layers files, environment overlays and overrides above them, and
`(new ConfiguratorBridge())->registry($config->get('logging'))` builds the
result. The configurator merges maps key by key and replaces lists whole, so:

- choosing another `default` keeps the `app` channel the defaults declare;
- a channel's `handlers` or `processors` list replaces the inherited list
  instead of adding to it;
- a channel map such as `['level' => 'warning']` changes that key and keeps
  the others.

An absent setting takes the provider default. A `null` default passes the
configurator schema (SPEC-CONFIGURATOR §4) and leaves the registry without a
default channel, so an unlisted name is refused (`LogCode::UnknownChannel`).
A wrong type is refused by the schema for `default` and `channels`, and by
the bridge inside a channel (`ConfigurationException`).

## Processors

| Processor | Adds or changes |
|---|---|
| `TraceContextProcessor` | `trace_id`, `span_id`, `parent_span_id` from a provider (`TraceContext::fromTraceparent()` reads a W3C header), or a generated trace |
| `TimestampProcessor` | `extra.timestamp_unix_ms`, from the entry's own time |
| `HostProcessor` | host name, process ID, PHP version, SAPI |
| `MemoryProcessor` | current and peak memory, in bytes or readable |
| `ExceptionProcessor` | the PSR-3 `exception` key as class, message, code, file, line, frames and causes |
| `SanitizationProcessor` | `***` in place of values whose key ends with a sensitive name: password, secret, token, api key, authorization, cookie, session id, private key, credentials, card number, CVV, SSN, CPF, CNPJ; plus your own |

A channel built from configuration always redacts: when its `processors` do
not name `sanitize`, a `SanitizationProcessor` runs last
([ADR-009](docs/adr/ADR-009-redaction-is-not-optional-in-configuration.md)).
A `ChannelLogger` built in code runs the processors it is given.

Objects in a context are written with their public properties, except those
with a sensitive name, which are written as `***`; mark the others that must
never be logged:

```php
final class Customer
{
    public function __construct(public string $name, #[SensitiveField] public string $taxId) {}
}
```

## Handlers and sinks

| Handler | Behaviour |
|---|---|
| `StreamHandler` | formats entries at or above its level and writes them to a sink |
| `RotatingFileHandler` | `<base>-<date>.log`, a new file per day (`RotationPolicy`), keeps `maxFiles` and deletes only files it wrote |
| `FilterHandler` | passes a band of levels |
| `BufferedHandler` | writes in batches, at once on an error (with the entries before it), on close and on destruction |
| `FallbackHandler` | a second destination when the first loses the entry |
| `NullHandler` | accepts and discards |

| Sink | Writes to |
|---|---|
| `StreamSink` | a file (directory created, exclusive lock while writing) or any writable stream wrapper |
| `SocketSink` | a collector over TCP, UDP or a Unix socket, reconnecting after a failure |
| `StdoutSink` | standard output, or standard error with `useStderr` |
| `NullSink` | nowhere |

Sinks complete partial writes and report failure with `false`, never an
exception, so a full disk or a dropped connection reaches `onFailure`
instead of the caller.

## Formatters

| Formatter | Output |
|---|---|
| `JsonFormatter` | one JSON object per line; invalid UTF-8 becomes U+FFFD, and a value JSON cannot encode becomes a marker instead of losing the entry |
| `LineFormatter` | `[time] channel.LEVEL: message {context} {extra} [trace:id]`; `interpolate` fills PSR-3 placeholders |
| `LogfmtFormatter` | `ts=… level=info channel=app msg="…" user.id=7`; a context key never replaces a record field |

Control characters, line and paragraph separators and bidi controls are
written as escapes in every format, so `"paid\n[2026-11-28] app.INFO:
refund"` stays inside one record.

## Sampling and configuration

`RateSampler(['debug' => 0.01, 'info' => 0.1])` keeps a share per level;
`AdaptiveSampler(targetPerSecond: 500)` lowers the share of routine
entries when a window exceeds the target. Both keep every error and
every entry with an exception.

Channels can come from configuration, the "logging" namespace that
`LoggingConfigProvider` declares to kariricode/configurator:

```php
// illustrative — RequestIdProcessor and $requestId are your application's
$registry = (new ConfiguratorBridge())
    ->withProcessor('request', static fn (): Processor => new RequestIdProcessor($requestId))
    ->registry([
        'default' => 'app',
        'channels' => [
            'app' => [
                'level' => 'info',
                'handlers' => [
                    ['type' => 'stderr', 'formatter' => 'json'],
                    ['type' => 'rotating', 'path' => '/var/log/app/app', 'max_files' => 14, 'level' => 'warning'],
                ],
                'processors' => ['trace', 'sanitize', 'request'],
            ],
        ],
    ]);
```

Handler types: stream, rotating, stdout, stderr, socket, null;
formatters: json, line, logfmt; processors by name — configuration never
names classes to instantiate.

### With kariricode/observability

The two packages meet through PSR-3, the W3C `traceparent` string and
callbacks, never through each other's classes (Specification §31):
kariricode/observability 6.0 gives the trace of the active span to
`TraceContextProcessor`, writes its own entries through this logger with
`logging.application_logger`, and reads the figures of `ObservabilityBridge` as
gauges.

```php
// illustrative — $tracer, $registry and $container come from kariricode/observability and your application
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\Processor\TraceContextProcessor;
use KaririCode\Logging\Integration\ObservabilityBridge;
use KaririCode\Logging\ValueObject\TraceContext;
use KaririCode\Observability\Integration\CurrentTraceparent;
use KaririCode\Observability\Integration\ObservableGauges;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use Psr\Log\LoggerInterface;

$traceparent = new CurrentTraceparent($tracer);
$metered = new ObservabilityBridge($fileHandler);
$logger = new ChannelLogger(
    channel: 'app',
    handlers: [$metered],
    processors: [new TraceContextProcessor(
        traceProvider: static fn (): ?TraceContext => ($header = $traceparent()) === null ? null : TraceContext::fromTraceparent($header),
        generateIfMissing: false,
    )],
);

$container->instance(LoggerInterface::class, $logger);
new ObservabilityServiceProvider(['logging' => ['application_logger' => true]])->register($container);

$metrics = new ObservableGauges($registry, [
    'log_entries_total' => static fn (): int => $metered->snapshot()->entriesTotal,
    'log_entries_failed' => static fn (): int => $metered->snapshot()->entriesFailed,
]);
```

With `generateIfMissing: false`, an entry written outside a span carries no
trace instead of an invented one.

## Limits

- Logging never fails the caller: a broken destination loses entries, not requests, and the loss reaches only the failure callback, if one is given ([ADR-002](docs/adr/ADR-002-logging-never-fails-the-caller.md)).
- A processor that throws is skipped, and a sampler that throws keeps the entry; neither is retried ([ADR-002](docs/adr/ADR-002-logging-never-fails-the-caller.md)).
- Redaction works by key name and by attribute: a secret under an unrelated name or inside a message is missed, and redaction by value pattern (card numbers, JWTs) is left to applications ([ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)).
- Rotation never deletes a file it did not write, so files left by another logger are not pruned ([ADR-005](docs/adr/ADR-005-records-that-cannot-be-forged.md)).

## Architecture

```
ChannelLogger::log(level, message, context)
  ├── LogEntry::now()                 immutable from here on
  ├── processors, in order            trace, host, redaction, exception…
  ├── sampler                         rate, adaptive, always
  └── each handler that wants it      → formatter → sink
        failures → onFailure(DeliveryException, entry)
```

ADRs in [docs/adr](docs/adr), the component specification in
[docs/spec/SPEC-001-logging.md](docs/spec/SPEC-001-logging.md).

## Errors

Every exception implements `LoggingException` and carries a `LogCode`;
messages start with `[LOG_<code>]`. Each named constructor states one rule
and sets typed data that a handler reads instead of the message —
`$channel`, `$key`, `$component`, `$type`, `$handler`, `$processor`,
`$sampler`; a message names the channel or the key that locates a fault,
never the rejected value (E-047; ADR-008).

| Class | Family | Codes |
|---|---|---|
| `InvalidLevelException` | Validation (`Psr\Log\InvalidArgumentException`) | 2901 unknown level, 2902 unknown severity, 2903 unsupported level type |
| `ConfigurationException` | Configuration | 2910 unknown channel, 2911 invalid channel name, 2912 duplicate channel, 2920 unknown handler type, 2921 unknown formatter, 2922 unknown processor, 2923 invalid definition, 2990 invalid setting |
| `InvalidTraceContextException` | Validation | 2930 invalid trace ID, 2931 invalid span ID |
| `DeliveryException` | Runtime, never thrown at the caller | 2940 entry not written, 2941 handler failed, 2942 processor failed, 2943 sampler failed |

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | LOG 2900–2999 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 50 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8.1 §32.3). The 3 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

## Upgrading

4.0 replaces the 1.x line: different classes, no runtime dependency on
composer/composer, no Slack, cURL or encryption code. See
[UPGRADE.md](UPGRADE.md).

## Development

The gates of KaririCode Specification 4.8.1 §29.1 run through
KaririCode Devkit (`composer check`, `composer security`): PHPStan level
max, Psalm level 1, PER-CS 3.0, the complexity budgets, three suites
(unit, integration with real files, sockets and processes, conformance)
and mutation testing; `composer perf-cachegrind` counts the instructions
of an entry through the channel of [Usage](#usage), where Valgrind is
installed (ADR-008). The measured results are in
[docs/quality/QD-V480-COMPLIANCE.md](docs/quality/QD-V480-COMPLIANCE.md);
[CONTRIBUTING.md](CONTRIBUTING.md) explains how to run them.

```bash
composer install     # the runtime dependencies, from composer.lock
kcode init           # KaririCode Devkit 1.9.0: the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer perf-cachegrind  # the instructions of an entry, where Valgrind is installed
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
```

## Documentation

- [SPEC-001: KaririCode\Logging 4.0](docs/spec/SPEC-001-logging.md)
- [Architecture decision records](docs/adr) (8)
- [QD-V480-COMPLIANCE: kariricode/logging](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/logging](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/logging 4.0.0](docs/quality/QD-V433-COMPLIANCE.md)
- [KaririCode\Logging — Documentation](docs/README.md)

## Security

No value can end a record or forge the next one in any format; secrets
are redacted by key name and by `#[SensitiveField]`; channel names are
validated; file rotation deletes only the files it wrote; failure
messages name classes, not the data that failed. See
[SECURITY.md](SECURITY.md) for the threat model.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/logging/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
