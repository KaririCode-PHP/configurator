# QD-V480-COMPLIANCE: kariricode/configurator

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of pull request #16 at `d47996ea7bdb4ecf17ff418319ff200370a60557`
(2026-12-21), [run 50906388187](https://github.com/KaririCode-PHP/configurator/actions/runs/50906388187), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 7.0.0, released with that code; only
documentation changed after the run.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 99 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 317 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 57 file(s) in 96 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | configurator-read 3,797,378 (opcache) and 2,555,820 (jit) instructions per steady pass, PHP 8.4.28, +0.31% and +0.08% of the 5.1.0 baseline with `opcache.file_update_protection=0`; the read path builds no exception, and the classes per failure load only when one is thrown (local run; ADR-013, ADR-014). Measured before `getInt()` changed, which adds 0.56% to the lane (8,955,334 to 9,005,258, local run on PHP 8.4.11) | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 626 tests, 6245 assertions | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 95%, mutation code coverage 100%, 95 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 10 examples: 6 passed, 0 failed, 4 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` declares one issue handler, for the three virtual properties of `Configuration` that Psalm 6.19 does not model.

The warning of `kcode spec:check` says that kcode 1.9.0 checks against the
4.8.0 manifest it bundles while the component declares 4.8.1, a patch that
changes no rule (E-093). The PER-CS rule set takes its canonical name,
`@PER-CS3x0`, which clears the second warning of the run.

## Reproduction

CI repeats every row above but the instruction counts on each push to `main`
and on each pull request. CI does not install Valgrind: `composer
perf-cachegrind` runs where it is installed, against the baseline in
`tools/quality/devkit-instructions.json` (PHP 8.4.28, OPcache with and
without the JIT; ADR-013).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
