# QD-V4103-COMPLIANCE: kariricode/configurator

**Status: INCOMPLETE — not admitted.** Release candidate 7.0.2 (released as 7.1.0), review on
2026-12-27. Measured revision: `a5320086c30f1c2614315348ade4f5e70fec1ee7`
([PR #24](https://github.com/KaririCode-PHP/configurator/pull/24),
[CI 52111002399](https://github.com/KaririCode-PHP/configurator/actions/runs/52111002399)).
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
| Coverage | `kcode test --coverage` and `kcode run phpunit --coverage-text --path-coverage` | §19.5 line and branch floors | 98.91% lines (1634/1652); 92.25% branches (1559/1690), conservative Xdebug 3.4.5 lower bound over all src, 671 tests/7390 assertions | PASS (measured predecessor) |
| Mutation | configured Infection command | MSI and covered MSI ≥ 80% | reported covered MSI 95%, 100% mutation code coverage; generated / directly killed / escaped / timeouts / errors: 2410 / 2271 / 108 / 29 / 2 | PASS (review anomalies separately) |
| Specification | `kcode spec:check` | zero failures/incomplete | 7 passed, 1 version warning | PASS |
| Examples | `kcode docs:examples:run` | no failed examples | 6 passed, 4 illustrative skipped | PASS |
| Secret scan and fail-closed | `kcode secret:scan`, `kcode test --group=fail-closed` | zero findings; all security rejection tests pass | CI passed; 20 / 44 tests / assertions | PASS |
| Ordinary dependency audits | configured `composer security` | no advisory | CI passed on both locks | PASS |
| SBOM | `kcode sbom` | zero unresolved requirements | 116 component(s) (2 runtime, 3 development, 113 toolchain), 217 dependency edge(s), 0 unresolved requirement(s) | PASS |
| G6 combined security | `kcode security:scan` | all selected providers complete, zero blocking findings | six complete, zero findings; hosted independent verification passed | PASS (measured predecessor) |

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

The maintainer approved all six providers and the medium blocking policy.
Independent [owner-controlled hosted run 52112081411](https://github.com/KaririCode-PHP/devkit/actions/runs/52112081411)
bound the clean consumer revision `a5320086c30f1c2614315348ade4f5e70fec1ee7`
(tree `7e87d8bbacc47f08e52030744c0f94629bd1fa3a`, archive SHA-256
`fcbbf5df160ee07246295b422a4f61a6e1f453bf669427fd1c1f44700e2baf1d`) to owner-control revision
`436c8ef5a44913debd2dbfc268f13c21a4e4b2e1` and manifest SHA-256
`3b5c9e91b0d5ef0c40b803949a73168b44d3c1e60be56438fe5249f59c214ba7`.
The approved relocated configuration's raw SHA-256 is
`b703af954518c72d69eab9cf33c8060a2964c374592fc427b7d09c12248dc71d`;
the raw policy SHA-256 is
`7ea49710bc6e7d638b83fec1c08efb065a69e2e5865c3d37f87d8bfd4528dbf2`.
The downloaded GitHub artifact SHA-256 is
`3b4abc3c6c6fec4ef9aac8b1646a16e62eabe02ae24a0d2e609390968f30abbe`; normalized security evidence SHA-256:
`cd1b1f28d4d5c53c3d9cac16aaf16f68191bcbf9315aaf4c742e112d8d8bd1b7`.

The artifact ZIP digest matches GitHub metadata; all embedded manifest hashes,
consumer source archive and both committed locks plus the provisioned toolchain
lock were independently recomputed. Composer 2.11.4 runtime and toolchain
audits, Gitleaks 8.30.1, OpenGrep 2.2.0 source and configuration, and Psalm
6.19.1 taint each completed with zero findings. Secret scan, secret self-test,
fail-closed (20 / 44 tests / assertions), scan and verification exits were all
zero, and the recomputed decision was `passed: true` with no reasons. No
fallback or scope suppression occurred. This supersedes the earlier local
network-blocked scan for this exact predecessor; the documentation follow-up
requires fresh revision-bound evidence.

## Coverage measurement scope

The regular CI suite passed in full. Authentic Xdebug path instrumentation
on the entire suite did not complete in the allotted local run due to the
resource-intensive `sharedAcyclicTreeCannotExhaustSnapshotResources` test. A second coverage-only run measured
all source files and every other test. Its branch and line ratios are a
conservative lower bound: including the remaining test can only add covered
branches/lines, not reduce the denominator. No production source, coverage
filter, required full-suite test or threshold was changed. No full-suite path
coverage completion is claimed.

## Remaining review

The TypeCastProcessor extraction preserves readFile behavior and instance-local registration, covered by the added negative and override assertions. G5 full disposition and independent G3 remain open.

The CI result does not establish independent review of all C1–C5
documentation criteria (G2) or no P0 across the whole package (G3).
The reported mutation timeouts/errors remain visible, not counted as direct
kills in this record. Record and resolve their disposition, complete any
remaining coverage evidence and rerun the full owner-governed G6 for the
new documentation-bound revision. No release or signed
tag should proceed until the applicable gates are satisfied.

## 7.0.2 successor review

The direct predecessor of this follow-up was
[`baa804493523a16acd3c02c08395f874fc54e1e7`](https://github.com/KaririCode-PHP/configurator/commit/baa804493523a16acd3c02c08395f874fc54e1e7)
(tree `aae7b435aff11f83d36029a00c6363f0634536dd`). Its
[CI 52113409537](https://github.com/KaririCode-PHP/configurator/actions/runs/52113409537)
passed. [Owner-governed G6 run 52117334513](https://github.com/KaririCode-PHP/devkit/actions/runs/52117334513),
artifact `17979112665`, SHA-256
`5682352662c6ec881da1e76aafafd1dba76ccefd48da7b4d484270327e87e726`,
verified that exact revision. This predecessor attestation does not apply to
the successor. CI and owner-governed G6 must bind the successor separately.

**G2 content review.** Reviewed the tagged API surface as configuration
construction and lookup, resolver/loader/processor/validator ports and
implementations, adapters, event records, and configuration failures. C1–C3
distinguish what each does, required fixtures and collaboration constraints,
and file, process, cache or event effects. C5 anchors the decisions to the
Configurator specification, ADRs and applicable PSRs. Only the previous C4
short-form examples were present in the source; this follow-up adds one
executable example to each of the 55 API types. With admitted DevKit 1.14.0,
61 of 65 examples ran successfully; the four separately marked illustrative
examples remain unexecuted. Markdown lint checked 26 documents with no issue;
reference checking checked 20 and found no issue, with one exempt reference.
API snippets use separate processes and disposable data; no live service is
required.

**G3 independent follow-up.** Reviewed the candidate's changed behavior and
the sensitive boundaries touched by the migration: snapshot state rejection,
configuration-loading trust boundary, typed validation, local caster
registration and reload error policy. PHP configuration files are intended to
be trusted code; the isolated closure is not a PHP sandbox. Reject paths do not
silently return partially applied configuration; on reload failure the
documented last known good configuration remains active. The candidate adds
only PHP doc comments, a regression test, and release documentation; exact
token comparison ignoring only comments and whitespace found no executable
change across the 55 source files. No P0 found in reviewed scope. This is
not evidence of an independent audit of every pre-existing production path.

**G5 applicable disposition.** Checked runtime type names and query/setter
return forms; typed lookups require a path and do not expose backing state
through zero-argument accessors. Configuration arrays represent the stated
tree format, not domain entities or DTO serialization. Configurator failures
use the existing exception names, named constructors and fixed messages.
There is no new factory abstraction, writable global/static setting, domain
serialization escape hatch or error suppression. PSR signatures in examples
remain imposed interface names. The existing documented E-077 analyzer
limitations were not expanded. No prohibited pattern was introduced by the
successor; these focused checks do not change an existing rule or exemption.

**Mutation anomalies.** The exact predecessor hosted run reported 2,410
generated, 2,273 direct kills, 108 escapes, two errors and 27 timeouts
(94.32% direct kills; 95% reported covered MSI). These values are not the
local 2,271/11/20 results. The escaped change that removed
`TypeConstraintException` from the composite catch was not equivalent:
the new regression requires every typed violation in validator order. A
temporary isolated control with that catch arm removed fails (exit 2);
the unmodified production code passes. No equivalent classification or
direct kill is assigned to other anomalies without a reproducing trace.
The full fresh mutation result remains gated by successor CI.


## Exact predecessor evidence and final follow-up

The inspected predecessor `3c8ecadd48ea61a32dd4ba433d5cb41a7ee6a4a0`
(tree `6c9fbcb07364d5b83460e6a10275e1252b2fdc2b`, source archive SHA-256
`df4e33a50e3687f94230e21c1806bdd409bdff48580ce3ff4fb7867e44739d21`)
passed [CI 52125139850](https://github.com/KaririCode-PHP/configurator/actions/runs/52125139850),
including PHP 8.4 (673 tests / 7,393 assertions), PHP 8.5 lowest dependencies
(673 / 7,311), and dependency review. 61 of 65 documentation examples ran
and passed; four illustrative examples were not run. The ordinary fail-closed
suite passed 20 tests / 44 assertions. The hosted mutation report generated
2,410 mutants: 2,274 direct test kills, 107 escaped, two errors, 27 timeouts;
strict direct kill rate 94.36%, covered MSI 95.56% and mutation coverage 100%.
One prior composite-validator escape is now killed; the unclassified remaining
anomalies are recorded, not represented as verified equivalent mutants.

The predecessor also passed the independently verified
[owner-governed G6 run 52214142091](https://github.com/KaririCode-PHP/devkit/actions/runs/52214142091),
[artifact 18017871962](https://github.com/KaririCode-PHP/devkit/actions/runs/52214142091/artifacts/18017871962),
GitHub-reported artifact digest
`908dca0aec44b8e5d55c73264f4832793085af0d0965ce762ef786d43b5ee9f4`
(raw ZIP digest not independently recomputed in this review; extracted
artifact's SHA256SUMS and receipt independently verified). Evidence SHA-256
`eef90d0bfb5a46b6c2cf882551971fce6ca579096497c5af9c96a5cb137aff35`,
owner revision `572f8cf57cd3079cd3f070dc467e229f2178b372`, owner manifest
SHA-256 `0d71d5c2398b66b4a68874bb40224d4e961f68efd9bfe8340511cde65200a3dc`,
configuration SHA-256 `b703af954518c72d69eab9cf33c8060a2964c374592fc427b7d09c12248dc71d`,
policy SHA-256 `7ea49710bc6e7d638b83fec1c08efb065a69e2e5865c3d37f87d8bfd4528dbf2`.
All six providers completed with zero findings; secret scan, secret self-test,
fail-closed, scan and verification exits zero. Independent decision valid,
passed, no reasons. This is predecessor evidence, not admission of a successor.

A separate manual review verified all 55 public type contracts and executable
examples, four internal types, README usage, limits, conformance, compatibility,
security links, and the exact hosted run. It identified historical test-name
references; the requirement map now names the existing E-091 methods. G3
found no P0 caused by the migration, but identified an inherited file-caster
inconsistency: failed reads could yield an empty string after the path check.
The final follow-up rejects that failure with the existing CFG_2831 code and
retains genuine empty-file behavior. No API signature, dependency lock,
complexity budget, benchmark or baseline changes. Fresh candidate-specific
validation and G6 evidence are required before admission.

### Local validation of the file-read correction

The narrow runtime and test changes were measured before their candidate
commit with the admitted DevKit 1.14.2 (SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`),
PHP 8.4.29 and Valgrind 3.24.0. The local fault fixture establishes the
readable-file precondition, then refuses the read. The regression requires
CFG_2831; a distinct test asserts that a successful empty-file read still
returns the empty string. The warning handler belongs only to the local
fixture and is restored afterwards.

| Local gate | Result |
|---|---|
| `spec:check`, `perf:audit`, complexity | PASS: 7 checks, one historical Spec warning; 59 files zero findings; 333 methods zero accepted breaches |
| CS, PHPStan max, Psalm level 1 | PASS: 105 files clean, no analysis errors; local Psalm single-process unchanged analysis scope |
| Full suite and fail-closed | PASS: 675 tests / 7,403 assertions and 21 tests / 51 assertions, no skips |
| Documentation | PASS: 26 checked without issue, 20 references checked, one exempt; 61 executed examples passed, four illustrative |
| Secret scan / strict Composer validation | PASS: zero findings; manifest and lock valid |
| Mutation | Local full campaign in progress at record preparation; new hosted campaign required; no fresh MSI asserted |
| Independent security / release admission | NOT_RUN for this successor; predecessor receipt does not apply |

The original instruction lane baseline and 1% limit are unchanged:

| Lane | Instructions | Baseline | Change |
|---|---:|---:|---:|
| configurator-build/opcache | 5,348,369 | 5,567,748 | -3.9402% |
| configurator-build/jit | 4,027,329 | 4,160,858 | -3.2092% |
| configurator-read/opcache | 3,579,833 | 3,705,157 | -3.3824% |
| configurator-read/jit | 2,448,880 | 2,488,860 | -1.6064% |

All four pass; no baseline recalibration. The local report names the then
checked-out predecessor SHA and modified worktree, not a new signed release.
