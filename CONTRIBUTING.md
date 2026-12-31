# Contributing to KaririCode Logging

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)**
and the **KaririCode Specification V4.12.0**. A pull request is mergeable only
when `composer check` passes.

## Requirements

- PHP 8.4+ with ext-mbstring and Composer 2; `proc_open` and a free local
  port for the tests that run child processes and a socket collector
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`):
  install once the release that `.github/workflows/ci.yml` pins by version and
  SHA-256; pcov or Xdebug for mutation testing

```bash
git clone https://github.com/KaririCode-PHP/logging.git
cd logging
composer install     # the runtime dependencies, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/ (ADR-003)
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed suite
```

## Quality Gates

| Gate | Command | Must report |
|---|---|---|
| Tests | `composer test` (`kcode test --testsuite=unit` for one suite) | OK, no warnings, notices, risky tests or deprecations |
| Conformance | `composer test-conformance` | OK |
| PHPStan, level max, strict and PHPUnit rules, cognitive complexity ≤ 15, `src` and `tests` | `composer phpstan` | `[OK] No errors` |
| Psalm, error level 1 | `composer psalm` | `No errors found!` |
| PER Coding Style | `composer cs-check` (`composer cs-fix` to apply) | 0 files to fix |
| Complexity (§13) | `composer complexity` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; `tools/complexity-baseline.json` may only shrink |
| Mutation testing | `composer mutation` | MSI ≥ 80 and covered MSI ≥ 80 |
| Security | `composer security` | valid manifest and lock, no advisories in either lock, no secrets, fail-closed suite OK |
| Fail-closed suite (§24.2) | `kcode test --group=fail-closed` | OK: each injected fault or hostile input is refused |
| SBOM | `composer sbom` | CycloneDX 1.5 written to `sbom.cdx.json` |

A surviving mutant is either killed with a test or documented as equivalent
in the quality record of the version ([docs/quality](docs/quality)). Mutation runs execute the tests in the repository
root; a mutant that changes a path may leave a file there, so check
`git status` before committing.

## Code Standards

1. `declare(strict_types=1)` in every file; one class, interface, enum or
   trait per file.
2. Concrete classes are `final`; values are `final readonly`.
3. No `toArray()`/`fromArray()`/`jsonSerialize()`, no getters without logic
   (public readonly properties instead), no Manager/Helper/Util names.
4. No global or static mutable state: a long-running worker builds its
   loggers once and serves many requests with them; buffers, counters and
   open streams live in instances.
5. Logging never fails the caller: sinks return false, the channel logger
   catches what handlers, processors and samplers throw and reports it to
   `onFailure` (ADR-002). The one exception a log call throws is the one
   PSR-3 asks for.
6. Every field a formatter writes goes through `Escaper`; no value may end
   a record or forge the next one (ADR-005).
7. Every exception carries a code from block 2900–2999 and implements
   `Exception\LoggingException` (ADR-004); `src` throws no SPL exception.
8. Messages of exceptions name classes, settings and channels, never the
   content of an entry.

### Documentation

- Every type has a docblock with its role, preconditions, thread safety,
  side effects, an example and references (Spec V4.12.0 §17).
- No tautological docs ("Gets the…", "Executes the…", "Represents a…") and
  no `{@inheritDoc}`.

### Testing

- Every behaviour change comes with a test; every bug fix with a regression
  test that fails on the previous code.
- Unit tests isolate one class with the doubles in `tests/Unit/Double`;
  integration tests use real files, sockets and child processes (the
  standard-output sink runs in one); the conformance suite checks the ARFA
  1.3 and Spec rules a tool can check.
- Build exceptions inside a test, not in a data provider, so mutation
  testing attributes their messages to it.

## Architecture Decisions

Read `docs/adr/` before structural changes. New decisions get an ADR named
`ADR-NNN-title.md` with the sections Status, Date, Context (with Prior
Art), Decision, Consequences (Positive, Negative), Alternatives Considered
and References.

## Pull Request Process

1. Branch from `main`.
2. Write the failing test first.
3. Implement, then run `composer check`.
4. Add an entry under `[Unreleased]` in `CHANGELOG.md`.
5. Reference the ADRs and SPEC sections your change touches.
