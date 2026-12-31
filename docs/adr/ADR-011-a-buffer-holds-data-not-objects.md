# ADR-011: A Buffer Holds Data, Not Objects

## Status

Accepted — V5.4.0. Completes ADR-001 and ADR-006.

## Date

2026-12-31

## Context

`BufferedHandler` writes an entry after the log call returned. Until 5.3.0 it
held the entry as it came, with the objects of the application and the PHP
references in its arrays. What the application changed in between was written as
changed:

- **A secret in clear (CWE-532).** `SanitizationProcessor` runs in the log call.
  A `password` added later through a reference, or an `iban` set later on a
  logged object when the application had named `iban` as sensitive, reached the
  file after the redaction had passed (CWE-367).
- **A record that is not true.** An order logged as `pending` was written as
  `paid`. ARFA 1.3 asks that a state never changes once it is built (principle
  P1, invariant I1), and ADR-001 says that a handler never holds an entry that
  changes after it.
- **Objects kept alive.** A connection or a lock in a context was not released
  before the buffer wrote.

A buffer is not a setting, so every channel that has one is built in code, where
a `SanitizationProcessor` is optional (ADR-009). The processor can therefore not
be the place that protects what a buffer holds.

### Prior Art

- Monolog's `BufferHandler` holds each record as it came.
- log4j 2 holds an immutable copy: `SmtpManager` and `AbstractDatabaseManager`
  add `event.toImmutable()` to their buffers, and `AsyncAppender` makes the
  message immutable before another thread writes it.

## Decision

- **A buffer delays the write and changes nothing else.** Its target gets a copy
  of every entry, made in the log call by `EntryCopier`: the values of PHP
  references, and data in place of each object. The formatter then writes the
  record of the log call.
- **Only what can change is replaced.** Exceptions and enums stay the objects
  they are, and a date is a copy, so a handler still finds the `Throwable` that
  PSR-3 puts under `exception`. Any other object becomes what
  `ContextNormalizer` writes for it: its text, or its public properties, redacted,
  with its class under `__class`. This is the form that `SanitizationProcessor`
  already gives an object (ADR-006), from the one place that knows what of an
  object may be written.
- **The formatter keeps its limits.** The copy cuts no string and goes 32 levels
  deep, as the redaction does. Where that is more than 10,000 items, it goes nine
  levels deep, the default of the formatters, so that levels that most of them
  leave out do not take the place of items that they write.
- **An array with a class under `__class` is written like that object.** The class
  is no item and has no level. Without this rule, a formatter with a low
  `maxDepth` would write `[max depth reached]` in place of the class.
- **The entry that makes the buffer write is copied too.** A handler behind a
  buffer gets one shape, whatever the level of an entry and however full the
  buffer is.
- **An object that cannot be read loses its entry, with a report.** What it throws
  goes on to the channel logger, which hands it to `onFailure` as the previous
  exception of a `DeliveryException` (ADR-002). An entry that makes the buffer
  write is reported as not written, as in 5.3.0.

## Consequences

### Positive

- What the redaction left is what is written, on every channel with a buffer.
- A record says what was true in the log call. A property test compares it with
  the record of a handler that writes at once, for generated contexts and five
  formatters (Specification 4.11.0 §19.3).
- A channel without a buffer pays one `isset()` for each array that it writes: 0.06%
  more instructions in the lane `logging-log` with OPcache (106,896,803 before,
  106,959,016 after) and 0.04% with the JIT, on PHP 8.4.29 with Valgrind 3.22.0.

### Negative

- A handler of the application behind a buffer gets an array where it got an
  object. It is an exception of this package to the promise of KaririCode
  Specification 4.11.0 §32.3, as the objects that `SanitizationProcessor` replaces
  are (ADR-006), and the README names it under *Compatibility*. It does not wait
  for 6.0, because until then a secret could be written and a record could be
  wrong.
- Every entry behind a buffer is walked once more, in the log call: 1.1 µs for a
  context of three scalars, next to the 3.5 µs of its JSON record (PHP 8.4.29 with
  OPcache, median of 41 rounds of 2,000 on one machine).
- At the last levels that a formatter writes, a redacted property of a held object
  can read `[max depth reached]` instead of its marker, and an exception inside an
  object is cut one level earlier. Neither shows a value that was hidden.
- An exception keeps its trace, and with it the arguments of its frames, when
  `zend.exception_ignore_args` is off.
- A handler of the application that keeps entries by itself still has to copy
  them. The contract `Handler` says so.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Normalize the context with the default `ContextNormalizer` in the buffer | cuts at 10,000 characters and nine levels what a formatter with wider limits would write; turns the exception into an array, so `{exception}` in a message is no longer filled and a handler that reports exceptions finds none |
