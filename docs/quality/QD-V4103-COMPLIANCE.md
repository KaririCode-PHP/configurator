# QD-V4103-COMPLIANCE: kariricode/configurator

**Status: INCOMPLETE — not admitted.** Release candidate 7.0.2, review on
2026-12-27. Measured revision: `903629cfd1e512e24bffdc3ca63959b0613230c8`
([PR #24](https://github.com/KaririCode-PHP/configurator/pull/24),
[CI 52110142382](https://github.com/KaririCode-PHP/configurator/actions/runs/52110142382)).
The candidate's release metadata is prepared; no release is asserted by this
record. All applicable gates must be verified again for the revision published
under a signed tag.

**Standards:** current normative Specification 4.10.3; existing package
declaration 4.8.1, ARFA 1.3 level 1, ASVS 5.0 level 2. The signed
DevKit 1.14.0 PHAR has SHA-256
`02abb14ae870e1a0c11c337f031057e48ac8541bba5bc97f5600d2f0f260e86b`.
It bundles Specification 4.10.1. The later E-100 exception transport is
exclusive to the Parser; 4.10.3 changes no normative rule. No claim of new
conformance level is made.

## Gate record (§29.1)

| Check | Command | Budget | Measured result | Status |
|---|---|---|---|---|
| Style | `composer cs-check` | zero fixes | CI passed | PASS |
| PHPStan | `composer phpstan` | level max, zero errors | CI passed | PASS |
| Psalm | `composer psalm` | errorLevel 1, zero errors | CI passed; local serial analysis also passed | PASS |
| Complexity | `composer complexity` | §13 | 333 methods; 0 accepted breaches | PASS |
| Algorithmic cost | `kcode perf:audit` | no unaccepted findings | zero findings | PASS |
| Instruction gate | `kcode perf:cachegrind --json` | 1% per lane | exact lanes below | PASS |
| Unit and conformance tests | `kcode test` and configured suites | all pass | 672 / 7,390 (PHP 8.4); 672 / 7,308 (PHP 8.5 lowest dependencies) tests / assertions | PASS |
| Coverage | `kcode test --coverage` and `kcode run phpunit --coverage-text --path-coverage` | §19.5 line and branch floors | 98.91% lines (1634/1652) at bb44b4b; production source unchanged since measured revision; branch report has not completed | INCOMPLETE (recheck final revision) |
| Mutation | configured Infection command | MSI and covered MSI ≥ 80% | reported covered MSI 95%, 100% mutation code coverage; generated / directly killed / escaped / timeouts / errors: 2410 / 2271 / 108 / 29 / 2 | PASS (review anomalies separately) |
| Specification | `kcode spec:check` | zero failures/incomplete | 7 passed, 1 version warning | PASS |
| Examples | `kcode docs:examples:run` | no failed examples | 6 passed, 4 illustrative skipped | PASS |
| Secret scan and fail-closed | `kcode secret:scan`, `kcode test --group=fail-closed` | zero findings; all security rejection tests pass | CI passed; 20 / 44 tests / assertions | PASS |
| Ordinary dependency audits | configured `composer security` | no advisory | CI passed on both locks | PASS |
| SBOM | `kcode sbom` | zero unresolved requirements | 116 component(s) (2 runtime, 3 development, 113 toolchain), 217 dependency edge(s), 0 unresolved requirement(s) | PASS |
| G6 combined security | `kcode security:scan` | all selected providers complete, zero blocking findings | 4 of 6 complete; 2 isolated Composer reports unavailable | INCOMPLETE |

## Formal performance

Valgrind 3.24.0; PHP 8.4.29; baseline uses the same PHP version.
Uninstrumented steady-pass methodology and the tolerance of 1% remain unchanged.
No benchmark or baseline was updated in this review.

| Lane | Committed baseline | Measured instructions | Change | GC runs |
|---|---:|---:|---:|---|
| configurator-build/opcache | 5,567,748 | 5,328,688 | -4.2937% | 0/0 |
| configurator-build/jit | 4,160,858 | 4,007,302 | -3.6905% | 0/0 |
| configurator-read/opcache | 3,705,157 | 3,579,833 | -3.3824% | 0/0 |
| configurator-read/jit | 2,488,860 | 2,448,880 | -1.6064% | 0/0 |

## Owner-governed G6 (§24)

The maintainer approved the six-provider configuration and the medium blocking
policy under §24.3. Raw owner-configuration digest:
`5b605cab639b7de9241d2e2393bd1e489f827e8a98d97c0a93cd9ecee117d077`; raw policy digest:
`7ea49710bc6e7d638b83fec1c08efb065a69e2e5865c3d37f87d8bfd4528dbf2`. The scan binds the clean candidate revision and source archive
digest `f532a760daf2fa6a39170fc803570c729f2daf5117936973694af0add399e8dc`. Normalized evidence SHA-256:
`da49515c9f5ff9abf33ebadaa89aa8ee5f5c4e1035755377a8fad4bcc5ba903a`.

Gitleaks 8.30.1, OpenGrep 2.2.0 source and configuration checks, and Psalm
6.19.1 taint analysis each completed with zero findings. Psalm ran with
single-CPU affinity to avoid a platform IPC-socket restriction, with the
same pinned provider and configuration. No finding or scope was suppressed.

Both isolated Composer 2.11.4 audits returned no admissible report; a
separate exact-environment diagnostic reproduced cURL error 6, failure
to resolve the official Packagist host. The ordinary CI audits are recorded
separately and cannot replace the mandatory owner-governed reports. The
overall G6 verdict is INCOMPLETE; zero completed-provider findings does not
establish security admission.

## Remaining review

The TypeCastProcessor extraction preserves readFile behavior and instance-local registration, covered by the added negative and override assertions. G5 full disposition and independent G3 remain open.

The CI result does not establish independent review of all C1–C5
documentation criteria (G2) or no P0 across the whole package (G3).
The reported mutation timeouts/errors remain visible, not counted as direct
kills in this record. Record and resolve their disposition, complete any
missing coverage evidence, and rerun the full owner-governed G6 on an
authorized runner that can reach the advisory source. No release or signed
tag should proceed until the applicable gates are satisfied.
