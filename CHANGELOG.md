# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [5.4.0] — 2026-12-31

### Security

- `BufferedHandler` holds the data of the log call, not the objects and PHP references
  of the application (#21, [ADR-011](docs/adr/ADR-011-a-buffer-holds-data-not-objects.md)).
  Before, a sensitive field that the application added between the call and the write
  could be written in clear (CWE-532): in an array behind a PHP reference, under any
  name; inside an object, under a name that is not built in, such as those that you add
  to `SanitizationProcessor`. A value changed in between could be written as changed.
  Update if your application uses a buffer.
- A log call copies the first 10,003 items of an array or object at most, however large the
  body is that a client sent (CWE-770, [ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)).
  Before, `SanitizationProcessor` copied the longer arrays, a formatter made an object of
  reflection for each field of what `json_decode()` returns, and `ExceptionProcessor` and
  `interpolate` made a copy of every field of the context. A body of 1.1 MB could end a
  process that has 128 MB. Update if your application logs what clients send.
- `LogEntry::interpolatedMessage()`, and with it `interpolate` of `LineFormatter`, fills the
  first 100 placeholders that have a value, with up to 10,000 characters of each (CWE-770,
  [ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)). Before, it filled all of
  them with the whole values. Where a message held text of a client, a body of 32 KB could
  end a process that has 128 MB. Update if your application fills the placeholders of such
  messages.
- What failed is in the log, however long the body beside it is that a client sent (CWE-223,
  [ADR-006](docs/adr/ADR-006-redaction-by-key-and-by-attribute.md)). The value under
  `exception` has 10,000 items of its own where the others leave too few, in the redaction and
  in the record. In 5.3.0, a body of 10,000 items before it took its place: the record did not
  say what failed, and with `ExceptionProcessor` before `SanitizationProcessor` a sampler
  dropped the entry like a routine one. Update if your application logs exceptions after the
  body of a request. What else follows a long body is still left out, so put it before:
  SECURITY.md, under *Hardening checklist*, has the order.

### Fixed

- A formatter writes the class of an object that `SanitizationProcessor` replaced by its
  data also at the last level of `maxDepth`, and no longer counts it as an item. Before, it
  wrote `[max depth reached]` in place of the class.
- `LogEntry::interpolatedMessage()` fills a placeholder with `NAN` without the warning that
  PHP 8.5 gives for the cast. Before, an application whose error handler turns warnings into
  exceptions lost the entry in a `LineFormatter` with `interpolate`.

### Changed

- A handler of yours behind a `BufferedHandler` gets an array of public data, with the
  class under `__class`, or a text in place of each object and resource, and at most
  10,000 items of the context and of the extra fields. `onFailure` gets the same data for
  an entry that the buffer held and lost. Exceptions, enums and dates stay what they are.
  The README names it under *Compatibility*.
- `BufferedHandler` also writes once its entries take about 8 MB together. Each one takes
  memory of its own now, so fifty large ones could end the process and be lost (CWE-770).
  A long text that an object gives counts as items of the context too, one for each 800
  bytes, so such texts take 8 MB at most. Where they do not fit, they are cut at 10,000
  characters, as a formatter does by default.
- `SanitizationProcessor` passes on the first 10,003 items of a longer array, the context
  included, and an object with more than 10,000 fields as an array of as many at most when
  you give it names. `ExceptionProcessor` keeps as many fields of the context, and both keep
  the exception. A record has 10,000 items, so it stays the same, except that a placeholder
  of `interpolate` is not filled from a later field of the context. A handler of yours got
  all of them. The README names it under *Compatibility*, and says what to do when the
  context itself is what a client sent.
- `Escaper` no longer copies a text to check its UTF-8. `JsonFormatter` and `LineFormatter`
  take less memory while they write a long record, about a third less for plain text in the
  context, and a log call through the channel of the README runs 15% fewer instructions than in
  5.3.0, or 18% fewer with the JIT.
- An entry that a buffer would hold, with an object that cannot be read, is reported to
  `onFailure` in the log call, with the cause, instead of when the buffer writes. One that
  makes the buffer write is reported as not written, without the cause, as in 5.3.0.
- The package declares KaririCode Specification 4.12.0 (`extra.kariricode.spec`), and its
  quality record is [QD-V4120-COMPLIANCE](docs/quality/QD-V4120-COMPLIANCE.md).

### Documentation

- The README, under *Compatibility*, ADR-002, ADR-005 and ADR-006 name what 5.3.0 leaves
  out, hides or reports in another way than 5.2.0 as exceptions to the compatibility
  promise: contexts of more than 10,000 items, sensitive names inside objects, keys that
  become the same in logfmt, and the entries that a buffer loses.
- The README says that a collector that does not answer can hold a batch for the `timeout`
  of `SocketSink` once per record, and that a handler of yours around a buffer hides the
  losses of `close()` and of the destructor.
- SPEC-001 calls ARFA level 1 by its name in the standard, Core, names the contracts by
  their namespace, says how the package meets principle P4, and counts the test files as
  they are.
- The docblocks, SPEC-001, ADR-001 and ADR-007 give the principles of ARFA 1.3 their own
  numbers: P1 for immutable state and P2 for composition, instead of P2 and P3. Coded
  failures are a rule of the Specification (§8.4), not principle P5.
- SECURITY.md says why each runtime dependency is needed, that both locks are committed,
  that the release has the SBOM and that each release is a signed tag.

## [5.3.0] — 2026-12-28

### Security

- A log call never changes the variables of the caller. Before, `SanitizationProcessor`,
  which every channel built from configuration runs, wrote `***` through PHP references
  in the context, such as those that `foreach ($user as &$field)` leaves in an array.
- One context, and the extra fields of one entry, are read and written up to 10,000
  items, counting every level and the frames and causes of exceptions. A formatter marks
  a cut with `[max items reached]`; `SanitizationProcessor` replaces nested values past
  it with its marker, unread. Before, only the depth was limited, and the entry of a
  large graph could take all memory (CWE-770).
- `SanitizationProcessor` names an array that holds itself through a PHP reference
  `[circular array]`. Before, such an array was written again on each path.
- `LogfmtFormatter` bounds the size of one entry (CWE-770): it writes a map under a key
  longer than 1,000 bytes as JSON.
- Redaction by key name now reaches every key inside an object of the context,
  arrays included, at any depth (CWE-532). Update if your application logs objects.
- The names you add to `SanitizationProcessor` also apply inside objects. An object
  that holds one, or that refers back to itself, reaches the handlers as an array of
  its redacted public data; before, it was still the object.

### Fixed

- `onFailure` receives a `DeliveryException` for every entry that `BufferedHandler`
  held and could not write, also when `close()` or the destructor writes the batch.
  Before, a failed batch was reported once, or not at all.
- `ObservabilityBridge` around a `BufferedHandler` counts each entry that the buffer
  lost later as failed. Before, a failed batch counted as one.
- `LogfmtFormatter` keeps every value when two keys become the same (`user id` and
  `user_id`): the later one is written as `context.<key>`, then `context.<key>.2`.
  Before, it replaced the earlier one.
- `StreamSink` starts a new line after a record that a full disk cut. Before, the next
  record continued the broken line and could not be read.
- `RateSampler` and `AdaptiveSampler` keep every entry with an exception, also when
  `ExceptionProcessor` runs in the channel.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  An application that also uses `kariricode/configurator` or `kariricode/observability` needs 7.1 or
  later of it: both accept Exception 3 from that version on.
- Redaction compares a field name with fewer endings, so an entry costs less to write
  than in 5.2.0. The names it matches are the same.
- `RotatingFileHandler` is documented as it works: it deletes old files by their name,
  whoever wrote them. Give it a directory or a base name of its own
  ([ADR-010](docs/adr/ADR-010-rotation-knows-its-files-by-name.md)).
- The tests of the security paths form the `fail-closed` group; `composer security` runs it.
- Adopt signed KaririCode DevKit 1.15.0 and its first-party cognitive complexity rule
  (Specification 4.10.1, §13, E-099), replacing the abandoned dependency without
  changing the remaining locked tools or existing quality thresholds. The
  instruction baseline was measured again on PHP 8.4.28.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).

