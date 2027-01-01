# Security Policy — kariricode/logging

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification V4.12.0 §20–§24 and §32.

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supported Versions

| Version | Status |
|---|---|
| 5.x | Supported |
| < 5.0 | Not supported |

## Threat Model

The package turns the application's log calls into records on disk, on
a socket or on standard output. The application and its configuration
(channels, handlers, paths) are trusted; messages and context values
often carry data from users and from other systems; whoever reads the
logs — people in a terminal, collectors, parsers — must be able to trust
that each record is one record. The threats are a value that forges or
hides a record, secrets and personal data written to logs, a logging
failure that takes the application down, logs that vanish without
anyone knowing, and file handling that touches files with other names.

```
application ─► log(level, message, context) ─► processors ─► sampler ─► handlers ─► formatter ─► sink
               user data in message/context     redaction                            escaping     file, socket,
                                                (CWE-532)                            (CWE-117)    stdout
                     failures ─► onFailure(DeliveryException) — never thrown at the caller
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| A value that forges or disguises a record | Every formatter writes control characters, line and paragraph separators and bidi controls as escapes (`Escaper`); logfmt quotes and escapes values and never lets a context key replace a record field or another key; channel names are restricted to a safe set | Pretty-printed JSON spreads one record over lines by design; it is for development | V16 Security Logging and Error Handling |
| Secrets and personal data in logs | `SanitizationProcessor` redacts values under sensitive key names (password, secret, token, API key, authorization, cookie, session ID, private key, credentials, card number, CVV, SSN, CPF, CNPJ, and your own), and every channel built from configuration runs it (ADR-009); the same names are redacted inside objects, in their public properties and the arrays they hold, as are properties marked `#[SensitiveField]`; `BufferedHandler` holds the data that the redaction left, so nothing added to an object or a referenced array before the write is written (ADR-011); delivery failures name classes, not the data that failed | Secrets under keys the list does not know, or inside messages, are written; the application decides what it logs | V16, V14 Data Protection |
| A logging failure that takes the application down | Sinks report failure with false; `ChannelLogger` catches what handlers, processors and samplers throw; a failing callback is ignored | An unknown level throws `InvalidLevelException`, as PSR-3 requires | V16 |
| Logs that vanish without anyone knowing | `onFailure` receives a `DeliveryException` for every entry a handler did not write, those `BufferedHandler` held included, and for every component that threw; `ObservabilityBridge` counts the lost entries of the handler it wraps, a buffer included; the exception of an entry has items of its own, so a long request body beside it hides it neither from the samplers nor from the record (ADR-006) | Without a callback, failures are silent by design. A process that is killed, or that runs out of memory, loses what `BufferedHandler` holds; a handler of the application around it hides all but one loss of a batch that a log call writes, and every loss of one that `close()` or the destructor writes | V16 |
| File handling outside the package's own files | `RotatingFileHandler` deletes only files named `<base>-<date>.log` whose date parses back with its own format; no glob; its directory is created with 0755 | A file of that name written by another program is deleted too (ADR-010); the application chooses the base path, and creates the directory itself when it needs other permissions | V12 File Handling |
| A flood of log entries exhausting disk or collector | `RateSampler` and `AdaptiveSampler` keep a share of routine entries, never errors; strings of the context are cut at `maxStringLength`, nesting at `maxDepth`, the items of a context at 10,000, in the redaction and in every formatter; a log call makes no copy of the items past them, however large a request body is (ADR-006); a message is filled with 100 values at most, each cut at 10,000 characters; `BufferedHandler` writes once its entries take about 8 MB | Errors are never sampled, so an error storm is written whole; the length of a message has no limit; the texts of a context have no limit together: writing them takes up to 30 times their length for a moment, so limit the size of the bodies that you log; a buffer does not count the arrays and objects that an exception holds | V2 Validation and Business Logic |
| Configuration that runs code | `ConfiguratorBridge` builds only the handler types, formatters and processors it knows, plus factories the application registers; no class name from configuration is instantiated | Factories registered by the application run as written | V13 Configuration |

