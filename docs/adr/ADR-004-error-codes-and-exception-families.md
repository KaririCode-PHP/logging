# ADR-004: Error Codes LOG 2900–2999 on the Exception Families

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

Neither line threw coded exceptions: 1.x had `LoggingException extends
\Exception` and a few subclasses; the 4.0 tarball had a base
`LoggingException extends \RuntimeException` with
`ConfigurationException`, `FormatterException`, `HandlerException` and
`SinkException`, of which only `ConfigurationException::unknownChannel()`
was ever thrown. An unknown level threw `\ValueError`, which PSR-3 does
not allow.

KaririCode Specification V4.3.3 §8.4 identifies a failure by its
kariricode/contract family plus a code from the component's block, and
the registry in kariricode/exception's CODE-BLOCKS.md assigns blocks.
The package held none.

### Prior Art

- kariricode/exception 2.0.2: the family bases, `ErrorCode`,
  `CarriesErrorCode`, `quote()`, and CODE-BLOCKS.md rule 3 (the lowest
  free block of 100 codes).
- kariricode/http ADR-003: a PSR-mandated parent class with
  `CarriesErrorCode`.

## Decision

- The package claims 2900–2999 under the prefix LOG, the lowest free
  block, before its first coded release (registry rule 3).
- `LogCode` is the code table (backed enum, E-003: `getCode()` reads the
  integer), laid out by area: 2900–2909 levels, 2910–2919 channels,
  2920–2929 logger definitions, 2930–2939 trace context, 2940–2949
  delivery, 2990–2999 settings.
- `LoggingException` is the marker interface every exception implements,
  with `$errorCode`.
- Families: `ConfigurationException` (Configuration) for unknown
  channels, invalid or duplicate channel names, unknown handler types,
  formatters and processors, malformed definitions and settings out of
  range; `InvalidTraceContextException` (Validation) for IDs W3C does
  not allow; `DeliveryException` (Runtime) for entries a handler lost,
  handed to the failure callback and never thrown (ADR-002).
- `InvalidLevelException` (Validation) extends
  `Psr\Log\InvalidArgumentException`, which PSR-3 requires, and carries
  its code through `CarriesErrorCode` instead of extending a
  kariricode/exception base — the conformance suite lists this one
  deviation.
- Exceptions nothing threw (`FormatterException`, `HandlerException`,
  `SinkException`) are gone. Messages quote channel names, types and
  levels with `quote()`; delivery failures name classes, never entry
  data.

## Consequences

### Positive

- A line starting `[LOG_2911]` names this package and one failure;
  `catch (LoggingException)` covers the package, `catch
  (Psr\Log\InvalidArgumentException)` keeps working for PSR-3 code.

### Negative

- The code table is API: a code is never renumbered or reused (rule 4).

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep uncoded exceptions | Spec §8.4; a log reader cannot tell this package's failures apart |
| Make `InvalidLevelException` extend `ValidationException` | it would no longer be the `Psr\Log\InvalidArgumentException` PSR-3 code catches |
| Throw `DeliveryException` from the log call | logging would fail the caller (ADR-002) |

## References

- kariricode/exception CODE-BLOCKS.md: https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
- PSR-3 §1.1.
- KaririCode Specification V4.3.3 §8.4; ARFA 1.3 E-003, P5.
- kariricode/http ADR-003.
- ADR-002, ADR-003.