## [5.2.0] — 2026-12-22

### Security

- `ConfiguratorBridge` redacts secrets on every channel ([ADR-009](docs/adr/ADR-009-redaction-is-not-optional-in-configuration.md)).
  Before, a channel whose configuration did not name `sanitize`, the default
  channel of `LoggingConfigProvider` included, wrote passwords, tokens and
  `Authorization` headers in clear (CWE-532; Specification §23.7). A
  `SanitizationProcessor` now runs last unless the processors already have one.
  A field with a sensitive name that a log reader depended on now reads `***`;
  a channel that must write raw values is built with `ChannelLogger`.
- `ContextNormalizer` writes `***` for a public property with a sensitive name
  (`password`, `apiKey`), as it already did for one marked `#[SensitiveField]`.
  Before, an object in the context, such as a connection configuration, showed it.

## [5.1.1] — 2026-12-21

### Added

- Tests through the real entry, kariricode/configurator → `LoggingConfigProvider` → `ConfiguratorBridge` (`tests/Integration/ConfiguratorEntryTest.php`): another default channel keeps the inherited `app` channel, handler lists are replaced whole, channel maps merge key by key, and absent, null and wrongly typed settings behave as the README now documents. No runtime change; `kariricode/configurator` joins `require-dev`.

### Changed

