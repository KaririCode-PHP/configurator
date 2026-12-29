# QD-V4111-COMPLIANCE: kariricode/configurator

Quality record of version 7.1.1 against KaririCode Specification 4.11.1 (§29.4).
The gates ran on 2026-12-29 on revision [`acdb30861`](https://github.com/KaririCode-PHP/configurator/commit/acdb308613f200adb8a713ce9642832c02371512),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 107 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 342 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 59 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | configurator-build: 5,591,851 opcache (+0.43%), 4,171,684 jit (+0.26%); configurator-read: 3,699,829 opcache (-0.14%), 2,483,382 jit (-0.22%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 758 tests, 7,576 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 98.95% (1,693 of 1,711), domain 98.74% (1,095 of 1,109); branches: 92.72% (1,631 of 1,759), domain 91.60% (1,200 of 1,310) (a lower bound: 3 tests that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 94%, 2,509 mutants, 133 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 71 tests, 6,104 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 117 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 61 run, 4 illustrative | pass |

The one warning of `kcode spec:check` says that this DevKit carries the rules of Specification 4.11.0. Version 4.11.1
changes no rule for this library: it adds the transition to Contract 3.0 (§32.4) and says how that package proves that
mutation does not apply to it.

## Reproduction

[CI run 52594476884](https://github.com/KaririCode-PHP/configurator/actions/runs/52594476884) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.29, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-29, on revision
`acdb308613f200adb8a713ce9642832c02371512`. The reviewer is an AI agent (Claude) that wrote
none of the changes, apart from the wording of the corrections it asked for. Another such agent had
reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | The four exceptions that the README names under Compatibility were run on 7.0.1 and on this commit. Three are true as written; the fourth, on file: values, holds for a file that cannot be opened and not for a read that fails later. The changelog said that the fault in encrypt() needs 127 texts, which is no safe bound. The decision holds with the corrected sentences that this review handed in. |
| G3: a manual review for P0 issues | Accepted, no P0 | The one changed line was read. The script of its new test fails on 7.1.0 and passes on this commit, on PHP 8.4.21 with the tracing JIT, and so do processes that share the OPcache. The YAML, TOML and INI loaders, which hold the other calls that pass a result variable by name, gave the same results with and without the JIT, 600 calls each after three kinds of warm-up. |
| G4: the declared levels have evidence | Accepted | The change adds no type, no dependency and no state, so ARFA level 1 and ASVS level 2 still fit. The rows on encryption (V11.2.3, V11.3.2, V11.3.3 and V11.5.1) match the code, and SECURITY.md describes the two committed locks as they are. |

The decision covers the commits after that revision as well: they add 4 corrections of documents in the reviewer's own words and this record,
and change nothing else.

The review ran on PHP 8.4.21 for Linux, in single processes and in processes that share the OPcache, as the workers of a PHP-FPM pool do; PHP-FPM itself was not started. It did not repeat the whole test suite, the mutation tests or the benchmarks. Of the affected releases, 4.2.0, 6.0.0 and 7.1.0 were run; the others hold the same line. One point stays open and is older than this release: when the read of a file: value fails after the file was opened, the value is what was read until then, such as an empty string, and the library reports nothing.