## ASVS 5.0 requirement map

The target is level 2 (`extra.kariricode.asvs`). ASVS verifies applications, so each
row names what the package does toward a requirement and what stays with the
application; the threat model above gives the reasoning. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.3.2 dynamic code | 1 | `ConfiguratorBridge` builds only the handler types, formatters and processors it knows, plus factories the application registers; no class name from configuration is instantiated | register only factories you trust | `ConfiguratorBridgeTest::unknownNamesAreReported`, `aFactoryMustReturnAProcessor` |
| V15.1.2 SBOM | 2 | `composer.lock` committed; `composer sbom` writes CycloneDX 1.5; `composer security` audits both locks (see Supply Chain) | keep the application's own inventory | CI, `composer sbom` |
| V15.2.2 resource-demanding functionality | 2 | `RateSampler` and `AdaptiveSampler` keep a share of routine entries, every error and every entry with an exception; strings of the context are cut at `maxStringLength`, nesting at `maxDepth` and the items of a context at 10,000, in the redaction and in every formatter, without a copy of the others; a message is filled with 100 values at most, each cut at 10,000 characters; `BufferedHandler` writes once its entries take about 8 MB | size the sampling rates for the collector; limit the length of the messages you log, and the size of the request bodies | `rateSamplerKeepsErrorsAndExceptionsAlways`, `adaptiveSamplerKeepsErrorsAndExceptionsWhenSampling`, `samplersKeepAnEntryWithAnExceptionHoweverLongTheBodyBesideItIs`, `stringsAreCutAtTheLengthInCharacters`, `nestingStopsAtTheMaximumDepth`, `objectsThatReferToManyOthersCannotExhaustTheMemory`, `arraysThatReferToTheirParentCannotExhaustTheMemory`, `FullPipelineTest::contextsThatReferBackToThemselvesCannotExhaustTheMemory`, `LargeBodyTest::aLogCallTakesNoMemoryForAllTheItemsOfABody`, `aMessageDoesNotRepeatALongValueAsOftenAsAClientAsks`, `BufferedHandlerTest::largeEntriesAreWrittenBeforeTheyTakeTheMemoryOfTheProcess`, `EntryCopierTest::theTextsThatObjectsGiveStayWholeUpToEightMegabytes` |
| V16.2.1 log metadata | 2 | entries carry time, channel and level; `HostProcessor` adds where, `TraceContextProcessor` the W3C trace context for correlation | add who (the actor) to the context of security events | `hostProcessorAddsWhereTheEntryWasWritten`, `traceContextProcessorGivesEntriesTheProvidersTrace` |
| V16.2.2 time sources and offsets | 2 | entries are stamped in UTC and written as RFC 3339 with the offset | keep the host clock synchronized | `nowStampsTheCurrentTimeInUtc` |
| V16.2.4 common format | 2 | JSON and logfmt formatters, one record per line | — | `JsonFormatterTest`, `LogfmtFormatterTest` |
| V16.2.5 sensitive data in logs | 2 | `SanitizationProcessor` redacts values under sensitive key names at any depth of nested arrays and objects, extra fields included, on every channel built from configuration; properties marked `#[SensitiveField]` are hidden; delivery failures name classes, not data | add your own sensitive names; keep secrets out of messages | `SanitizationProcessorTest`, `ConfiguratorBridgeTest::aChannelRedactsSecretsWithoutNamingTheProcessor`, `redactsAtAnyDepthAndInExtraFields`, `ContextNormalizerTest::objectsShowTheirPublicPropertiesAndHideSensitiveOnes`, `theKeysOfAnArrayInsideAnObjectAreCheckedAtEveryDepth`, `FullPipelineTest::noFormatWritesASecretThatAnObjectHolds`, `HeldEntriesTest::aSecretAddedAfterTheRedactionIsNotWritten` |
| V16.4.1 log injection | 2 | every formatter writes control characters, line and paragraph separators and bidi controls as escapes; logfmt never lets a context key replace a record field; channel names are restricted to a safe set | prefer JSON or logfmt over pretty-printed JSON outside development | `EscaperTest`, `LineFormatterTest::aMessageCannotEndTheLineOrForgeTheNext`, `LogfmtFormatterTest::aLineBreakInAValueCannotStartAForgedRecord`, `contextCannotReplaceTheRecordFields`, `JsonFormatterTest::valuesThatCouldBreakTheLineStayInside`, `ChannelLoggerTest::rejectsNamesThatCouldBreakALogLine` |
| V16.4.2 log protection | 2 | `StreamSink` creates its directory with the configured permissions, `RotatingFileHandler` with 0755; rotation deletes only files named `<base>-<date>.log` in its own date format | give each rotating handler a directory or a base name of its own; keep log directories out of the web root; choose permissions for the files' readers | `theDefaultDirectoryPermissionsAre0755`, `RotatingFileHandlerTest::deletesOnlyFilesItWrites` |
| V16.4.3 separate log system | 2 | `SocketSink` sends entries to a collector over TCP, UDP or a Unix socket and reconnects after a failed write | run the collector on a separate system | `aFailedWriteClosesTheSocketSoTheNextOneReconnects`, `aHostMayNameItsTransport`, `writesRecordsOverUdp`, `writesRecordsToAUnixSocket` |
| V16.5.2 external resource failures | 2 | a failing sink, handler, processor, sampler or callback never reaches the caller; `onFailure` receives a `DeliveryException` for each lost entry, those of a batch of `BufferedHandler` included | pass `onFailure` and count what it receives | `ChannelLoggerTest::aHandlerThatThrowsDoesNotStopTheOthersAndIsReported`, `aCallbackThatThrowsDoesNotReachTheCaller`, `LostEntriesTest`, `ExceptionTest::deliveryFailuresAreRuntimeAndKeepWhatWasThrown` |

