# ADR-008: Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, a Log Lane

## Status

Accepted — V5.1.0; amends ADR-004 (codes and families stay as it set them)

## Date

2026-12-17

## Context

KaririCode Specification 4.8.1 gives a failure class its shape (§8.4,
E-073, E-074): one named constructor per rule, none taking a part of its
text from its caller; what a handler needs in typed properties; a private
constructor, or, where a class inherited the public constructor of its
`kariricode/exception` base, one declared `@deprecated <version> Private in
<next major>` in the next minor release (`kariricode/exception` ADR-006);
and a message that never repeats a rejected value (E-047). An inline
override of an analyser names the tool limitation beside it (E-077), and a
component on the request path declares instruction lanes that read what
they produce (§13.4, E-078, E-094).

5.0.0 had two named constructors that took a text:
`ConfigurationException::invalidDefinition($channel, $reason)`, which
`ConfiguratorBridge` called for eight rules, and `invalidSetting($component,
$reason)`, called by eleven classes for thirteen rules.
`InvalidTraceContextException::spanId($field)` took "span" or "parent
span". Six repeated a rejected value, quoted: the channel name that failed
its pattern, the handler type, formatter and processor names that a
definition gave, the level name and the RFC 5424 severity. The four classes
inherited the public constructor of their base (or of `CarriesErrorCode`),
and none carried typed data. Nine inline `@var mixed` tags gave no reason.
Devkit 1.9.0's `perf:audit` found one KC-PERF-007: `LogfmtFormatter`
spread each nested map into the array it was building. Logging, which an
application does on the requests it serves, had no lane.

## Decision

1. **One rule per named constructor.** `ConfigurationException` gains
   `channelsNotAMap()`, `defaultNotAChannel()`, `processorNotNamed()`,
   `processorFactoryInvalid()`, `definitionNotAMap()`, `settingNotAList()`,
   `settingNotAString()` and `settingNotAnInteger()` for 2923, and one per
   setting for 2990: `rotationMaxFilesNegative()`,
   `rotationDateFormatInvalid()`, `pipelineContextNotAnArray()`,
   `exceptionDepthNegative()`, `socketAddressInvalid()`,
   `streamPathEmpty()`, `streamModeInvalid()`, `normalizerLimitBelowOne()`,
   `sampleRateOutOfRange()`, `adaptiveSamplerOutOfRange()`,
   `bufferSizeBelowOne()`, `basePathInvalid()` and `levelRangeInverted()`.
   `InvalidTraceContextException` gains `spanIdInvalid()` and
   `parentSpanIdInvalid()`. These keep the 5.0.0 messages.
2. **No rejected value in a message (E-047).**
   `channelNameInvalid()`, `handlerTypeUnknown()`, `formatterUnknown()`,
   `processorUnknown()`, `levelUnknown()` and `severityUnknown()` name the
   rule, and the channel and key that locate the fault, but not the value
   that broke it: a definition can come from a file an attacker wrote, and
   a level can come from a request. A channel the registry does not hold, a
   channel configured twice and the debug type of a level stay quoted: they
   are identifiers the application chose, and `quote()` neutralises them.
   The ten constructors these replace are deprecated until 6.0.0 and keep
   their 5.0.0 behaviour.
3. **Typed failure data**, `public private(set)`, set after `new self`:
   `ConfigurationException::$channel`, `$key`, `$component`;
   `InvalidLevelException::$type`; `DeliveryException::$handler`,
   `$processor`, `$sampler`.
4. **Constructors.** The four classes declare the constructor they
   inherited, with `@deprecated 5.1.0 Private in 6.0.0`.
   `InvalidLevelException` calls the trait's under the alias `carry()`, as
   the `kariricode/exception` bases do; PHPStan's strict rules do not follow
   a call through a trait alias, and the ignore beside it says so.
5. **Inline overrides.** Removing the nine `@var mixed` tags was tried:
   without each one Psalm reports `MixedAssignment`, so all stay and name
   that limitation.
6. **Algorithmic cost.** `LogfmtFormatter` appends the pairs of a nested
   map one by one (KC-PERF-007); keys are dotted strings, so the result is
   the same.
7. **A log lane.** `logging-log` logs 1,000 entries per pass with a context
   of three keys through the channel of the README: the trace, sanitization
   and exception processors and a JSON handler. Its sink counts the entries
   and bytes it is given, the cycle collector is off, and a run that wrote
   another number of entries fails. Instructions per steady pass on PHP
   8.4.28, `tools/quality/devkit-instructions.json`:

   | Mode | 5.1.0 (baseline) | 5.0.0, same lane |
   |---|---|---|
   | opcache | 111,435,652 | 111,406,627 |
   | jit | 90,731,200 | 90,753,080 |

   The clock and the random trace IDs move a run by up to 0.03%, so the two
   versions cost the same. The runs
   set `opcache.file_update_protection=0` through `PHP_INI_SCAN_DIR`: with
   its default of 2 seconds, Devkit 1.9.0 can count about 240,000 more
   instructions in the first lane of a run.
8. **What waits for 6.0.0.** A class for each failure (`ExceptionShapeTest`
   lists the four classes with several codes), the private constructors and
   the removal of the deprecated named constructors.

## Consequences

- A handler reads the channel, the key or the component from typed
  properties; messages are not part of the compatibility promise (§32.3).
- A message no longer shows which handler type, formatter, processor,
  level or severity was rejected; the definition, the channel and the key
  it names say where to look.
- A 5.0 caller of `new` on the four classes and of the deprecated named
  constructors keeps working until 6.0.0.
- `ConfigurationException` has 34 public methods, over the soft budget of
  10 that the complexity gate warns about, until 6.0.0 splits it.
- `composer perf-cachegrind` gates the cost of an entry, where Valgrind is
  installed. About a third of an entry is the JSON formatter and about half
  the sanitization and trace processors (hrtime, 20,000 entries).

## Alternatives Considered

1. **One named constructor that takes a rule from an enum** — rejected: one
   constructor would state many rules, and §8.4 asks for one rule each.
2. **Keep the rejected names, quoted** — rejected: `quote()` stops a forged
   line, not a secret written in the wrong key (E-047).
3. **Private constructors in 5.1.0** — rejected: `new` on the four classes
   would break inside 5.x (§32.3).

## References

- KaririCode Specification 4.8.1 §8.4, §13.3, §13.4, §29.2, §32.3; errata
  E-047, E-073, E-074, E-077, E-078, E-094
- `kariricode/exception` SPEC-001 §2.3 and §4; its ADR-006
- ADR-002, ADR-003, ADR-004, ADR-007
