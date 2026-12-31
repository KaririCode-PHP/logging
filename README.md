# KaririCode Logging

[![CI](https://github.com/KaririCode-PHP/logging/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/logging/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/logging)](https://packagist.org/packages/kariricode/logging)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.12.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.12.0)

Structured PSR-3 logging with channels, processors, sampling and redaction, in output that cannot forge records.

Logs are read long after the call, by people and by collectors, and three things
spoil them: a value with a line break that looks like a second record, a password
nobody meant to write, and a full disk that turns into a failed request. This
library handles the three behind the PSR-3 interface that your code and your
dependencies already accept.

Use it to give an API one JSON record per event with its trace ID, to keep an
audit channel apart from the debug noise, to rotate the log files of a worker, or
to send records to a collector with a local file behind it. It needs no framework
and no running service: files and standard output are enough.

## Contents

- [Overview](#overview)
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

## Overview

A log call becomes an immutable entry. The entry goes through the processors of
its channel, which add or redact fields, then through a sampler, which may drop
routine entries, and then to every handler that wants its level. A handler formats
the entry and writes it to a sink. You build a channel in code, or describe it in
configuration, and pass it wherever a `Psr\Log\LoggerInterface` is expected.

| You want to | Use | See |
|---|---|---|
| give a collector one JSON record per event | the JSON formatter on standard output or a file | [Usage](#usage) |
| keep audit entries apart from application logs | one channel for each | [Channels](#channels) |
| find every record of one request | the trace context of its `traceparent` header | [Processors](#processors) |
| keep passwords and card numbers out of the logs | redaction by key name and by attribute | [Processors](#processors) |
| keep 14 days of files and delete the older ones | the rotating file handler | [Handlers and sinks](#handlers-and-sinks) |
| keep logging when the collector is down | a fallback handler: socket first, file second | [Handlers and sinks](#handlers-and-sinks) |
| log 1% of the debug entries and every error | a sampler | [Sampling and configuration](#sampling-and-configuration) |
| choose levels and destinations for each environment | channels from configuration | [Sampling and configuration](#sampling-and-configuration) |
| count the entries that were lost | the failure callback or the metered handler | [Channels](#channels) |

**Boundaries.** The library writes records; it does not store, search or alert on
them. The application decides what it logs, runs the collector and protects the
files. Spans and metrics belong to
[`kariricode/observability`](https://github.com/KaririCode-PHP/observability),
which can supply the trace of the current span; catching uncaught errors belongs to
[`kariricode/error-handling`](https://github.com/KaririCode-PHP/error-handling),
which reports them to any PSR-3 logger.

## Features

**Loggers**

- **PSR-3 channels.** Each channel has its own minimum level, processors, sampler
  and handlers. A facade writes to a default channel and gives the others by name;
  a registry holds channels you built, and a factory builds them on first use.
  A null logger discards everything. [Channels](#channels)
- **Failures.** A handler, processor or sampler that breaks never throws into the
  code that logs. A callback receives each failure with its entry, also for an entry
  that a buffer held and lost later. [Channels](#channels)

**What a record carries**

- **Trace.** The IDs of W3C Trace Context, from a `traceparent` header or a tracer.
  [Processors](#processors)
- **Environment.** Host, process, PHP version, memory and Unix milliseconds, each
  one optional. [Processors](#processors)
- **Exceptions.** Class, message, location, frames and causes as structured data.
  [Processors](#processors)
- **Redaction.** Secrets and personal data by key name, at any depth of nested arrays
  and objects, with your own names added; other properties of objects with an attribute.
  Always on for channels built from configuration, your choice for channels built in code.
  [Processors](#processors)

**Where it goes**

| Destination | What to know |
|---|---|
| File or PHP stream | creates the directory and locks the file while it writes, so several processes can share it |
| Rotating file | one file per day by default, or per period of your date format; deletes the oldest files named `<base>-<date>.log`, whoever wrote them |
| Standard output or error | for containers and process managers |
| Socket | TCP, UDP or Unix; connects again after a failure |

Around a destination you can put a band of levels, a buffer that writes in batches
and at once on an error, a fallback, or a meter. [Handlers and sinks](#handlers-and-sinks)

**How it is written**

- **Formats.** JSON Lines for collectors, logfmt for key-value tools and a line for
  people. Each one escapes control characters and bidi controls, so a value cannot
  start a forged record (CWE-117). [Formatters](#formatters)
- **Any value.** Dates, enums, exceptions, objects and cycles become plain data, with
  limits on depth, length and number of items. [Formatters](#formatters)

**Volume**

- **Sampling.** A fixed share for each level, or a share that adapts to a target per
  second. Both keep every error, and every entry with an exception at any level.
  [Sampling](#sampling-and-configuration)

**Integrations**, each optional

- **Configuration.** Channels from a plain array, or from
  `kariricode/configurator`, for which the package declares its namespace and defaults.
  [From kariricode/configurator](#from-kariricodeconfigurator)
- **Observability.** Entries written and lost, by level, with write times, for any
  metrics system; `kariricode/observability` reads them as gauges.
  [With kariricode/observability](#with-kariricodeobservability)
- **Processor pipeline.** A pipeline of `kariricode/processor-pipeline`, or any
  processor of `kariricode/contract`, cleans the context before it is written.
  [ADR-007](docs/adr/ADR-007-bridges-on-contracts.md)
- **Extension points.** Your own handler, sink, formatter, processor or sampler is a
  class that implements the interface of `src/Contract`.
  [SPEC-001](docs/spec/SPEC-001-logging.md)

## Requirements

PHP 8.4 or later with ext-mbstring. Runtime dependencies: `psr/log`,
`kariricode/contract` (interfaces only) and `kariricode/exception`.

## Installation

```bash
composer require kariricode/logging
```

## Usage

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Core\Processor\{ExceptionProcessor, SanitizationProcessor, TraceContextProcessor};
use KaririCode\Logging\Core\Sink\StreamSink;
use KaririCode\Logging\Enum\LogLevel;

$file = sys_get_temp_dir() . '/kariricode-logging-usage.log';

$logger = new ChannelLogger(
    channel: 'payments',
    handlers: [new StreamHandler(sink: new StreamSink($file, mode: 'w'), formatter: new JsonFormatter())],
    processors: [new TraceContextProcessor(), new SanitizationProcessor(), new ExceptionProcessor()],
    minimumLevel: LogLevel::Info,
);

$logger->debug('Not written: below the minimum level');
$logger->info('Charged {amount}', ['amount' => '10.00', 'card_number' => '4111 1111 1111 1111']);
$logger->close();

$record = json_decode((string) file_get_contents($file), associative: true);

assert($record['channel'] === 'payments');
assert($record['level'] === 'info');
assert($record['context'] === ['amount' => '10.00', 'card_number' => '***']);
```

The file holds one line, split here to fit the page:

```text
{"timestamp":"2026-11-28T13:14:15.123+00:00","level":"info","level_code":6,"channel":"payments",
 "message":"Charged {amount}","context":{"amount":"10.00","card_number":"***"},"trace_id":"…","span_id":"…"}
```

`$logger` is a `Psr\Log\LoggerInterface`: pass it to anything that logs
through PSR-3. In a container, write to standard output instead of a file with
`new StdoutSink()`.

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
handler only — and each case reaches `onFailure`, if given. An entry that
`BufferedHandler` could not write reaches it too, one call for each entry,
when a full buffer, an error, `close()` or the destructor writes the batch.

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
the bridge inside a channel (`ConfigurationException`). A `level` that is not a
PSR-3 name, of a channel or of a handler, throws `InvalidLevelException`: no
default takes its place.

## Processors

| Processor | Adds or changes |
|---|---|
| `TraceContextProcessor` | `trace_id`, `span_id`, `parent_span_id` from a provider (`TraceContext::fromTraceparent()` reads a W3C header); without one, a new trace for each entry, unless `generateIfMissing` is off |
| `TimestampProcessor` | `extra.timestamp_unix_ms`, from the entry's own time |
| `HostProcessor` | host name, process ID, PHP version, SAPI |
| `MemoryProcessor` | current and peak memory, in bytes or readable |
| `ExceptionProcessor` | the PSR-3 `exception` key as class, message, code, file, line, frames and causes |
| `SanitizationProcessor` | `***` in place of values whose key ends with a sensitive name: password, secret, token, api key, authorization, cookie, session id, private key, credentials, card number, CVV, SSN, CPF, CNPJ; plus your own |

A channel built from configuration always redacts: when its `processors` do
not name `sanitize`, a `SanitizationProcessor` runs last
([ADR-009](docs/adr/ADR-009-redaction-is-not-optional-in-configuration.md)).
A `ChannelLogger` built in code runs the processors it is given.

Objects in a context are written with their public properties. A property with a
sensitive name is written as `***`, and so is such a key in an array that the object
holds, at any depth. The names you add to `SanitizationProcessor` apply there too: an
object that holds one reaches the handlers as an array of its redacted public data.
The processor reads 10,000 items of the context, and as many of the extra fields;
nested values after them reach the handlers as `***`, and a longer array is cut, as is
a longer object when you gave the processor names. An array that holds itself through a
PHP reference is written once, then as `[circular array]`.
Mark every other property that must never be logged:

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
| `RotatingFileHandler` | `<base>-<date>.log`, a new file per day (`RotationPolicy`), keeps `maxFiles` of them and deletes the oldest files of that name pattern, so use a directory or a base name of its own |
| `FilterHandler` | passes a band of levels |
| `BufferedHandler` | writes in batches of `bufferSize` entries, or fewer once they take about 8 MB, at once on an error (with the entries before it), on close and on destruction; each record says what was true in the log call |
| `FallbackHandler` | a second destination when the first loses the entry |
| `NullHandler` | accepts and discards |

| Sink | Writes to |
|---|---|
| `StreamSink` | a file (directory created, exclusive lock while writing) or any writable stream wrapper |
| `SocketSink` | a collector over TCP, UDP or a Unix socket, connecting again on the next write after a failure; it waits up to `timeout` (5 seconds by default) to connect |
| `StdoutSink` | standard output, or standard error with `useStderr` |
| `NullSink` | nowhere |

Sinks complete partial writes and report failure with `false`, never an
exception, so a full disk or a dropped connection reaches `onFailure`
instead of the caller.

## Formatters

| Formatter | Output |
|---|---|
| `JsonFormatter` | one JSON object per line; invalid UTF-8 becomes U+FFFD, and a value JSON cannot encode becomes a marker instead of losing the entry |
| `LineFormatter` | `[time] channel.LEVEL: message {context} {extra} [trace:id]`; `interpolate` fills PSR-3 placeholders: the first 100 that have a value, with up to 10,000 characters of each |
| `LogfmtFormatter` | `ts=… level=info channel=app msg="…" user.id=7`; a context key never replaces a record field or another key |

`ContextNormalizer` prepares the values for all three: dates as RFC 3339, enums by
value or name, objects by their public properties, cycles by name. It cuts nesting
at `maxDepth`, strings at `maxStringLength`, and the context and the extra fields
at 10,000 items each, counting every level and the frames of exceptions. The value
under `exception` has 10,000 of its own where the others leave too few, so the body
of a request beside it, however long, does not hide what failed.

Control characters, line and paragraph separators and bidi controls are
written as escapes in every format, so `"paid\n[2026-11-28] app.INFO:
refund"` stays inside one record.

## Sampling and configuration

`RateSampler(['debug' => 0.01, 'info' => 0.1])` keeps a share per level;
`AdaptiveSampler(targetPerSecond: 500)` lowers the share of routine
entries when a window exceeds the target. Both keep every error, and
every entry with an exception under `exception`, whether or not
`ExceptionProcessor` ran before them.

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
names classes to instantiate. A sampler, a buffer, a level band and a
fallback are not settings: build those channels in code, or give
`LoggerFactory` a `ChannelConfig`.

### With kariricode/observability

The two packages meet through PSR-3, the W3C `traceparent` string and
callbacks, never through each other's classes (Specification §31):
kariricode/observability 7.1 or later gives the trace of the active span to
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
- A processor that throws is skipped, and a sampler that throws keeps the entry; neither is retried. When the processor that fails is a redaction of your own, the entry is written without it, so catch its failures inside it ([ADR-002](docs/adr/ADR-002-logging-never-fails-the-caller.md)).
- A channel built in code redacts only when you give it a `SanitizationProcessor`; one built from configuration always does ([ADR-009](docs/adr/ADR-009-redaction-is-not-optional-in-configuration.md)).
- Redaction works by key name and by attribute: a secret under an unrelated name or inside a message is missed, and redaction by value pattern (card numbers, JWTs) is left to applications ([ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)).
- Rotation knows its files by name, `<base>-<date>.log` in its own date format. It deletes no file with another name, but it cannot tell who wrote a file of that name: those of another program are counted and deleted like its own. Give each rotating handler a directory or a base name that nothing else uses ([ADR-010](docs/adr/ADR-010-rotation-knows-its-files-by-name.md)). It follows the date, never the size of the file.
- An unbuffered write happens in the log call, and a buffer writes its whole batch in one call: the log call that fills it or that brings an error, `close()`, or its destructor. A collector that does not answer can hold that call for up to the `timeout` of `SocketSink` for each record: with the defaults, a batch of 50 can wait 50 times 5 seconds. A write that succeeds does not prove that the record arrived: over UDP nothing tells, and over TCP the first record after the collector closed the connection is lost without a report. Over UDP, a record of more than 65,507 bytes is not sent, and `onFailure` gets it. A client can make one that long with the body of its request, so use TCP or a Unix socket for what clients send.
- `BufferedHandler` holds entries in memory: a process that is killed, or that runs out of memory, loses them without a report. Each one is a copy of the data of the log call, up to 32 levels and 10,000 items of the context, or nine levels where there are more items, and as many of the extra fields. The buffer writes once its entries take about 8 MB, also when it is not full. What you change in your objects and arrays before the write is not written; a handler of yours that keeps entries by itself has to copy them ([ADR-011](docs/adr/ADR-011-a-buffer-holds-data-not-objects.md)). An exception is not copied: a message that its class changes before the write is written as changed, and the arrays and objects that it holds do not count towards the 8 MB. Inside a wrapping handler of your own, a batch that fails in a log call reaches the failure callback once, with the entry that caused the write, and one that fails in `close()` or the destructor does not reach it.
- A `BufferedHandler` belongs around a `FallbackHandler`, not inside it: the entries that a buffer inside held and lost reach the failure callback, not the fallback.
- Samplers count and choose within one process: with ten workers, `AdaptiveSampler` allows ten times its target.
- There is no HTTP, chat, database or syslog-format destination: a collector does that work, or a `Handler` of yours.

## Architecture

```text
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

This revision declares KaririCode Specification 4.12.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4120-COMPLIANCE](docs/quality/QD-V4120-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.12.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | LOG 2900–2999 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 52 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.12.0 §32.3). The 12 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

5.3.0 makes five exceptions. The first three are for security, and the others correct wrong results:

- The context of an entry, and its extra fields, are each written up to 10,000 items, counting every level and the frames of exceptions. A formatter then writes `[max items reached]`, and `SanitizationProcessor` puts `***` in place of the nested values after them. 5.2.0 wrote them all. The limit is fixed: log the part that you need, or several entries ([ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)).
- A value under a sensitive name is written as `***` also in an array that an object of the context holds, at every level. 5.2.0 wrote the value. If that hides something harmless, such as a `page_token`, log it under another name ([ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)).
- The names that you give to `SanitizationProcessor` apply inside objects too. When you give any, an object that holds a sensitive name, or that refers back to itself, reaches the next processors and the handlers as an array of its public data, with its class under `__class`. In 5.2.0 it stayed an object. If a processor of yours needs the object, run it before; a handler of yours has to take the array as well ([ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)).
- `LogfmtFormatter` keeps every value when two keys become the same, such as `user id` and `user_id`: it writes the later one as `context.user_id`. In 5.2.0 the later one replaced the earlier one. Give each value a key of its own if a collector counts on the last one ([ADR-005](docs/adr/ADR-005-records-that-cannot-be-forged.md)).
- `onFailure` is called for each entry that a `BufferedHandler` held and could not write, also when `close()` writes the batch. 5.2.0 called it once for a batch, or not at all. If your callback sends a message, let it collect the calls and send one ([ADR-002](docs/adr/ADR-002-logging-never-fails-the-caller.md)).

They did not wait for 6.0, because until then one log entry could take the memory of a process, a secret inside an object could be written, and values and entries could be lost without a report.

5.4.0 makes three more for security, and the first also corrects a wrong result:

- Behind a `BufferedHandler`, data takes the place of the objects of an entry: their text, cut at 10,000 characters where it is too long for the copy, or an array of their redacted public properties with the class under `__class`; a resource becomes a text such as `resource(stream)`. Exceptions, enums and dates stay what they are. A handler of yours gets this data, with at most 10,000 items of the context and as many of the extra fields, and so does your `onFailure` callback for an entry that the buffer held and lost. In 5.3.0 both got the objects, with all that the application had changed in them since the log call and no redaction had seen. If one of them needs something else of an object, let a processor put that into the context. A callback has to take the array as well: what it throws is ignored, so a method call on the array would hide the loss ([ADR-011](docs/adr/ADR-011-a-buffer-holds-data-not-objects.md)).
- `SanitizationProcessor` passes on the first 10,003 items of an array that has more, the context included, and the exception wherever it stands. When you give it names, an object with more than 10,000 fields goes on as an array of as many at most, with its class under `__class`. `ExceptionProcessor` keeps as many fields of the context. In 5.3.0 a handler of yours got all of them. A record has 10,000 items, so it stays the same, except that a placeholder of `interpolate` is not filled from a later field of the context. When the context itself is what a client sent, later processors, samplers and handlers do not get the fields after the first 10,003. Put your own fields first, and log the body after them under a key of its own: `['id' => $id, 'body' => $body]`. Of what follows 10,000 items, the record has only the exception. If your handler needs a longer list, let a processor that runs before these put the part that it needs into the context ([ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)).
- `LogEntry::interpolatedMessage()`, and with it `interpolate` of `LineFormatter`, fills the first 100 placeholders that have a value, and cuts each value at 10,000 characters. A placeholder with a brace in its name is not filled. In 5.3.0 it filled all of them with the whole values. If you need more of a text, take it from the context of the record, where `maxStringLength` of `ContextNormalizer` sets the length ([ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)).

They did not wait for 6.0, because until then a secret could be written after the redaction had run, and one request could end the process that logged it.

## Upgrading

5.0 moves the classes of 4.x to other namespaces and keeps their names.
4.0 replaces the 1.x line: different classes, no runtime dependency on
composer/composer, no Slack, cURL or encryption code. See
[UPGRADE.md](UPGRADE.md).

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), with
the configs committed at the root. Install once the release that
[ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then run:

```bash
composer install     # the runtime dependencies, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed suite
composer perf-cachegrind  # the instructions of one log call, where Valgrind is installed (ADR-008)
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
```

[CONTRIBUTING.md](CONTRIBUTING.md) says what each gate must report.

## Documentation

- [SPEC-001: KaririCode\Logging 5.x](docs/spec/SPEC-001-logging.md)
- [Architecture decision records](docs/adr) (11)
- [QD-V4120-COMPLIANCE: kariricode/logging 5.4.0](docs/quality/QD-V4120-COMPLIANCE.md)
- [QD-V4110-COMPLIANCE: kariricode/logging 5.3.0](docs/quality/QD-V4110-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/logging](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/logging](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/logging 4.0.0](docs/quality/QD-V433-COMPLIANCE.md)
- [KaririCode\Logging — Documentation](docs/README.md)

## Security

No value can end a record or forge the next one in any format; secrets
are redacted by key name and by `#[SensitiveField]`; channel names are
validated; file rotation deletes only files named like its own; failure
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
