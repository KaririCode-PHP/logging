# QD-V4120-COMPLIANCE: kariricode/logging

Quality record of version 5.4.0 against KaririCode Specification 4.12.0 (§29.4).
The gates ran on 2026-12-31 on revision [`907b81a71`](https://github.com/KaririCode-PHP/logging/commit/907b81a718f4a56ea141606237135569b732ff02),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commit after it adds these results and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.12.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, is decided from the receipt of the exact commit of the release (§24.7), so its
result cannot be in this file: the GitHub release publishes the receipt and the SHA-256 of its `SHA256SUMS`.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 105 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 280 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 62 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | logging-log: 106,358,311 opcache (-6.17%), 88,648,064 jit (-3.12%) instructions per steady pass, with PHP 8.4.28 | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 548 tests, 5,867 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 98.81% (998 of 1,010), domain 98.28% (684 of 696); branches: 95.43% (1,064 of 1,115), domain 94.72% (861 of 909) (a lower bound: 10 cases that Xdebug follows too slowly left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 96%, 1,502 mutants, 51 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 38 tests, 3,983 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 187 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning: DevKit 1.15.0 checks against 4.11.0, and neither 4.11.1 nor 4.12.0 changed a check | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 54 run, 3 illustrative | pass |

The PHP 8.4.28 of the instruction counts is not the build of the baseline. On it, 5.3.0 counts 106,871,931 opcache
and 89,094,575 jit, 1.1% and 0.9% more than [its record](QD-V4110-COMPLIANCE.md) says. Against these two numbers,
5.4.0 counts 0.5% less in both modes. The lane has no buffer, so it does not count the copy that `BufferedHandler`
makes ([ADR-011](../adr/ADR-011-a-buffer-holds-data-not-objects.md)).

## Reproduction

[CI run 52984477221](https://github.com/KaririCode-PHP/logging/actions/runs/52984477221) ran every check above except coverage and the instruction counts,
which CI does not repeat. Its second job ran the same 548 tests with PHP 8.5.14 and the lowest dependencies, and all pass.

Coverage ran on the same files with PHP 8.4.29: `kcode test --coverage` with PCOV 1.0.12 for lines, and PHPUnit
with `--path-coverage` and Xdebug 3.5.3, OPcache off, for branches. Xdebug ran 538 of the 548 tests in six
processes, because a single one takes more than 50 minutes, and php-code-coverage merged the six results. Two methods
that the processes compiled in different ways count their branches twice, which lowers the percentage.

The instruction counts of both versions ran with Valgrind 3.22.0 and PHP 8.4.28, built from the tag `php-8.4.28`
of php-src with GCC 13.3.0.

## Not automated

No reviewer has decided these gates for 5.4.0, so they are open. The decisions in the
[record of 5.3.0](QD-V4110-COMPLIANCE.md) do not cover what changed since.

| Gate | Decision | What changed since 5.3.0 |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Open | ADR-011 is new. The README changed under *Handlers and sinks*, *Limits*, *Conformance* and *Compatibility*, SPEC-001 in five sections, and ADR-001, 002, 005, 006 and 007 by one amendment each. The docblocks of nine files under `src/` are new or changed. |
| G3: a manual review for P0 issues | Open | `EntryCopier` is new, and `BufferedHandler` holds its copies. `ContextReader` is new too: it has the reading of `ContextNormalizer`, which `EntryCopier` now shares, and it writes an array with a class under `__class` like that object. `LogEntry::interpolatedMessage()` writes `NAN` without a cast. |
| G4: the declared levels have evidence | Open | SECURITY.md changed in the threat model, in the row V16.2.5 of the ASVS map and in the supply chain. SPEC-001 now gives the principles of ARFA the numbers of ARFA 1.3. |
