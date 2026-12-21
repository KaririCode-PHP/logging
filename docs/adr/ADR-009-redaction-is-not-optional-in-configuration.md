# ADR-009: Redaction Is Not Optional in Configuration

## Status

Accepted — V5.2.0

## Date

2026-12-21

## Context

ADR-006 made `SanitizationProcessor` a processor like the others, and
ADR-007 let configuration name it. `LoggingConfigProvider` declared
`processors: []`, so an application that configured nothing, and one that
listed other processors, wrote `password`, `Authorization` and `Cookie`
values in clear. The ecosystem lab
(`KaririCode-PHP/examples`, `labs/ecosystem-integration`) measured it: eight
secrets of eight reached the file with the package's own defaults.
Specification §23.7 asks for a mandatory processor.

An object in the context was written with every public property not marked
`#[SensitiveField]`. The values of other packages (a connection
configuration, say) cannot carry an attribute of this one.

## Decision

- `ConfiguratorBridge` appends a `SanitizationProcessor` to every channel
  whose processors have none. It runs last, so it sees the fields the
  others add. A configuration that names `sanitize` chooses its place, and
  an application may register its own processor under that name.
- No setting turns it off. A channel that must write raw values is built in
  code, with `ChannelLogger`, where the choice is visible in review.
- `ContextNormalizer` writes `***` for a public property whose name is
  sensitive. The names have one source, `Core\Redaction\SensitiveNames`.

## Consequences

### Positive

- The defaults of the package, and any list of processors, are safe.
- Logging needs no other package for it, and kariricode/observability needs
  nothing from Logging.

### Negative

- A field such as `page_token` reads `***` on channels that showed it.
- Secrets inside messages are still written, as ADR-006 says.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Only change the default to `['sanitize']` | a channel's list replaces the inherited one, so an application that adds `trace` loses redaction |
| Refuse a channel without `sanitize` | breaks applications at boot for what the bridge can do itself |
| A `redaction: false` setting | one line of configuration would undo the control |

## References

- KaririCode Specification 4.9 §20.3, §23.7; OWASP ASVS 5.0 V16.2.5; CWE-532.
- ADR-006, ADR-007.
