# KaririCode\Logging — Documentation

## Architecture

```text
Application ── PSR-3 ──► Logger ─── channel('audit') ──► ChannelRegistry
                           │
                           ▼
                     ChannelLogger (one channel)
                           │
                           ├── LogEntry::now()            immutable entry
                           ├── processors                 TraceContext, Timestamp, Host, Memory,
                           │                              Exception, Sanitization, ProcessorPipelineBridge
                           ├── sampler                    Always, Rate, Adaptive
                           └── handlers                   Stream, RotatingFile, Filter, Buffered,
                                 │                        Fallback, Null, ObservabilityBridge
                                 ├── formatter            Json, Line, Logfmt (+ Escaper)
                                 └── sink                 Stream, Socket, Stdout, Null
                     failures ──► onFailure(DeliveryException, entry)
```

## Index

| Document | Subject |
|---|---|
| [ADR-001](adr/ADR-001-psr3-channels-over-an-immutable-entry.md) | PSR-3 channel loggers over an immutable entry |
| [ADR-002](adr/ADR-002-logging-never-fails-the-caller.md) | Logging never fails the caller, and says what it lost |
| [ADR-003](adr/ADR-003-toolchain-through-kcode.md) | Quality gates through KaririCode Devkit |
| [ADR-004](adr/ADR-004-error-codes-and-exception-families.md) | Error codes LOG 2900–2999 on the exception families |
| [ADR-005](adr/ADR-005-records-that-cannot-be-forged.md) | Records that cannot be forged, files it does not own |
| [ADR-006](adr/ADR-006-redaction-by-key-and-by-attribute.md) | Redaction by key name and by attribute |
| [ADR-007](adr/ADR-007-bridges-on-contracts.md) | Bridges on kariricode/contract, configuration without class names |
| [ADR-008](adr/ADR-008-specification-4.8.1-failures-and-a-log-lane.md) | Specification 4.8.1: one rule per named constructor, typed failure data, a log lane |
| [ADR-009](adr/ADR-009-redaction-is-not-optional-in-configuration.md) | Redaction is not optional in configuration |
| [ADR-010](adr/ADR-010-rotation-knows-its-files-by-name.md) | Rotation knows its files by name (amends ADR-005) |
| [ADR-011](adr/ADR-011-a-buffer-holds-data-not-objects.md) | A buffer holds data, not objects (completes ADR-001 and ADR-006) |
| [SPEC-001](spec/SPEC-001-logging.md) | Component specification |
| [QD-V4120-COMPLIANCE](quality/QD-V4120-COMPLIANCE.md) | Gate results of 5.4.0 against Specification 4.12.0 |
| [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md) | Gate results of 5.3.0 against Specification 4.11.0 |
| [QD-V480-COMPLIANCE](quality/QD-V480-COMPLIANCE.md) | Measured gate results of 5.1.0 against Specification 4.8.1 |
| [QD-V460-COMPLIANCE](quality/QD-V460-COMPLIANCE.md) | Quality record against Specification 4.6 |
| [QD-V433-COMPLIANCE](quality/QD-V433-COMPLIANCE.md) | Quality record against Spec V4.3.3 |
