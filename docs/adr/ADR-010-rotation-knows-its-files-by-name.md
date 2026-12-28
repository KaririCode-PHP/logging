# ADR-010: Rotation Knows Its Files by Name

## Status

Accepted — V5.3.0. Amends ADR-005.

## Date

2026-12-28

## Context

ADR-005 lists what `RotatingFileHandler` may delete: names made of the base
name, "-", a date in the format of its policy, and ".log". Among the
consequences it says that "rotation never deletes a file it did not write".
The rule does not support that sentence. A file system keeps no author that
the handler could check, so a file with such a name is counted and may be
deleted whoever wrote it: another program, another logger with the same base
path, or the logger that this one replaced.

### Prior Art

- logrotate and Monolog's `RotatingFileHandler` also choose the files to
  delete by their names.

## Decision

- The behaviour stays. The sentence of ADR-005 is replaced by this one:
  rotation deletes only files whose name it would write itself, and it cannot
  tell who wrote them.
- The application gives each rotating handler a directory or a base name that
  nothing else uses. The docblock, the README and `SECURITY.md` say so.

## Consequences

### Positive

- The documents promise what the code can keep.
- Files left by an earlier process of the same application are still pruned.

### Negative

- Old `<base>-<date>.log` files of another program are deleted beyond
  `maxFiles` when the application points the handler at their base name.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep a list of the files written | a state file that can be lost or forged, and files from before it existed would never be pruned |
| Delete only files written by this process | with a process for each request, nothing would ever be pruned |
| Compare the owner of the file | programs often share a user, and one application may run under several |

## References

- ADR-005; OWASP ASVS 5.0 V16.4.2.
