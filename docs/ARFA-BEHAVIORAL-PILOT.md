# Experimental ARFA behavioral conformance pilot

Status: proposal, not a normative amendment or certification. No merge until the experiment is reviewed.

## Baseline
CLI CheckArfaCommand delegates to RegexComplianceEngine, reports full compliance when no violations are found, and defaults missing violation counts to zero. The engine checks syntactic patterns, not behavioral invariants. Configurator ArfaConformanceTest primarily checks structure and reflection. ARFA 1.3 §4.1.1 permits readonly/final/freeze mechanisms but these alone do not establish deep immutability. Distinguish full architecture conformance (§6) from component capability conformance. The new tests are candidate component obligations, not invented normative ARFA IDs.

## Experiment
Run composer test-conformance on this branch and main with the same pinned DevKit and PHP versions. The two new tests intentionally challenge repeated seal and mutable input aliasing. A failing test is a counterexample to the proposed contract, not proof that the entire ARFA specification is violated. Decide whether objects are rejected or copied; if rejected, revise the object test to require explicit rejection. Add atomicity test with a rejecting validator and a non-idempotent processor; assert raw state unchanged. Add good/bad fixtures for each obligation. No production fix in this PR: separate fix PR after contract review. Do not weaken existing gates.

## Roadmap
1. Specification: inventory MUST/SHOULD clauses, errata and profiles; stable IDs, scope, applicability, observable predicates, required evidence and exceptions. Version catalog; distinguish proposed rules from existing normative clauses.
2. CLI: preserve ComplianceEngine port and legacy static scan; replace full compliance claim with static scope; fail closed on empty/unreadable trees, engine errors and missing results; add explicit evidence mode only after contract approval.
3. DevKit: reuse specification manifest, EvidenceContext, SecurityEvidence, ReleaseAdmission, performance evidence and mutation tooling. Add architecture evidence schema and trusted runner, not a parallel admission engine. Pin catalog, toolchain, commit/tree, lock, environment, command, seed, test IDs and artifact digests. Reject missing, stale, duplicate, malformed or contradictory evidence; separate assessment from admission.
4. Contract: only introduce reusable capability adapters after two independent implementations demonstrate common shape. No production dependency on test tooling. Parser/AST engine for structural rules; inspect actual parser API before integration. Property-inspector/reflection only for shape, never semantic proof.
5. Behavioral suites: deterministic fixtures, generated sequences with reproducible seeds, shrinking where supported, failure injection, controlled Fiber schedules, differential oracles. Distinguish observation from proof. Counterexamples must be replayable.
6. Pilot Configurator, then DI (scope/cache/lifecycle), Framework (PayloadState/history/pipeline), Runtime (isolation), ORM (transaction/savepoint). Record applicability and baseline for each.
7. Integrate CLI evidence report and DevKit release admission in shadow mode; compare existing gate vs new gate. Require all mandatory applicable obligations satisfied, unknown/unsupported block strict admission. No score-based override. Exceptions require explicit authority, expiry and rationale.
8. Roll out incrementally, publish migration docs and versioned schemas; no mass badge changes until evidence exists.

## Acceptance
Positive fixtures accepted; each planted defect rejected by its intended obligation; missing/stale evidence rejected; no false full-compliance statement; unchanged legacy gates; repeatable output with fixed inputs; measure runtime overhead and false positives. No claim of completeness. Independent review of oracle and trust boundary; CI runner isolated from untrusted candidate, no secrets, trusted verifier pinned separately.

## Literature
- NIST Conformance Testing: https://www.nist.gov/itl/ai/applied-ai-research-group/conformance-testing
- NIST OSCAL Assessment Results: https://pages.nist.gov/OSCAL/learn/concepts/layer/assessment/assessment-results/
- ISO/IEC/IEEE 15026-2:2022, assurance cases (claims, arguments, evidence, context).
- Bartocci et al., Property-Based Mutation Testing: https://www.tuwien.at/doc/res/wp-content/uploads/2023/05/property-based-mutation-testing.pdf

Tests provide observations or counterexamples, not universal proof. Keep epistemic status separate from admission verdict.
