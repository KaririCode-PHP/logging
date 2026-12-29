# ADR-002: Logging Never Fails the Caller, and Says What It Lost

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

A log call sits inside request handling, payments, shutdown paths. If a
full disk or a dropped collector made it throw, logging would take the
application down with it. The 4.0 tarball's channel logger caught what
processors and handlers threw — and dropped it: an entry lost to a full
disk left no trace anywhere. A sampler that threw still reached the
caller. Sinks returned false on failure, and the logger ignored the
result.

PSR-3 asks for one exception: a logger must throw
`Psr\Log\InvalidArgumentException` for a level it does not know.

### Prior Art

- Monolog: handlers throw by default; `WhatFailureGroupHandler` swallows;
  `FallbackGroupHandler` tries the next handler.
- log4j 2: an `ErrorHandler` per appender reports appender failures
  instead of propagating them.
- OWASP ASVS 5.0 V16.3 (security events are logged and failures to log
  are detectable).

## Decision

- Sinks report failure with `false` and never throw; handlers return
  whether they wrote the entry.
- `ChannelLogger` catches what processors, samplers and handlers throw:
  a failing processor is skipped and the entry goes on; a failing sampler
  keeps the entry; a failing handler loses the entry for itself only.
- Every such case, and every handler that returns `false` for an entry
  it accepted, reaches an optional `onFailure` callback as a
  `DeliveryException` (Runtime family, codes 2940–2943), with the entry
  (null for a failure in `close()`) and with what was thrown as the
  previous exception. A callback that throws is ignored.
- The one exception a log call throws is `InvalidLevelException`, the
  `Psr\Log\InvalidArgumentException` PSR-3 asks for.
- `FallbackHandler` and `BufferedHandler` keep this contract: the
  fallback catches the primary's exception; the buffer writes every held
  entry and reports whether all were written.

## Consequences

### Positive

- A broken destination costs entries, never requests; an operator who
  passes a callback can count or alert on every lost entry.
- Failure messages name classes, not entry data, so reporting a failure
  cannot leak what failed to be logged.

### Negative

- Without a callback, failures are silent by design.
- The callback runs inside the log call; a slow callback slows logging.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Let handler exceptions reach the caller | logging would fail requests and shutdowns |
| Swallow failures (the tarball) | lost entries leave no trace (ASVS V16.3) |
| Write failures to `error_log()` by default | a hidden side effect; the callback lets the application choose, `error_log` included |

## References

- PSR-3 §1.1 (unknown levels).
- OWASP ASVS 5.0 V16.3.
- KaririCode Specification V4.3.3 §8.4.
- ADR-001, ADR-004.

## Amendment — 5.3.0 (2026-12-28)

`onFailure` receives a `DeliveryException` for each entry that a
`BufferedHandler` held and could not write, also when `close()` or the destructor
writes the batch. 5.2.0 called it once, with the entry that caused the write, or
not at all, so the callback could not count every lost entry.

One log call can therefore call the callback as many times as the batch has
entries. The README names that under *Compatibility* as an exception of this
package to KaririCode Specification 4.11.0 §32.3, to correct a wrong result. It
does not wait for 6.0, because until then entries were lost without a report. A
callback that sends a message collects the calls and sends one.