| Return arrays without references from `ContextRedactor` | leaves the objects, and does nothing on a channel without a `SanitizationProcessor`; every log call would look for references, for the sake of the channels with a buffer (0.7% more instructions in the same lane); and the processor returns the entry it was given when nothing is redacted, which it decides with `===`, blind to references |
| Redact again when the buffer writes | hides the secret and still writes a record that is not true |
| Format in the call and hold the text | a handler of the application has no formatter to ask, and `onFailure` needs the entry of a loss |
| `clone` or `serialize()` the objects | a clone is shallow and runs code of the application; closures, connections and enums refuse one or the other |

## References

- ARFA 1.3 §3.2 (principle P1) and §4.2.2 (invariant I1).
- KaririCode Specification 4.11.0 §12, §19.3, §23.7, §32.3.
- CWE-367: https://cwe.mitre.org/data/definitions/367.html
- CWE-532: https://cwe.mitre.org/data/definitions/532.html
- PSR-3 §1.3 (the `exception` key).
- ADR-001, ADR-002, ADR-006, ADR-009.

## Amendment — 5.4.0 (2026-12-31)

A buffer and a formatter read through one internal class, `ContextReader`. In the
first form of this decision, which no release had, `EntryCopier` counted the items
of arrays itself and left the objects to `ContextNormalizer`. Near the limit of
10,000 items the counts differed, and a buffer cut a record that was written whole
in the log call:

- It counted the class of an object that `SanitizationProcessor` had replaced. Of
  5,000 such objects with one property each, a buffer wrote 3,333.
- It made an array of an exception inside an object, and the formatter then
  counted the fields of that array. Of 1,500 objects that held an exception with
  three frames, a buffer wrote 909.

With one reading there is one count. Exceptions, enums and dates now stay what
they are inside an object too, so an exception there is no longer cut one level
earlier.

A channel without a buffer no longer pays for this decision: an array reaches the
loop over its items in one call less, and the lane `logging-log` counts 0.5% fewer
instructions than in 5.3.0 (106,349,456 against 106,871,931 with OPcache, and
88,644,048 against 89,094,575 with the JIT, on one build of PHP 8.4.28 with
Valgrind 3.22.0).

**A buffer also writes once its entries take about 8 MB.** The objects that a buffer
held until 5.3.0 belonged to the application, and all its entries could share them. A
copy takes memory of its own, up to 4 MB for 10,000 items. Where a processor adds the
request to every entry, a JSON body of 30 KB was enough: with the 33rd such entry the
process passed the 128 MB that PHP allows by default and ended, and every held entry was
lost (CWE-770). `EntrySize` adds up what an entry holds, from what PHP takes for an array
and from the length of the texts, and the buffer writes when the sum reaches 8,000,000
bytes. The number is fixed, like the 10,000 items of a context. An entry with three
scalars counts about 800 bytes, so ordinary entries still fill a buffer first.

One entry has a limit too. An object can build its text again at each place that refers to
it, and a list with 16 references to a request of 8 MB ended a process in the copy. Each
800 bytes of such a text therefore count as one of the 10,000 items of the context, so all
of them take 8 MB at most. One that does not fit is cut at 10,000 characters, the default of
the formatters, and so is each of them in a context that is read at nine levels. An exception
is not copied. It counts with its message, its causes, their frames and the texts among the
arguments, but not with the arrays and objects that it holds, which may have no end.

- A limit on the items alone does not hold: an object that builds its text at each
  reading, as an HTTP message with its body does, is one item and takes megabytes.
- `memory_get_usage()` before and after the copy costs less, but the same entries would
  not always give the same batches, and the texts that only the buffer still holds are
  not in it.

A held entry has these effects too:

- `onFailure` gets the same data as a handler, for an entry that the buffer held and lost.
- A placeholder that names a closure or a resource is filled with its text. A handler
  that writes at once leaves the placeholder. One that names an object whose text was cut
  gets the cut text, where a handler that writes at once fills in all of it.
- A context that has more than 10,000 items together with its long texts is read twice, so
  an object that gives its text only once, such as the body of a request that cannot be
  rewound, is written empty. One of 5 MB beside 4,000 rows is enough.
- An exception stays the object it is, so a message that its class changes before the
  write is written as changed.
- A formatter that is set to write more than 10,000 characters gets no more than these of a
  text that was cut.
- In the log call, the copy of a context of three scalars takes 1.4 µs and its size
  0.4 µs, next to the 3.5 µs of its JSON record (PHP 8.4.29 with OPcache, median of 41
  rounds of 2,000 on one machine).
