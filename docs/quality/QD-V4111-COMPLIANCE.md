# QD-V4111-COMPLIANCE: kariricode/configurator

Quality record of version 7.2.0 against KaririCode Specification 4.11.1 (§29.4).
The gates ran on 2027-01-02 on revision [`9281c2368`](https://github.com/KaririCode-PHP/configurator/commit/9281c23686cd01b63c288fda031467b998d5d42e),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commit after it adds the version, its date and these results, and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 109 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 351 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 60 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | configurator-build: 5,525,810 opcache (+0.00%), 4,106,914 jit (+0.00%); configurator-read: 3,699,335 opcache (+0.00%), 2,485,382 jit (+0.00%) instructions per steady pass; the change is against 7.1.1, counted on the same machine | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 799 tests, 11,738 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.03% (1,733 of 1,750), domain 98.86% (1,130 of 1,143); branches not counted for this version | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 95%, 2,520 mutants, 120 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 71 tests, 6,181 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 132 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 61 run, 4 illustrative | pass |

The one warning of `kcode spec:check` says that this DevKit carries the rules of Specification 4.11.0. Version 4.11.1
changes no rule for this library: it adds the transition to Contract 3.0 (§32.4) and says how that package proves that
mutation does not apply to it.

## Reproduction

[CI run 53239851792](https://github.com/KaririCode-PHP/configurator/actions/runs/53239851792) ran every check above except coverage and the instruction counts,
which CI does not repeat. Another job ran the same 799 tests with PHP 8.5.14 and the lowest dependencies, and all pass.

Coverage of the lines ran on the same revision with PHP 8.4.29 and PCOV. The domain is `src/Core`.
The instruction counts of 7.1.1 and of this revision ran on one machine, in containers without network, with PHP 8.4.29 and the
Valgrind of Debian.

## Not automated

Two gates wait for a reviewer, and are **open** for 7.2.0:

- **G2, the content:** C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6).
- **G3:** a manual review for P0 issues.

The corrections since 7.1.1 were written or integrated by an AI agent (Claude), which does not review its own work. G4 is met:
`composer.json` declares both levels, and the conformance tests check it. The review of 7.1.1 is in
[its record](https://github.com/KaririCode-PHP/configurator/blob/v7.1.1/docs/quality/QD-V4111-COMPLIANCE.md); it does not cover what changed since.