- SECURITY.md: private vulnerability reports go to security@kariricode.org,
  and a "Policy boundaries" section states what the policy covers.
  Documentation only; no runtime changes.
- README: a section on kariricode/observability 6.0, which meets this
  logger through PSR-3, the W3C `traceparent` string and callbacks (the
  trace of the active span, the application logger, gauges).
  Documentation only.

## [5.1.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-008). Nothing a 5.0
caller uses is removed; codes stay, and six messages no longer repeat the
rejected value.

### Added

- One named constructor per rule (§8.4, E-073):
  `ConfigurationException::channelsNotAMap()`, `defaultNotAChannel()`,
  `processorNotNamed()`, `processorFactoryInvalid()`,
  `definitionNotAMap()`, `settingNotAList()`, `settingNotAString()` and
  `settingNotAnInteger()` for 2923; one per setting for 2990
  (`bufferSizeBelowOne()`, `streamModeInvalid()`, `sampleRateOutOfRange()`…);
  `channelNameInvalid()`, `handlerTypeUnknown()`, `formatterUnknown()` and
  `processorUnknown()`; `InvalidLevelException::levelUnknown()` and
  `severityUnknown()`; `InvalidTraceContextException::spanIdInvalid()` and
  `parentSpanIdInvalid()`.
- Typed failure data, `public private(set)`:
  `ConfigurationException::$channel`, `$key` and `$component`;
  `InvalidLevelException::$type`; `DeliveryException::$handler`,
  `$processor` and `$sampler`.
- Instruction lane `logging-log`, with OPcache and with JIT, its baseline
  in `tools/quality/devkit-instructions.json` and `composer
  perf-cachegrind` (§13.4); 5.1.0 counts the same instructions as 5.0.0.
- `ExceptionShapeTest` and `TestNamesTest` in the conformance suite; the
  exception test checks each rule's code, message and data, and the
  behaviour tests check which setting failed, not only the code.

### Changed

- 2911, 2920, 2921, 2922, 2901 and 2902 no longer repeat the rejected
  channel name, handler type, formatter, processor, level or severity
  (E-047); the channel and the key that locate the fault stay. Messages are
  not part of the compatibility promise (§32.3).
- `LogfmtFormatter` appends the pairs of a nested map one by one instead of
  spreading them into the array it builds (KC-PERF-007, which Devkit 1.9.0
  reports); the output is the same.
- The nine inline `@var mixed` tags name the Psalm limitation they work
  around (E-077).
- Tests carry `#[Test]` and no `test` prefix (§19.8); the PER-CS rule set
  takes its canonical name, `@PER-CS3x0`.
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by
  SHA-256; `composer.json` declares Specification 4.8.1.

### Deprecated

- `ConfigurationException::invalidDefinition()` and `invalidSetting()`,
  which take a text, and `invalidChannelName()`, `unknownHandlerType()`,
  `unknownFormatter()` and `unknownProcessor()`, which repeat the rejected
  value; `InvalidLevelException::unknownLevel()` and `unknownSeverity()`;
  `InvalidTraceContextException::spanId()`. All go in 6.0.0.
- The public constructors of `ConfigurationException`, `DeliveryException`,
  `InvalidLevelException` and `InvalidTraceContextException`, inherited
  from their `kariricode/exception` base or from `CarriesErrorCode`: each
  class now declares it with `@deprecated 5.1.0 Private in 6.0.0`.

## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.
[UPGRADE.md](UPGRADE.md) maps them.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Logging\Formatter\` | `KaririCode\Logging\Core\Formatter\` |
  | `KaririCode\Logging\Handler\` | `KaririCode\Logging\Core\Handler\` |
  | `KaririCode\Logging\Processor\` | `KaririCode\Logging\Core\Processor\` |
  | `KaririCode\Logging\Sampler\` | `KaririCode\Logging\Core\Sampler\` |
  | `KaririCode\Logging\Sink\` | `KaririCode\Logging\Core\Sink\` |

- The tests mirror the new folders.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.10.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.0.1] — 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.

## [4.0.0] — 2026-11-28

4.0.0 replaces the 1.x line. The 4.x code was developed outside this
repository; its 4.0 delivery was reviewed and brought to KaririCode
Specification V4.3.3 before its first release. [UPGRADE.md](UPGRADE.md)
maps 1.x to 4.0.

### Spec V4.3.3 conformance (2026-11-28)

Changes over the 4.0 tarball.

**Breaking**

- `Contract\LogEntry` is gone: contracts take the `ValueObject\LogEntry`
  value, whose getters (`getLevel()`, `getMessage()`…) gave way to its
  public readonly properties (§18). Its constructor takes `timestamp`
  after `channel`; `LogEntry::now()` stamps the current time in UTC.
- Exceptions carry codes from LOG 2900–2999 on the families of
  kariricode/contract (ADR-004): `LoggingException` is now the marker
  interface; `InvalidLevelException` (Validation, a
  `Psr\Log\InvalidArgumentException`), `ConfigurationException`
  (Configuration), `InvalidTraceContextException` (Validation) and
  `DeliveryException` (Runtime). `FormatterException`,
  `HandlerException` and `SinkException`, which nothing threw, are gone.
- An unknown level throws `InvalidLevelException`, as PSR-3 asks, instead
  of `\ValueError`; a level of another type no longer becomes Debug.
- `TraceContext` rejects IDs W3C Trace Context does not allow;
  `toArray()` is gone (§18).
- `RateSampler` takes rates by level name (`['debug' => 0.1]`): the
  tarball's array keyed by `LogLevel` cases cannot exist in PHP. Rates
  outside 0.0–1.0 are rejected instead of clamped.
- `AdaptiveSampler` keeps the share the previous window allows (below);
  its constructor takes a `clock`, and `getCurrentRate()` and
  `getWindowEntryCount()` became `currentRate()`.
- `BufferedHandler` lost `flushOnOverflow`, which nothing read;
  `getBufferCount()` became `count()` (Countable) and `flush()` returns
  whether every entry was written.
- `StreamHandler` lost `bubble` and `isBubbling()`, which nothing read;
  `LineFormatter` lost `allowInlineLineBreaks`, since a line break in a
  value is how records are forged (ADR-005).
- `RotatingFileHandler` takes a `RotationPolicy` (`maxFiles`,
  `dateFormat`, `timezone`, `clock`) instead of three parameters.
- `StreamSink::getErrorCount()` became `failures()`; the mode must be a
  writing mode.
- `Logger::create()` is gone (six parameters, §13): build
  `new Logger(new ChannelLogger(...), $registry)`.
- `ConfiguratorBridge` builds from the "logging" namespace with
  `registry()`, `logger()` and `channel()`; processors are registered as
  factories with `withProcessor()` instead of class names, so
  configuration never names a class to instantiate (ADR-007).
- `ProcessorPipelineBridge` runs a `Processor\Pipeline` (or a single
  `Processor\Processor`) of kariricode/contract over the context;
  chaining the package's own processors is what a channel does.
- `ObservabilityBridge::snapshot()` returns `HandlerMetrics` instead of
  an array.
- `AsyncBridge` is gone: it buffered without any asynchrony, as
  `BufferedHandler` does. `Attribute\Logged`, which nothing read, and the
  unused `Enum\FormatterType` and `Enum\SinkType` are gone.
  `SensitiveField` keeps `replacement` and applies to properties.

**Added**

- `ChannelLogger` and `LoggerFactory` take an `onFailure` callback that
  receives a `DeliveryException` for each entry a handler did not write
  and each handler, processor or sampler that threw (ADR-002).
- `TraceContext::fromTraceparent()` starts a span under a W3C
  `traceparent` header.
- `ContextNormalizer` replaces properties marked `#[SensitiveField]`
  with their marker (ADR-006).
