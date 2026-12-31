# QD-V4120-COMPLIANCE: kariricode/logging

Quality record of version 5.4.0 against KaririCode Specification 4.12.0 (§29.4).
The gates ran on 2026-12-31 on revision [`f4d4705df`](https://github.com/KaririCode-PHP/logging/commit/f4d4705df6bce157e088fd558c98b9b10766be02),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it put two sentences of ADR-011 into the reviewer's words, add these results, and keep the evidence of
a branch count on an earlier revision. They change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.12.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, is decided from the receipt of the exact commit of the release (§24.7), so its
result cannot be in this file: the GitHub release publishes the receipt and the SHA-256 of its `SHA256SUMS`.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 111 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 292 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 64 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | logging-log: 90,897,024 opcache (+0.00%), 72,616,593 jit (+0.01%) instructions per steady pass, with PHP 8.4.28 | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 615 tests, 8,224 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 98.90% (1,080 of 1,092), domain 98.46% (766 of 778); branches: 96.14% (1,172 of 1,219), domain 95.66% (969 of 1,013) (a lower bound: 32 cases that Xdebug follows too slowly left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 96%, 1,640 mutants, 51 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 38 tests, 4,087 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 227 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning: DevKit 1.15.0 checks against 4.11.0, and neither 4.11.1 nor 4.12.0 changed a check | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 54 run, 3 illustrative | pass |

The baseline of the instruction counts was written again for this version, because a log call runs a fifth fewer
instructions than the last one had. On the build of PHP 8.4.28 that counted it, 5.3.0 counts 106,871,931 opcache and
89,094,575 jit: 5.4.0 counts 15% and 18% less. The lane has no buffer, so it does not count the copy that
`BufferedHandler` makes ([ADR-011](../adr/ADR-011-a-buffer-holds-data-not-objects.md)).

Three of the 51 undetected mutants came with the limits on what a client sends. They change no result, so no test can
detect them (§19.4): an array of exactly 10,000 or 10,003 items goes through a cut that takes nothing from it, and the
exception of an entry is read a second time although nothing was left out.

## Reproduction

[CI run 53050393069](https://github.com/KaririCode-PHP/logging/actions/runs/53050393069) ran every check above except coverage and the instruction counts,
which CI does not repeat. Its second job ran the same 615 tests with PHP 8.5.14 and the lowest dependencies, and all pass.

Coverage ran on the same files with PHP 8.4.29: `kcode test --coverage` with PCOV 1.0.12 for lines, and PHPUnit
with `--path-coverage` and Xdebug 3.5.3, OPcache off, for branches. Xdebug ran 583 of the 615 tests in eleven
processes, because a single one takes more than 50 minutes, and php-code-coverage merged the results. Methods
that two processes compiled in different ways count their branches twice, which lowers the percentage.

On revision `db881a889`, the last one before the limits on what a client sends, all 573 tests were also counted in the
way of [ADR-051 of DevKit](https://github.com/KaririCode-PHP/devkit/blob/main/docs/adr/ADR-051-branches-counted-in-parts.md),
which compiles a file alike in every process. That gave 96.18% of the branches (1,109 of 1,153), 95.65% of the domain
(902 of 943) and at least 91.35% in each directory of `src/`, where the method above had given 95.80%. The revision of
this record was not counted in that way. [`branch-coverage-db881a889.tar.xz`](evidence/branch-coverage-db881a889.tar.xz)
holds the result of each test file, `report.json` and the script. Its SHA-256 is
`a92f103b497b8787c6cdbe0d4c2dcb17de9a290866545cd64885ae78ee290a77`. That count ran with PHP 8.4.27 and Xdebug 3.4.5,
built with a table of 262,144 slots instead of 2,048 (`visited_branches` in `code_coverage.c`), which changes the time and
not the branches.

The instruction counts of both versions ran with Valgrind 3.22.0 and PHP 8.4.28, built from the tag `php-8.4.28`
of php-src with GCC 13.3.0.

## Not automated

An independent reviewer decided these gates on 2026-12-31, on revision
`f4d4705df6bce157e088fd558c98b9b10766be02`, for every change since 5.3.0. The reviewer is an AI agent (Claude)
that wrote none of the code. It refused G2 and G3 on `6fbe81c`, `7224112`, `53a479b`, `715356f` and `fdac661`, G2 on
`9472435`, and G4 on `53a479b`. It had accepted `bf04962` and `db881a8`, and withdrew that when it found that a body
of 1.1 MB could still end a process.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted with the reviewer's text | The review read every change since 5.3.0 in the README, SECURITY.md, SPEC-001, the changelog, CONTRIBUTING.md, ADR-001, 002, 005, 006, 007 and 011, and the docblocks of the 18 changed files under `src/`, and compared their statements with runs of 5.3.0 and of this revision. The 54 examples run. Its words correct, among others, what the redaction passes on and why it keeps three items more, in which order to log the body of a request, what a long record does over UDP, how long a flush can wait, which losses a wrapping handler hides, and two sentences of ADR-011 that later commits had overtaken. |
| G3: a manual review for P0 issues | Accepted, no P0 | In 5,400 generated records, 5.3.0 wrote a value that was set after the log call in 3,783, and this revision in none. 31,500 held records in three formats have the data of a handler that writes at once, except for the markers and placeholders that ADR-011 names. In 43,800 records around the limit of 10,000 items, no field is missing without a mark, and every exception is whole. No secret reached a record or a handler in 6,000 entries, and the data of the caller stayed the same in 12,800 log calls. 121,147 entries through random wrappers and failures were each written or reported exactly once. For 57 kinds of input of 4 MB in 32 channels each, a log call takes no more memory than in 5.3.0, and less in 662 of 1,824 cases; the one exception is a message that repeats a short placeholder, whose record is longer now. By Reflection, the public API is the one of 5.3.0. The requests that ended a process with 128 MB in 5.3.0 and on earlier revisions go on, with every record written. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 2 agree in composer.json, README, SPEC-001, SECURITY.md and CONTRIBUTING.md. The 37 test methods and 5 test classes that SECURITY.md names exist and pass on PHP 8.4.29 and 8.5.14. The six that show new behaviour of 5.4.0 fail when that behaviour is taken out. |

The decision covers the commits after that revision as well: two sentences of ADR-011 in the reviewer's own words,
and this record.

Seven points stay open. The figures are for this revision, in a process that has 128 MB:

1. An entry with thousands of references to a text of 8 MB ends the process behind a buffer, from about 2,710
   references in a list of steps or 2,760 in a plain list. 5.3.0 ended at about 2,850 and 2,930. Written at once, the
   steps no longer end it, and a plain list does from about 3,820.
2. Behind a buffer, an exception counts at each place that refers to it. 9,990 references to one with 500 frames take
   0.3 seconds, and 7 seconds when it has 20 causes too. 5.3.0 did not count them.
3. A buffer does not count the arrays and objects that an exception holds. The process ends after 16 entries that hold
   7.9 MB each, as in 5.3.0. The README, SECURITY.md and ADR-011 name it.
4. The texts of a context have no limit together. A log call adds up to 30 times their length. In logfmt, a list with
   4.3 MB of control characters ends the process, as in 5.3.0. JSON and text lines go on with 7.9 MB, where 5.3.0
   ended from 6.9 MB. SECURITY.md names it.
5. The length of a message has no limit. A log call adds 2 to 4 times the length of plain text, and 12 to 14 times that
   of control characters. SECURITY.md names it.
6. A deep and wide value under `exception`, in a body that is the context itself, is read with 10,000 items of its own.
   The most that was found is 65 MB for one log call. A body of 7.1 MB that is made for it ends the process, where 5.3.0
   goes on up to 8.8 MB. SECURITY.md has the order that avoids it.
7. PHP copies the fields of some objects by itself (ADR-006). With 300,000 names, a class with
   `#[AllowDynamicProperties]` adds 55 MB, as in 5.3.0. A `stdClass` that a cast made of an array which the application
   keeps adds 23 MB, where 5.3.0 added 55.

The reviewer read the mutation result and the audit of both locks in the CI run. It did not measure the branches, and
ran nothing on Windows or over IPv6.
