# ADR-007: Bridges on kariricode/contract, Configuration Without Class Names

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

The 4.0 tarball had four "bridges" in `Integration/`, none of which used
another package:

- `ConfiguratorBridge` built loggers from arrays; it passed a string to
  `StdoutSink`'s boolean parameter (every stderr handler threw a
  TypeError) and instantiated any class name a configuration gave as a
  processor.
- `ProcessorPipelineBridge` chained the package's own processors, which
  a channel already does.
- `AsyncBridge` buffered entries with no asynchrony, as `BufferedHandler`
  does.
- `ObservabilityBridge` counted writes and returned an array.

kariricode/contract offers what real bridges need:
`Configuration\ConfigProvider` (a component declares its namespace,
defaults and schema to kariricode/configurator) and
`Processor\Pipeline` / `Processor\Processor` (value pipelines of
kariricode/processor-pipeline, sanitizers and transformers).

### Prior Art

- kariricode/configurator `ConfigurationBuilder::withProvider()`.
- kariricode/dotenv ADR on `EnvironmentResolver` (D14): bridges type
  against the contract, never against another package.
- kariricode/service-client ADR-007.

## Decision

- `LoggingConfigProvider` implements `ConfigProvider` for the "logging"
  namespace, with defaults that log JSON to standard error on an "app"
  channel.
- `ConfiguratorBridge` builds `ChannelConfig`, `ChannelLogger` and a
  `ChannelRegistry` from that namespace. It knows handler types (stream,
  rotating, stdout, stderr, socket, null), formatters (json, line,
  logfmt) and built-in processors by name; the application registers its
  own processors as factories with `withProcessor()`. Configuration
  never names a class to instantiate. Every key is checked for its type
  and reported with `ConfigurationException` (2920–2923).
- `ProcessorPipelineBridge` runs a contract `Pipeline` or `Processor`
  over the entry's context; a result that is not an array is a
  configuration error, which the channel reports as a processor failure.
- `ObservabilityBridge` stays a handler decorator that measures writes;
  `snapshot()` returns `HandlerMetrics`, a value an exporter publishes.
- `AsyncBridge` is removed; `BufferedHandler` gains a destructor flush.

## Consequences

### Positive

- Logging joins the configuration and processing pipelines of the
  ecosystem through interfaces only; the package installs no other
  KaririCode component.
- A configuration file cannot make the application instantiate an
  arbitrary class.

### Negative

- Processors that need arguments are registered in code, not configured
  by class name.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep class names in configuration, checked against `Processor` | still lets configuration choose which constructors run |
| Depend on kariricode/configurator | a component depends on contracts, not on peers (Spec §31) |
| Keep `AsyncBridge` as an alias | a name that promises asynchrony it does not have |

## References

- kariricode/contract `Configuration\ConfigProvider`, `Processor\Pipeline`.
- KaririCode Specification V4.3.3 §31; ARFA 1.3 P3.
- kariricode/service-client ADR-007.
- ADR-001, ADR-002.

## Amendment — 5.4.0 (2026-12-31)

The references cite ARFA 1.3 P3 for composition. In the text of ARFA 1.3 that is
principle P2, Reactive Flow Composition; P3 is Metric-Driven Adaptive Control. The
decision does not change.
