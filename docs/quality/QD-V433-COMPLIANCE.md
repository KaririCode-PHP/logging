# QD-V433-COMPLIANCE: kariricode/logging 4.0.0

- **Status: PASS** (automated gates)
- **Date:** 2026-11-28
- **Component:** kariricode/logging 4.0.0; psr/log ^3.0 (3.0.2 locked); kariricode/contract ^2.11 (2.12.1 locked); kariricode/exception ^2.0.3 (2.0.3 locked)
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2; PSR-3
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally (§1) and in CI: run
[46143193619](https://github.com/KaririCode-PHP/logging/actions/runs/46143193619)
passed the gates on PHP 8.4.28 and the suites on PHP 8.5.13 with the lowest
dependencies (psr/log 3.0.0, kariricode/contract 2.11.0,
kariricode/exception 2.0.2), at `837c30b`. The status turns FAIL if a gate
fails. PASS covers the automated gates (G1, G4, G5, G6); G3 needs a second
reviewer (§8). No score is
assigned (E-006). This is the first quality record of the 4.x line: the
4.0 tarball measured itself with no gate, and the published 1.2.0 failed
its CI (PHPStan 317, Psalm 176, 2 errors and 2 failures among 278 tests,
11 advisories).

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-11-28 (§2). CI reported the same tests (373,
4,401 assertions) and the same mutants with one timeout fewer (1,170
mutants: 1,126 killed, 4 timed out, 40 escaped; MSI 96.58 %).

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass, no warning, notice, deprecation or risky test | 373 tests: unit 338, integration 8 (files, a socket collector, child processes for standard output and locks), conformance 27 | pass |
| Conformance | `composer test-conformance` | all pass | 27 tests: `ArfaConformanceTest` 24 (22 rules and 2 documentation checks, §3), `CodeBlockRegistryTest` 3 | pass |
| PHPStan | `composer phpstan` | level max on `src` and `tests`, strict and PHPUnit rules, cognitive complexity ≤ 15 | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors, no suppression; `#[\Override]` required | pass |
| Coding standard | `composer cs-check` | PER-CS (E-045, E-046) | 0 of 90 files to fix | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 (§13) | 217 methods; no accepted breach (empty baseline) | pass |
| Mutation | `composer mutation` | MSI ≥ 80 and covered-code MSI ≥ 80 (§19.4) | 1,170 mutants: 1,125 killed, 5 timed out, 40 escaped; MSI 96.58 %, covered-code MSI 96.58 %; mutation code coverage 100 % (§7) | pass |
| Security | `composer security` | valid manifest and lock, no advisory, no secret | manifest and lock valid; no advisories in the runtime lock or in `.kcode/composer.lock`; secret scan 0 findings (self-test ok) | pass |

Line coverage of `src` by the unit and integration suites is 98.38 % (728
of 740 statements; PCOV, `phpunit --coverage-clover`); §29.1 sets no
coverage budget, mutation testing is the gate (§7). The 12 statements
left are `StdoutSink`, which writes to the test process's own standard
output and error and is therefore exercised in child processes
(`Integration\StdoutSinkTest`), where coverage is not collected.

`composer sbom` writes a CycloneDX 1.5 document with 3 runtime components
(kariricode/contract 2.12.1, kariricode/exception 2.0.2, psr/log 3.0.2).

## 2. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV, ext-mbstring |
| Toolchain | KaririCode Devkit 1.2.2 with the root configs (ADR-003): PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2 and phpstan-phpunit 2.1.4, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5, tomasvotruba/cognitive-complexity 1.2.0 |
| Lock | `composer.lock` resolved from Packagist with a clean Composer home; no path repository |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` LOG 2900–2999 |
| `provide` | `psr/log-implementation` 3.0.0 |
| Error codes | `LogCode`, 17 codes in 2901–2990, prefix LOG; the installed kariricode/exception 2.0.3, the lowest version allowed, lists the block as claimed, with its codes (§8) |

## 3. Conformance Rules (§29.2)

`tests/Conformance/ArfaConformanceTest.php`; all 24 pass.

| Rule | Reference |
|---|---|
| Every source file is strict and declares exactly one named type | §25, PSR-4 |
| Docblocks meet the five comment criteria (C1 summary; Preconditions, Thread-safety, Side effects, Example, References) | §17 |
| Section markers are 72 columns wide (sources and tests) | §25 |
| Concrete classes are final | §5 |
| Values (`ValueObject/`) are final readonly | §5.2 |
| Readonly classes declare no property hooks, nor `readonly` again inside | E-040 |
| Class constants are typed | §25 |
| Inheritance inside the package is at most two levels deep | §18 |
| No type keeps mutable static state | §5 |
| Names and methods avoid the forbidden patterns (Interface suffix, Manager/Helper/Util, toArray/fromArray/jsonSerialize, magic accessors) | §18, E-001 |
| Public methods are not bare getters (no parameter) or setters (one parameter) | §18 |
| Regular expressions anchor the end with `\z`, never `$` | §24 |
| Call sites with three or more arguments name them (the printf family and calls of a callable the application supplies are exempt) | §30 |
| Contracts are interfaces | §5, §31 |
| Enums are pure unless an external contract reads the value (`LogCode`), with the justification written down | E-003 |
| Every directory is a namespace segment | PSR-4 |
| Error codes are unique and inside the reserved block | §8 |
| Exceptions are built only by their named constructors; nothing throws an uncoded exception | §8 |
| Every concrete exception belongs to exactly one contract family and implements the package marker; each extends a kariricode/exception base, except `InvalidLevelException`, which extends the `Psr\Log\InvalidArgumentException` PSR-3 asks for and carries its code through `CarriesErrorCode` (the one accepted deviation, ADR-004) | §8.4 |
| `composer.json` declares the ARFA, ASVS and Spec versions and the code range, provides `psr/log-implementation`; runtime dependencies are PHP and its extensions, PSR interfaces, kariricode/contract and kariricode/exception | §29.3 G4, E-044, §31 |
| `composer.json` exposes the eight quality gates | §29.1 |
| Supply chain is pinned: lock committed, CI actions by commit SHA | §32 |

Two further tests check the documentation: 7 ADRs with the seven
canonical sections, this record's status line, the SECURITY.md sections
and the CHANGELOG headings; and that the README, SECURITY.md,
CONTRIBUTING.md, UPGRADE.md, the ADRs, the SPEC, this record and the
sources cite Spec V4.3.3. CHANGELOG.md keeps the record of the tarball's
own review.

`CodeBlockRegistryTest` checks that `LogCode` is a valid code table,
that the installed CODE-BLOCKS.md leaves 2900–2999 and the prefix LOG to
this package (and, where it lists the block, that the row matches), and
the documented sub-ranges.

## 4. Error Model (§8)

Every exception implements the marker `LoggingException`, which declares
`$errorCode` (ADR-004): `InvalidLevelException` (Validation and
`Psr\Log\InvalidArgumentException`; 2901–2903), `ConfigurationException`
(Configuration; 2910–2912, 2920–2923, 2990), `InvalidTraceContextException`
(Validation; 2930, 2931) and `DeliveryException` (Runtime; 2940–2943,
handed to the failure callback and never thrown at the caller, ADR-002).
`getCode()` is the `LogCode` number; messages start with `[LOG_<code>]`,
quote channel names, types and levels, and never repeat entry data.

## 5. Security Controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---|---|
| No value can end a record or forge the next one, in any format | `EscaperTest`, `LineFormatterTest::testAMessageCannotEndTheLineOrForgeTheNext`, `LogfmtFormatterTest::testALineBreakInAValueCannotStartAForgedRecord`, `JsonFormatterTest::testValuesThatCouldBreakTheLineStayInside`, `FullPipelineTest::testALineBreakInAMessageStaysInsideItsRecord` |
| Context cannot replace record fields | `LogfmtFormatterTest::testContextCannotReplaceTheRecordFields` |
| Channel names cannot break a record | `ChannelLoggerTest::testRejectsNamesThatCouldBreakALogLine` |
| Secrets are redacted by key and by property | `SanitizationProcessorTest`, `ContextNormalizerTest::testObjectsShowTheirPublicPropertiesAndHideSensitiveOnes` |
| Logging never fails the caller; lost entries are reported | `ChannelLoggerTest` (processor, sampler, handler and callback failures) |
| Failure messages carry no entry data | `ExceptionTest::testDeliveryFailuresAreRuntimeAndKeepWhatWasThrown` |
| Rotation deletes only its own files | `RotatingFileHandlerTest::testDeletesOnlyFilesItWrites`, `testTheOldestFilesGoFirstWhatEverTheirNamesSortLike` |
| Configuration never names a class to instantiate | `ConfiguratorBridgeTest::testUnknownNamesAreReported`, `testAFactoryMustReturnAProcessor` |
| Writes are complete or reported; files are locked while written | `StreamSinkTest::testStreamWriterCompletesPartialWrites`, `testAWriteWaitsForAnotherProcessHoldingTheLock` |
| No secrets committed | `kcode secret:scan` and its self-test |

SECURITY.md keeps the threat model, the residual risks and the
supply-chain controls.

## 6. Judgment Calls

| Topic | Decision | Reason |
|---|---|---|
| Base | the 4.0 tarball, as 4.0.0, over the published 1.2.0 | 1.x required composer/composer at run time, carried Slack, cURL and encryption code, and failed every gate; nothing in the ecosystem used its API (ADR-001) |
| Version | 4.0.0 | a major over the published 1.2.0; the tarball's own number |
| Entry type | one final readonly value; the tarball's interface removed | two types for one record, and the interface needed getters (§18) |
| Failures | never thrown; reported to `onFailure` | ADR-002; PSR-3's unknown level is the one exception |
| PSR-3 exception | `InvalidLevelException` extends `Psr\Log\InvalidArgumentException` | PSR-3 requires it; code carried by `CarriesErrorCode` (ADR-004) |
| Code block | 2900–2999, the lowest free block | registry rule 3 |
| Escaping | every text field, every format | CWE-117; bidi controls too (ADR-005) |
| Redaction | key endings without case or separators; short names whole | catches common spellings, spares "token_count" and "org" (ADR-006) |
| Removed | `AsyncBridge`, `Logged`, the unused enums and exceptions, `Logger::create()`, `bubble`, `allowInlineLineBreaks` | nothing read them, a name promised what the code did not do, or §13 (CHANGELOG) |
| Bridges | on the contract's `ConfigProvider` and `Processor\Pipeline`; processors by name | Spec §31; configuration never instantiates classes (ADR-007) |
| §30 and callables | calls of a callable the application supplies are exempt | the package cannot know their parameter names |
| PER-CS 3.1 | checked with `@PER-CS3.0` | PHP-CS-Fixer 3.95 implements 3.0 (E-046) |

## 7. Mutation Testing

Infection 0.35.5 with `infection.json5`: every default mutator on `src`,
the unit and integration suites, only the test cases that cover each
mutant, a 5 s time-out.

| Run | Since the previous run | Mutants | Escaped | MSI | Covered-code MSI |
|---|---|---|---|---|---|
| 1 | first measurement, after the rework | 1,178 | 91 | 92.27 % | 92.27 % |
| 2 | tests of defaults, boundaries, sort order and depth limits; `MemoryProcessor::readable()` public; dead casts and branches removed | 1,170 | 43 | 96.32 % | 96.32 % |
| 3 | a stream double that returns partial writes; flush before any write | 1,170 | 40 | 96.58 % | 96.58 % |

Run 3 is this record's: 1,125 killed, 5 timed out (loops of
`StreamWriter` that a mutant makes endless, and the zero-ID retry of
`TraceContext`), 40 escaped; every mutant is covered by a test. The
escaped mutants, by kind:

| Where | Escaped | What they change, and why no test sees it |
|---|---|---|
| `Sink/StreamSink.php` | 7 | five change the lock calls (`&&` to `||`, negations, the unlock removed): Infection runs the tests through its include interceptor, which turns every `flock()` into a shared lock, so locking cannot be observed there; `testTheLockIsReleasedAfterEachWrite` and `testAWriteWaitsForAnotherProcessHoldingTheLock` fail on each of them when run outside Infection. Two remove `fflush()`, a no-op for plain files, which PHP does not buffer |
| `Sink/SocketSink.php` | 7 | the persistence default and the `pfsockopen`/`fsockopen` swap (both connect), the write timeout (a write blocks only when the peer's buffer is full), `fflush()` (no buffer) |
| `Sampler/AdaptiveSampler.php` | 8 | `>=` to `>` and `<=` to `<` at a rate of exactly 1.0 or a volume of exactly the target (same result), the `(int)` and `(float)` casts (PHP converts the same way), `++` to `--` on the stride counter (the remainder pattern is the same), and the real clock's divisor (only with `hrtime()`, which tests replace) — equivalent |
| `Sampler/RateSampler.php` | 3 | `>=` 1.0, `>` 0.0 and `<` on the draw: same result at 1.0 and 0.0, and a draw equal to the rate has probability zero — equivalent |
| `Processor/MemoryProcessor.php` | 3 | the `(float)` and `(string)` casts and `break` to `continue` once the value is below 1,024 (no further division happens) — equivalent |
| `Handler/RotatingFileHandler.php` | 2 | the old sink's `close()` removed: the file is still written whole, only a descriptor leaks |
| `Integration/ConfiguratorBridge.php` | 2 | `stderr` built as standard output (observable only in a child process, which Infection does not instrument) and the socket port default 0 → 1 (both valid without a server) |
| `Processor/HostProcessor.php` | 2 | the fallback process ID when `getmypid()` fails, which it does not on supported systems |
| `ValueObject/TraceContext.php` | 2 | the retry of an all-zero random ID (probability 2⁻⁶⁴) |
| `Sink/StdoutSink.php` | 1 | the `useStderr` default (child processes only) |
| `Formatter/ContextNormalizer.php` | 1 | the visiting mark `true` to `false` (`isset()` sees both) — equivalent |
| `ValueObject/HandlerMetrics.php`, `ValueObject/LogEntry.php` | 2 | a `(float)` and a `(string)` cast PHP applies anyway — equivalent |

## 8. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | G3: independent review for P0 findings | a second reviewer signs off |
| 2 | Closed 2026-12-06: kariricode/exception 2.0.3 lists LOG 2900–2999 as claimed, with its codes; `composer.json` requires ^2.0.3, the lock holds 2.0.3, and `CodeBlockRegistryTest` requires the claim (the runs cited above used 2.0.2) | closed |
| 3 | Size-based rotation (1.x had `SizeBasedRotator`) is not offered; rotation is by date | an ADR adds it, or deployments use logrotate |
| 4 | Escaped mutants (§7) | each is killed by a test or stays documented as equivalent or unobservable |