No secrets are committed: `kcode secret:scan` and its self-test run in CI.

The tests that inject a fault or hostile input and expect a refusal form one
suite: `kcode test --group=fail-closed`, which `composer security` runs too.

## Supply Chain

- Runtime dependencies are `psr/log` (the interface of every logger) and
  `kariricode/contract` (the exception families, the configuration
  provider and the pipeline that the bridges use), interfaces only, and
  `kariricode/exception` (the bases of the exceptions), which builds on
  the contract alone; no HTTP client, no encryption library. The PHP
  extension mbstring cuts long strings between characters.
- `composer.lock` and `devkit.lock` are committed; `composer.lock` is
  resolved from Packagist with a clean Composer home, with no path
  repository.
- `composer security` validates the manifest and the lock, audits the
  runtime lock and the toolchain lock (`.kcode/composer.lock`) for
  advisories, scans the tree for secrets and runs the fail-closed tests.
- `composer sbom` writes a CycloneDX 1.5 document from both locks; CI
  keeps it as a build artifact, and since 5.3.0 the GitHub release has it
  as an asset.
- The toolchain is pinned in `devkit.php`; CI installs kcode with a
  verified checksum, pins every action by its full commit SHA and runs
  the dependency review on pull requests.
- Each release is a signed tag (Specification 4.12.0 §32.2).

## Hardening checklist for applications

- Put `SanitizationProcessor` on every channel that may receive request
  or response data, and add your own sensitive field names.
- Mark sensitive properties of objects you log with `#[SensitiveField]`.
- Log what a client sent under a key of its own, after your own fields:
  `['id' => $id, 'exception' => $e, 'body' => $body]`. As the context itself it can
  take the names that you use, `exception` among them. Before your fields, a long one
  keeps them out of the record, all but the exception.
- Pass `onFailure` and count lost entries.
- Give each `RotatingFileHandler` a directory or a base name that no other
  program or logger uses: it deletes old files by their name.
- Keep log directories out of the web root; choose `directoryPermissions` of
  `StreamSink` for the files' readers, and create the directory of a
  `RotatingFileHandler` yourself when 0755 is too open.
- Prefer JSON or logfmt for collectors; keep pretty-printed JSON for
  development.
