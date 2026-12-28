# QD-V4110-COMPLIANCE: kariricode/configurator

Quality record of version 7.1.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`ae952db30`](https://github.com/KaririCode-PHP/configurator/commit/ae952db3023b44f964dec4ae124b748ca145bbf9),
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
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 107 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 342 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 59 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | configurator-build: 5,591,851 opcache (+0.43%), 4,171,684 jit (+0.26%); configurator-read: 3,699,829 opcache (-0.14%), 2,483,382 jit (-0.22%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 757 tests, 7,574 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 98.95% (1,693 of 1,711), domain 98.74% (1,095 of 1,109); branches: 92.00% (1,634 of 1,776), domain 91.02% (1,206 of 1,325) (a lower bound: 3 property tests with thousands of iterations left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 94%, 2,509 mutants, 133 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 71 tests, 6,104 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 117 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 61 run, 4 illustrative | pass |

## Reproduction

[CI run 52389843358](https://github.com/KaririCode-PHP/configurator/actions/runs/52389843358) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.29, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`ae952db3023b44f964dec4ae124b748ca145bbf9`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | Earlier reviews read the README, SECURITY.md, the changelog and the specification of the component against the code, and their corrections are in place. This review read every change since then and the whole 7.1.0 section; the version, the supported versions and the required kariricode/exception ^3.0 agree. It had these texts corrected: who has to change code for Exception 3, how long a YAML collection over many lines takes to load, the version in the title of the specification, and two version names in the quality record of an earlier revision. |
| G3: a manual review for P0 issues | Accepted, no P0 | Earlier reviews found no critical defect and tried under PHP-FPM 8.4.21, with about 15,500 header combinations, how HTTP_* names are read: no value chosen by a client was returned. No code under src/ has changed since then. This review found no use of the exception classes that Exception 3.0 replaced, and ran 61 tests of the exceptions and the environment resolver with Exception 3.0.1: all passed. |
| G4: the declared levels have evidence | Accepted | Earlier reviews checked the requirement map for ASVS 5.0 level 2 and the evidence for ARFA 1.3 level 1 against code and tests; the map has not changed since. Two rows of the threat model were made more exact: the one on environment variables says what the PHP-FPM probe showed, and the one on crafted files says how the time to read a YAML collection grows, as measured in this review. The 71 conformance tests pass on this revision. |

The decision covers the commits after that revision as well: they add 8 corrections of documents in the reviewer's own words and this record,
and change nothing else.

The header probes ran under PHP-FPM 8.4.21 only; PHP 8.5, plain CGI and Windows were not tried by hand, and this review did not repeat the complete test suite. Where filter.default is not unsafe_raw, a .env value whose name starts with HTTP_ counts as undefined while a request header of the same name is present, and a header that repeats the exact value of the process can make that value come back in its filtered form; avoid such names, as the README says. PHP also fills some names without that prefix from the request, such as CONTENT_TYPE, and they have no rule of their own. A YAML collection in brackets over 400 lines took 0.2 to 1.5 seconds to load, about twice the time of 7.0.1: write a long list with one dash per line until the open issue is solved.
