# QD-V4110-COMPLIANCE: kariricode/logging

Quality record of version 5.3.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`a3000f05b`](https://github.com/KaririCode-PHP/logging/commit/a3000f05b8b53d52a23c7537e8b045b4fa7dd4cf),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 99 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 273 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 60 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | logging-log: 105,660,729 opcache (-6.79%), 88,272,219 jit (-3.53%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 503 tests, 5,351 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 98.58% (969 of 983), domain 97.91% (655 of 669); branches: 95.77% (1,020 of 1,065), domain 95.11% (817 of 859) (a lower bound: 1 test that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 96%, 1,454 mutants, 51 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 38 tests, 3,866 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 161 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 54 run, 3 illustrative | pass |

## Reproduction

[CI run 52395504117](https://github.com/KaririCode-PHP/logging/actions/runs/52395504117) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`a3000f05b8b53d52a23c7537e8b045b4fa7dd4cf`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | Earlier reviews read the README, SECURITY.md, SPEC-001, the docblocks and the changelog against the code, and their corrections are in place. This review read every change since then, the whole README and the whole 5.3.0 section of the changelog: the version, the supported versions and the required kariricode/exception ^3.0 agree in all documents, and the sentence on kariricode/configurator 7.1 is true. It had the version of kariricode/observability corrected, because Composer cannot install 6.0 to 7.0 of it with this release, and one entry of the changelog shortened. |
| G3: a manual review for P0 issues | Accepted, no P0 | Earlier reviews tested the limits on large and self-referring contexts with 3,000 random graphs of arrays, references and objects and found no critical defect. No file under src/ has changed since then. This review found no use of the exception classes that Exception 3.0 replaced, ran the 45 exception tests and the 6 tests of the way through kariricode/configurator with Exception 3.0.1 and Configurator 7.1.0, ran the README example together with kariricode/observability, and wrote large maps under long, nested and colliding keys in the three formats: no line was longer than 10 MB and none took more than 32 MB of memory. |
| G4: the declared levels have evidence | Accepted | An earlier review checked the ASVS 5.0 level 2 table of SECURITY.md against the code and the tests it names; neither the table nor the code has changed since. This review ran the 38 conformance tests, which cover the ARFA 1.3 level 1 rules and the declarations in composer.json: all passed. |

The decision covers the commits after that revision as well: they add 3 corrections of documents in the reviewer's own words and this record,
and change nothing else.

This review did not run the complete test suite, mutation testing or the performance measurements; the quality gates measure those. An application that also uses kariricode/configurator or kariricode/observability has to update them to 7.1 or later together with this release. An entry that BufferedHandler holds keeps the application's objects and references, so a change made before the write is written without a second redaction; the README lists this limit. Redaction works by key name and by attribute, so a secret inside a message or under an unrelated name is not found.
