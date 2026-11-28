# Security Policy — kariricode/logging

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification V4.3.3 §20–§24 and §32.

## Reporting a vulnerability

E-mail **walmir.silva@kariricode.org** with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities. The fix timeline is agreed per report.

## Supported Versions

| Version | Status |
|---|---|
| 4.0.0 | Supported once tagged; QD-V433 record in `docs/quality/QD-V433-COMPLIANCE.md` |
| 1.x | The published line; 4.0.0 replaces it, and it receives no fixes |

## Threat Model

The package turns the application's log calls into records on disk, on
a socket or on standard output. The application and its configuration
(channels, handlers, paths) are trusted; messages and context values
often carry data from users and from other systems; whoever reads the
logs — people in a terminal, collectors, parsers — must be able to trust
that each record is one record. The threats are a value that forges or
hides a record, secrets and personal data written to logs, a logging
failure that takes the application down, logs that vanish without
anyone knowing, and file handling that touches files it does not own.

```
application ─► log(level, message, context) ─► processors ─► sampler ─► handlers ─► formatter ─► sink
               user data in message/context     redaction                            escaping     file, socket,
                                                (CWE-532)                            (CWE-117)    stdout
                     failures ─► onFailure(DeliveryException) — never thrown at the caller
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| A value that forges or disguises a record | Every formatter writes control characters, line and paragraph separators and bidi controls as escapes (`Escaper`); logfmt quotes and escapes values and never lets a context key replace a record field; channel names are restricted to a safe set | Pretty-printed JSON spreads one record over lines by design; it is for development | V16 Security Logging and Error Handling |
| Secrets and personal data in logs | `SanitizationProcessor` redacts values under sensitive key names (password, secret, token, API key, authorization, cookie, session ID, private key, credentials, card number, CVV, SSN, CPF, CNPJ, and your own); `#[SensitiveField]` hides object properties; delivery failures name classes, not the data that failed | Secrets under keys the list does not know, and secrets inside messages, are written; the application decides what it logs | V16, V14 Data Protection |
| A logging failure that takes the application down | Sinks report failure with false; `ChannelLogger` catches what handlers, processors and samplers throw; a failing callback is ignored | An unknown level throws `InvalidLevelException`, as PSR-3 requires | V16 |
| Logs that vanish without anyone knowing | `onFailure` receives a `DeliveryException` for every entry a handler did not write and every component that threw; `ObservabilityBridge` counts lost entries | Without a callback, failures are silent by design | V16 |
| File handling outside the package's own files | `RotatingFileHandler` deletes only files named `<base>-<date>.log` whose date parses back with its own format; no glob; the directory is created with the configured permissions | The application chooses the base path and the permissions of what it creates | V12 File Handling |
| A flood of log entries exhausting disk or collector | `RateSampler` and `AdaptiveSampler` keep a share of routine entries, never errors; strings are cut at `maxStringLength`, nesting at `maxDepth` | Errors are never sampled, so an error storm is written whole | V2 Validation and Business Logic |
| Configuration that runs code | `ConfiguratorBridge` builds only the handler types, formatters and processors it knows, plus factories the application registers; no class name from configuration is instantiated | Factories registered by the application run as written | V13 Configuration |

## ASVS 5.0

Level 2 is the target. The controls above map to these requirements, each
with a test:

| Control | Test |
|---|---|
| Line breaks, controls and bidi characters cannot forge a record | `EscaperTest`, `LineFormatterTest::testAMessageCannotEndTheLineOrForgeTheNext`, `LogfmtFormatterTest::testALineBreakInAValueCannotStartAForgedRecord`, `JsonFormatterTest::testValuesThatCouldBreakTheLineStayInside` |
| Context cannot replace record fields | `LogfmtFormatterTest::testContextCannotReplaceTheRecordFields` |
| Channel names are safe | `ChannelLoggerTest::testRejectsNamesThatCouldBreakALogLine` |
| Sensitive keys and properties are redacted | `SanitizationProcessorTest`, `ContextNormalizerTest::testObjectsShowTheirPublicPropertiesAndHideSensitiveOnes` |
| Failures never reach the caller and are reported | `ChannelLoggerTest::testAHandlerThatThrowsDoesNotStopTheOthersAndIsReported`, `testACallbackThatThrowsDoesNotReachTheCaller` |
| Failure messages carry no entry data | `ExceptionTest::testDeliveryFailuresAreRuntimeAndKeepWhatWasThrown` |
| Rotation deletes only its own files | `RotatingFileHandlerTest::testDeletesOnlyFilesItWrites` |
| Configuration never names classes | `ConfiguratorBridgeTest::testUnknownNamesAreReported`, `testAFactoryMustReturnAProcessor` |
| No secrets committed | `tools/secret-scan.php` and its self-test |

## Supply Chain

- Runtime dependencies are `psr/log` and `kariricode/contract`,
  interfaces only, and `kariricode/exception`, which builds on the
  contract alone; no HTTP client, no encryption library.
- `composer.lock` is committed, resolved from Packagist with a clean
  Composer home, with no path repository.
- `composer security` validates the manifest and the lock, audits the
  runtime lock and the toolchain lock (`.kcode/composer.lock`) for
  advisories, and scans the tree for secrets.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build
  artifact.
- The toolchain is pinned in `devkit.php`; CI installs kcode with a
  verified checksum, pins every action by its full commit SHA and runs
  the dependency review on pull requests.
- Release tags are created by the maintainer (Spec V4.3.3 §32).

## Hardening checklist for applications

- Put `SanitizationProcessor` on every channel that may receive request
  or response data, and add your own sensitive field names.
- Mark sensitive properties of objects you log with `#[SensitiveField]`.
- Pass `onFailure` and count lost entries.
- Keep log directories out of the web root; choose `directoryPermissions`
  for the files' readers.
- Prefer JSON or logfmt for collectors; keep pretty-printed JSON for
  development.
