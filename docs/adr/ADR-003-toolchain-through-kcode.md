# ADR-003: Quality Gates through KaririCode Devkit, with the Root Configs

## Status

Accepted; amended 2026-12-02 (KaririCode Devkit 1.3.1) — V4.0.0

## Date

2026-11-28

## Context

The 4.0 tarball did not install: it required `kariricode/contract` ^4.0,
a line that was never published (the contract is at 2.x), and imported
`Psr\Log` without requiring `psr/log`. It shipped a PHPUnit config with
two suites and a `require-dev` of PHPUnit, PHPStan, PHP-CS-Fixer and
PHP_CodeSniffer, no lock, no Psalm, mutation or security config. The
published 1.x line had moved to kcode for its CI, which was red: PHPStan
317 reports, Psalm 176, 81 of 140 files off the coding standard, 2
errors and 2 failures among 278 tests, 11 advisories from
composer/composer and Symfony packages it required at run time.

KaririCode Specification V4.3.3 §29.1 names eight gates: the tests, the
conformance suite, PHPStan at level max, Psalm at error level 1, PER
Coding Style, the §13 complexity budgets, mutation testing with MSI ≥
80, and security. The ecosystem runs them through KaririCode Devkit with
the configs a component commits (`'root_configs' => true`).

### Prior Art

- KaririCode Devkit 1.2.2 (`kcode init`, `kcode test`, `kcode run`).
- kariricode/service-client ADR-005 and kariricode/configurator ADR-009:
  the same move, with the shared `tools/complexity.php`, `tools/sbom.php`
  and secret scan.

## Decision

| Item | Before (4.0 tarball) | Now |
|---|---|---|
| Runtime | `kariricode/contract` ^4.0, unpublished and unused; `psr/log` imported, not required | `psr/log` ^3.0, `kariricode/contract` ^2.11 (exception families, `ConfigProvider`, `Processor\Pipeline`), `kariricode/exception` ^2.0.2, ext-mbstring |
| Tools | `require-dev` | `devkit.php`: PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2, phpstan-phpunit 2.1.4 and tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5 |
| `composer.lock` | none | committed, resolved from Packagist with a clean Composer home; `export-ignore` |
| Suites | unit, integration | unit, integration (files, sockets and child processes) and conformance; warnings, notices, deprecations and risky tests fail |
| Static analysis | PHPStan level 9 by script | PHPStan level max on `src` and `tests` with the strict, PHPUnit and cognitive rules; Psalm level 1 on `src`, no baseline, no suppression, `#[\Override]` required |
| Style, complexity | PHP-CS-Fixer by script | PER-CS 3.0 (E-046); `kcode complexity` with an empty baseline |
| Mutation, security | none | `composer mutation` (MSI ≥ 80, covered MSI ≥ 80); `composer security`: validation, audit of both locks, secret scan |
| CI | none | the gates on PHP 8.4 with pcov, kcode pinned by version and SHA-256, actions by commit SHA; the suites on PHP 8.5 with the lowest versions the constraints allow |
| `extra` | none | `kariricode`: `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` LOG 2900–2999 (ADR-004); `branch-alias` `4.x-dev` |

The first measurement of the tarball's code with these configs found 215
tests with 7 errors and 2 failures, 128 PHPStan reports (22 in `src`),
151 Psalm errors, 30 of 87 files off PER-CS 3.0 and 5 breaches of §13.
The rework removes them rather than baselining them.

The conformance suite accepts one deviation from the family rule:
`InvalidLevelException` extends the `Psr\Log\InvalidArgumentException`
PSR-3 asks for and carries its code through `CarriesErrorCode`
(ADR-004).

Amended 2026-12-02: the complexity check, the secret scan and the SBOM
run from KaririCode Devkit 1.3.1 (`kcode complexity`, `kcode secret:scan`,
`kcode sbom`), which ships them since 1.3.0. The copies in `tools/` are
gone, `tools/complexity-baseline.json` lists the accepted breaches, CI
pins kcode 1.3.1 by version and SHA-256, and the tool versions pinned in
`devkit.php` do not change.

## Consequences

### Positive

- The package installs and runs the same gates, commands and versions as
  the other components; both locks are audited, and composer/composer
  and the Symfony packages leave the dependency tree.

### Negative

- `composer install` alone does not bring the tools; contributors
  install kcode once (CONTRIBUTING.md).
- Infection runs the tests through its include interceptor, which turns
  every `flock()` into a shared lock; the locking tests pass in the
  suites but cannot kill locking mutants (QD-V433 §7).

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Wait for a `kariricode/contract` 4.x | nothing plans it; the published 2.x line has every type the package uses |
| Tools in `require-dev` | their dependencies enter the component's lock and audit surface |
| Baseline the findings | each one was a defect or a missing type the rework had to settle anyway |

## References

- KaririCode Specification V4.3.3 §13, §19, §24, §25, §29, §30, §31, §32; errata E-045, E-046.
- KaririCode Devkit 1.3.1: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.1
- kariricode/service-client ADR-005, kariricode/configurator ADR-009.
- ADR-004.