- `LogEntry::now()`, `withReplacedContext()`, `withReplacedExtra()`;
  `RotationPolicy`, `HandlerMetrics`, `LoggingConfigProvider` (the
  contract's `ConfigProvider`); `MemoryProcessor::readable()`.
- `composer.json` provides `psr/log-implementation` 3.0.0.
- A conformance suite (27 tests) and an integration suite that writes to
  files, sockets and child processes.

**Changed**

- Requires kariricode/contract ^2.11 (the tarball asked for ^4.0, which
  does not exist), kariricode/exception ^2.0.3, psr/log ^3.0 (imported
  but not required) and ext-mbstring.
- `ChannelLogger` validates its channel name: 1 to 64 letters, digits,
  ".", "_" or "-", starting with a letter or digit.
- `LoggerFactory` builds a channel without configuration from the
  "default" configuration under its own name, and rejects a channel
  configured twice.
- `SanitizationProcessor` compares keys without case and separators and
  matches by ending ("user_password", "X-Api-Key", "client_secret");
  short names (auth, pin, rg) match whole keys; nesting deeper than 32 is
  replaced whole.
- `TimestampProcessor` reads the entry's time, not the clock.
- `ContextNormalizer::normalize()` takes one argument; objects are
  written with their public properties; a cycle is detected per path.
- `FilterHandler` asks its inner handler and rejects an empty band;
  `FallbackHandler` also falls back when the primary throws or does not
  want the entry.

**Fixed**

- `RateSampler` threw a TypeError for any configured rate.
- `ConfiguratorBridge` passed a string to `StdoutSink`'s boolean
  parameter, so every stderr handler threw a TypeError, and instantiated
  any class a configuration named.
- `LineFormatter` escaped only CR and LF in the message, so other
  controls, bidi characters or the channel could forge or disguise lines;
  `LogfmtFormatter` let a line break inside a quoted value end the record
  and let a context key `level` or `msg` replace the record's own field
  (CWE-117).
- `RotatingFileHandler` pruned with a glob of the base path, so `[`, `*`
  or `?` in it matched other files, and a date format that does not sort
  by name deleted the newest files; it kept one file more than
  `maxFiles`.
- `JsonFormatter` threw on invalid UTF-8 in a message, losing the entry.
- Sinks took a partial write for a complete one; `SocketSink` cut
  sub-second timeouts to zero, which means no timeout.
- `StdoutSink` used STDOUT and STDERR, which exist only in the CLI.
- `ChannelLogger` let a sampler's exception reach the caller.
- `AdaptiveSampler` computed the rate from the window in progress, so
  the first entries of each window were dropped.
- `ContextNormalizer` took an object seen twice for a cycle.
- `ObservabilityBridge` returned an integer failure rate for zero
  entries and skipped its counters when the handler threw.
- `TimestampProcessor` computed milliseconds through a float.

### Review of the 4.0 tarball (2026-11-28)

Measured with the configurations of this release: 215 tests with 7
errors and 2 failures, PHPStan 128 findings (22 in `src`), Psalm 151
errors, 30 of 87 files off PER-CS 3.0 and 5 breaches of §13
(`LogEntry::__construct()` with 7 parameters, `ContextNormalizer::normalize()`
at cyclomatic 14, `ChannelLogger::__construct()` with 5,
`Logger::create()` with 6, `RotatingFileHandler::__construct()` with 6).
The tarball had no README, changelog, decision records or license; its
`docs` directory was empty, and directories named after an unexpanded
`mkdir -p {src/{…}}` sat next to the code.

### 4.0 (tarball)

Structured-first rewrite: an immutable log entry, channel loggers with
processors, samplers and handlers, stream, socket and standard-output
sinks, JSON, line and logfmt formatters, trace correlation, adaptive
sampling and redaction of sensitive fields, behind PSR-3.

## [1.2.0] — 2025-08-12

- `SilentLogger` for code that may run without a logger; the
  introspection processor and its tests reworked.

## [1.1.1] — 2025-08-11

- Dependencies updated.

## [1.1.0] — 2024-09-28

- Conditional logic of the logger moved into named methods.

## [1.0.0] — 2024-09-23

- First release: a PSR-3 logger with file, console, Slack and syslog
  handlers, formatters, processors, anonymizers, async and contextual
  decorators, and a configuration generator.
