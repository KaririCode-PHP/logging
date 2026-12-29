# ADR-005: Records That Cannot Be Forged, Files It Does Not Own

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

Log messages and context values carry data from users and other systems.
If such a value holds a line break, a reader — a person, a collector, a
parser — sees a second record the application never wrote:
`"paid\n[2026-11-28] app.INFO: refund approved"`. Terminal escape
sequences and bidirectional controls disguise what a line says without
breaking it.

In the 4.0 tarball, `LineFormatter` replaced CR and LF in the message
only (and an option kept them); other controls, bidi characters and the
channel passed through. `LogfmtFormatter` quoted values with a line
break but did not escape it, so the break ended the record, and merged
context keys over the record's own fields, so a context key `level`
replaced the level. `JsonFormatter` threw on invalid UTF-8, losing the
entry. `RotatingFileHandler` deleted old files found by
`glob(<base>-*.log)`: glob characters in the base path matched other
files, and sorting by name deleted the newest files for date formats
that do not sort by name.

### Prior Art

- CWE-117 (improper output neutralization for logs), CWE-150, Unicode
  TR #9 and "Trojan Source" (bidi controls).
- kariricode/exception `CarriesErrorCode`: the same character set,
  neutralised in exception messages.
- logfmt as Go's go-logfmt writes it: quoting and escaping of values.

## Decision

- `Escaper` writes C0 and C1 controls, DEL, the line and paragraph
  separators and the bidirectional marks, embeddings and isolates as
  their JSON escapes (`\n`, `‮`), and turns invalid UTF-8 into
  U+FFFD. Every formatter runs every text field through it: channel and
  message in `LineFormatter`, quoted values in `LogfmtFormatter`, the
  encoded line in `JsonFormatter` (JSON already escapes C0 controls).
- `LineFormatter` loses `allowInlineLineBreaks`. `JsonFormatter` encodes
  with `JSON_INVALID_UTF8_SUBSTITUTE` and replaces context and extra with
  a marker when JSON still fails. Pretty-printed JSON spreads a record
  over lines by design, for development.
- `LogfmtFormatter` writes a value bare only when it is printable ASCII
  without spaces, quotes, "=" or "\"; otherwise it quotes it and escapes
  quotes, backslashes and controls. Keys keep `[A-Za-z0-9_.-]`. A context
  or extra key never replaces `ts`, `level`, `channel`, `msg`, the trace
  fields or an earlier key: it becomes `context.<key>` or `extra.<key>`.
- `ChannelLogger` accepts channel names of 1 to 64 letters, digits, ".",
  "_" or "-", starting with a letter or digit.
- `RotatingFileHandler` lists the directory and deletes only names that
  are the base name, "-", a date that `RotationPolicy` parses back to the
  same text, and ".log", oldest first by that date, keeping `maxFiles`
  including the current file. `RotationPolicy` rejects date formats that
  would not name a file or not parse back.

## Consequences

### Positive

- One call is one record in every format, whatever the data; parsers can
  trust record boundaries and field names.
- Rotation never deletes a file it did not write.

### Negative

- Readers see `\n` instead of a line break inside multi-line messages;
  stack traces are lists in the context, not lines in the message.
- Non-ASCII logfmt values are quoted.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Strip unsafe characters | silently changes the data; an escape shows it was there |
| Escape only CR and LF (the tarball) | other controls and bidi characters still disguise or break lines |
| Keep glob-based pruning with escaping | escaping glob syntax portably is fragile, and sorting by name stays wrong for some formats |

## References

- CWE-117: https://cwe.mitre.org/data/definitions/117.html
- Unicode TR #9; Boucher and Anderson, "Trojan Source" (2021).
- logfmt: https://brandur.org/logfmt
- OWASP ASVS 5.0 V16.4; KaririCode Specification V4.3.3 §24.
- ADR-001.

## Amendment — 5.3.0 (2026-12-28)

A context or extra key never replaces an earlier one, also when the two become
the same only after `LogfmtFormatter` has cleaned or joined them, such as
`user id` and `user_id`. The later one is written as `context.<key>`, and one
more as `context.<key>.2`. In 5.2.0 it replaced the earlier one, against the
decision above.

The key therefore holds the first value, where it held the last one, and a
collector can count on that. It is an exception of this package to the promise of
KaririCode Specification 4.11.0 §32.3, to correct a wrong result, and the README
names it under *Compatibility*. It does not wait for 6.0, because until then a
value was lost without a report. An application gives each value a key of its own.
