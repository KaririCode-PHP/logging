# QD-V4120-COMPLIANCE: kariricode/logging

Quality record of version 5.4.0 against KaririCode Specification 4.12.0 (§29.4).
The gates ran on 2026-12-31 on revision [`bf049621b`](https://github.com/KaririCode-PHP/logging/commit/bf049621baef6d40193fa51705af99ff9b314f53),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and correct seven passages of the README, the changelog and
ADR-011. They change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.12.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, is decided from the receipt of the exact commit of the release (§24.7), so its
result cannot be in this file: the GitHub release publishes the receipt and the SHA-256 of its `SHA256SUMS`.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 108 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 284 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 63 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | logging-log: 106,370,625 opcache (-6.16%), 88,672,107 jit (-3.09%) instructions per steady pass, with PHP 8.4.28 | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 573 tests, 8,051 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 98.84% (1,023 of 1,035), domain 98.34% (709 of 721); branches: 96.18% (1,109 of 1,153), domain 95.65% (902 of 943), and at least 91.35% in each directory of `src/` (a [lower bound](#reproduction)) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 96%, 1,553 mutants, 51 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 38 tests, 4,033 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 196 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning: DevKit 1.15.0 checks against 4.11.0, and neither 4.11.1 nor 4.12.0 changed a check | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 54 run, 3 illustrative | pass |

The PHP 8.4.28 of the instruction counts is not the build of the baseline. On it, 5.3.0 counts 106,871,931 opcache
and 89,094,575 jit, 1.1% and 0.9% more than [its record](QD-V4110-COMPLIANCE.md) says. Against these two numbers,
5.4.0 counts 0.5% less in both modes. The lane has no buffer, so it does not count the copy that `BufferedHandler`
makes ([ADR-011](../adr/ADR-011-a-buffer-holds-data-not-objects.md)).

## Reproduction

[CI run 53007706538](https://github.com/KaririCode-PHP/logging/actions/runs/53007706538) ran every check above except coverage and the instruction counts,
which CI does not repeat. Its second job ran the same 573 tests with PHP 8.5.14 and the lowest dependencies, and all pass.

Line coverage ran on the same files with PHP 8.4.29: `kcode test --coverage` with PCOV 1.0.12.

The branches were counted again on 2026-12-31, on revision `db881a889`, which has the same source and tests, with PHP
8.4.27 and Xdebug 3.4.5. All 573 tests ran, each test file in a process of its own, with OPcache on for the command
line and its optimizer off, so that every process compiles a file alike
([ADR-051 of DevKit](https://github.com/KaririCode-PHP/devkit/blob/main/docs/adr/ADR-051-branches-counted-in-parts.md)).
The first count had OPcache off and joined seven processes. Some branches had two numbers there and counted twice, 1,167
instead of 1,153, and 21 cases were left out. Its 95.80% is replaced.

The count is a lower bound. PHP 8.4 adds 25 branches that no test can take, each for a namespaced twin of a native
function, and Xdebug does not report what a method takes when it runs through a first-class callable. Of the other 19
branches not taken, 14 are in `StdoutSink`, which the tests run in another process.

Xdebug was built with a table of 262,144 slots instead of 2,048 (`visited_branches` in `code_coverage.c`), which changes
the time and not the branches. The published 3.4.5 gives the same result for the 33 of the 36 test files that it ends
within four minutes. [`branch-coverage-db881a889.tar.xz`](evidence/branch-coverage-db881a889.tar.xz) holds the result of
each test file, `report.json` and the script. Its SHA-256 is
`a92f103b497b8787c6cdbe0d4c2dcb17de9a290866545cd64885ae78ee290a77`.

The instruction counts of both versions ran with Valgrind 3.22.0 and PHP 8.4.28, built from the tag `php-8.4.28`
of php-src with GCC 13.3.0.

## Not automated

An independent reviewer decided these gates on 2026-12-31, on revision
`bf049621baef6d40193fa51705af99ff9b314f53`, for every change since 5.3.0. The reviewer is an AI agent (Claude)
that wrote none of the code. It refused G2 and G3 on two earlier revisions of this version, `6fbe81c` and
`7224112`, and some sentences of the documents are in its words.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted with the reviewer's text | The review read every change since 5.3.0, the whole README, the 5.4.0 changelog section, SECURITY.md, SPEC-001, ADR-011 and the docblocks of the twelve changed files under `src/`, and compared their statements with runs of 5.2.0, 5.3.0 and 5.4.0. The 54 examples run, and the numbers in the documents are true. It had corrected how long a flush can wait for a collector that does not answer, which losses a wrapping handler hides, what `onFailure` gets, what a buffer counts, and how a long text of an object is counted and cut. |
| G3: a manual review for P0 issues | Accepted, no P0 | 5.3.0 wrote a value that was set after the log call in 3,789 of 5,400 generated records, 3,279 of them under a sensitive name, and 5.4.0 wrote none. 31,500 held records in three formats equal those of a handler that writes at once, except for the markers and placeholders that ADR-011 names. 116,449 entries through random wrappers and failures were each written or reported exactly once. By Reflection, the public API is the one of 5.3.0. The requests that ended a process with 128 MB on the two earlier revisions are answered with at most 16 MB and every record written. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 2 agree in composer.json, README, SPEC-001, SECURITY.md and CONTRIBUTING.md. The 34 test methods and 5 test classes that SECURITY.md names exist and pass on PHP 8.4.29 and 8.5.14, and the review read the 34 methods. The evidence that is new in 5.4.0 fails when the behaviour is taken out. |

The decision covers the commits after that revision as well. They put seven passages into the reviewer's own
words, the last of them on the fields that 5.3.0 wrote in clear, which the reviewer checked in 36,000 generated
records, and add this record. They change nothing else.

Three points stay open. One entry with about 2,240 references to a text of 8 MB ends a process with 128 MB, where a
handler that writes at once reaches about 2,860: the copy is one more form of what the formatter builds anyway. An
exception counts at each place that refers to it, so a context with thousands of references to one exception with
hundreds of frames holds the log call for seconds. A buffer does not count the arrays and objects that an exception
holds. The reviewer read the mutation result and the audit of the locks in the CI run, and did not measure the
branches or run anything on Windows.
