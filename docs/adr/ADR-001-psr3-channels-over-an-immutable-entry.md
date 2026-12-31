# ADR-001: PSR-3 Channel Loggers over an Immutable Entry

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

The 1.x line was a Monolog-style logger with managers, registries,
builders, decorators and a configuration generator, a mutable record and
a runtime dependency on composer/composer. Components of the ecosystem
(circuit-breaker, console, runtime, template, observability) type their
loggers as `Psr\Log\LoggerInterface`; none uses the 1.x classes or the
`Logging` interfaces of kariricode/contract.

The 4.0 tarball rewrote the package around an immutable entry and a
fixed path: processors, a sampler, handlers. It kept two types for the
entry — a `Contract\LogEntry` interface with getters and a
`ValueObject\LogEntry` class — and its handlers, processors and samplers
took the interface.

### Prior Art

- PSR-3 (Logger Interface) and its `LoggerTrait`.
- Monolog 3: channels, handlers, processors, formatters, an immutable
  `LogRecord` since 3.0.
- OpenTelemetry Logs Data Model: timestamp, severity, body, attributes,
  trace and span IDs.

## Decision

- PSR-3 is the public interface: `ChannelLogger` implements
  `LoggerInterface` for one channel; `Logger` adds named channels from a
  `ChannelRegistry`; `LoggerFactory` builds channels from `ChannelConfig`
  on first use; `NullLogger` discards. The package provides
  `psr/log-implementation` 3.0.0.
- Each call becomes one `LogEntry`, a final readonly value with public
  properties (level, message, channel, timestamp in UTC, context, extra,
  trace). Processors return a changed copy; a handler never holds an
  entry that changes after it.
- The path is fixed: minimum level, processors in order, sampler, then
  every handler whose `isHandling()` accepts the entry.
- Contracts take the value: one entry type, no getters (§18). The
  message keeps its PSR-3 placeholders; structured formatters write
  message and context apart, `interpolatedMessage()` fills them.
- Levels are a pure enum of the eight RFC 5424 severities with PSR-3
  names (E-003).

## Consequences

### Positive

- Any PSR-3 consumer takes these loggers; no ecosystem component has to
  learn a package API.
- An entry seen by one handler is the entry every handler sees.

### Negative

- An application that wants another entry type wraps it in a processor;
  the value is final.
- Copying an entry per processor costs an allocation each; the built-in
  processors add a few fields.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the 1.x line | a runtime dependency on composer/composer, 317 PHPStan reports, a mutable record; nothing in the ecosystem used its API |
| Implement the `Logging` interfaces of kariricode/contract | they predate PSR-3 adoption in the ecosystem, use getters and setters, and no component types against them |
| Keep the entry interface beside the value | two types for one record, and the interface needs getters a value does not |

## References

- PSR-3: https://www.php-fig.org/psr/psr-3/
- RFC 5424 §6.2.1 (severity).
- OpenTelemetry Logs Data Model: https://opentelemetry.io/docs/specs/otel/logs/data-model/
- KaririCode Specification V4.3.3 §5, §18; ARFA 1.3 P2, E-003.
- ADR-002, ADR-005.

## Amendment — 5.4.0 (2026-12-31)

The references cite ARFA 1.3 P2 for immutable values. In the text of ARFA 1.3 that
is principle P1, Immutable State Transformation; P2 is Reactive Flow Composition.
The decision does not change.
