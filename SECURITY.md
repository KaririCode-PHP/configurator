# Security Policy — kariricode/configurator

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`). This component declares
KaririCode Specification 4.11.1; reviews follow its security and release
requirements (§20–§24, §32).

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities.

## Supported Versions

| Version | Status |
|---|---|
| 7.x | Supported |
| < 7.0 | Not supported |

## Threat Model

The configurator runs at boot, before the application serves anything,
and turns files and the environment into the values the application
trusts: credentials included. The configuration files and the directory
they live in are trusted to be what the operator deployed; the threats
are configuration values leaking out of the process (into a log, a stack
trace, a cache), a tampered encrypted value, a broken file taking a
running worker down, values that silently mean something else, and an
environment overlay applied where it does not belong.

```text
config/*.php ─┐                                      ┌─ ${VAR} ◄── EnvironmentResolver (process, .env store, map)
config/*.json │                                      │
config/*.yaml ├─► Loader ─► MergeStrategy ─► seal() ─┼─ int:, bool:, json:, file: ◄── files named by the configuration
config/*.ini  │   (PhpLoader executes the file)      │
config/*.toml ┘                                      └─ ENC(...) ◄── key (environment or secrets manager), AES-256-GCM
                                                          │
                                         SchemaValidator ─┴─► sealed Configuration ─► typed reads
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| Secrets committed with the configuration | Values can be written as `ENC(...)` (AES-256-GCM, a random 96-bit nonce per value) and decrypt only when the configuration is sealed; `EncryptedValueProcessor::encrypt()` produces them (ADR-005) | The key must stay out of the repository: it belongs to the environment or a secrets manager | V11 Cryptography, V13 Configuration |
| An environment variable that makes the process read a file | None by default: with `TypeCastProcessor` after `EnvironmentProcessor`, a variable whose content is `file:/path` is cast like a value of a configuration file, and the content of that file becomes the value (ADR-005) | A request header never supplies an `HTTP_*` variable: `SystemEnvironmentResolver` reads such a name from the process or a `.env` loader only. Under plain CGI the headers are the process environment, so do not use such names there. PHP also fills a few other names from the request, such as `CONTENT_TYPE`, `QUERY_STRING` and `PHP_AUTH_USER`: do not use them as variables. Take variables from a trusted source only; where another party can set one, leave `TypeCastProcessor` out or register a `file` caster that refuses paths outside the directory you expect | V5 File Handling |
| A tampered or truncated encrypted value | The GCM tag is verified on every decryption; a failure is `DecryptionFailedException` (CFG_2841), never a wrong plaintext | A wrong key and a tampered value fail alike, on purpose | V11 Cryptography |
| Configuration values in exception messages and logs | Messages name files, keys, lines, variables and types, never values, payloads or keys: the parsers describe a broken line instead of repeating it, failed casts give their cause, typed reads describe the rejected value; the exception base escapes control and bidirectional characters, so a crafted key cannot forge a log line (ADR-011) | `get()` and `all()` return values by design, for the application's own use | V16 Security Logging and Error Handling |
| Keys and plaintexts in stack traces | Keys, plaintexts and the values that `build()`, `merge()` and `seal()` process, copy and validate are `#[\SensitiveParameter]`, so a trace shows a placeholder for them even with `zend.exception_ignore_args=0` | When a file cannot be parsed, the trace arguments hold its text, and your own processors, validators and loaders hold what they receive: keep `zend.exception_ignore_args=1` in production and do not log trace arguments | V16 Security Logging and Error Handling |
| Decrypted values in a shared cache | `CacheBridge` caches the merged tree before the processors run, so `ENC(...)` stays encrypted and `${VAR}` unresolved in the cache | The raw tree may still hold plaintext values the files hold in plaintext; protect the cache as the files | V14 Data Protection |
| Code execution through a configuration file | Only `PhpLoader` executes its file, in a static closure that cannot reach the loader; YAML, TOML, INI and JSON are parsed, never evaluated, and YAML tags (`!!php/object` and the like) are rejected (CFG_2822) | A PHP configuration file is code: which files load, and who may write them, is the deployment's decision | V15 Secure Coding and Architecture |
| Values that silently mean something else | Unsupported YAML and TOML features (CFG_2822, CFG_2823), a key that a YAML or a TOML file holds twice and integers beyond 64 bits (CFG_2820) fail instead of being misread; `int:`, `float:` and `bool:` reject what does not convert instead of becoming 0 or false; strict interpolation fails on an undefined variable (CFG_2830) | Of two equal keys in a JSON or an INI file PHP keeps the last; lenient interpolation (`strict: false`) turns an undefined variable into an empty string by choice; in an INI section name, key bracket or expression PHP does the same, even in strict mode | V2 Validation and Business Logic |
| An overlay of another environment applied | A directory loads `<name>.<env>.<ext>` only when that environment is selected; base files have no dot before the extension (SPEC-CONFIGURATOR §5; fixed in 4.2.0) | A glob pattern loads every file it matches, by request | V13 Configuration |
| A broken file taking a running worker down | `ReloadableConfiguration` keeps the last configuration that built, records the file times and reports `ConfigReloadFailed`; reads never fail because of a reload (ADR-012) | Without a dispatcher or explicit checks, a failed reload is silent | V13 Configuration |
| Resource exhaustion by a crafted file | YAML anchors and aliases (billion laughs) are rejected, so a document cannot expand beyond its own size; `seal()` refuses a tree with a cycle, more than 64 nested containers or more than 100,000 values (CFG_2802, ADR-015) | Parsing time grows with the file size times its nesting depth, and with the square of the number of keys of a TOML file (16,000 keys took 4 seconds); recursion follows the nesting: configuration files are trusted not to nest thousands of levels nor to hold many thousands of keys | V2 Validation and Business Logic |

## ASVS 5.0 requirement map

The target is level 2 (`extra.kariricode.asvs`). ASVS verifies applications, so each
row names what the package does toward a requirement and what stays with the
application; the threat model above gives the reasoning. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.5.2 safe deserialization | 2 | YAML, TOML, INI and JSON are parsed, never evaluated; YAML tags such as `!!php/object`, anchors, aliases and merge keys are rejected (CFG_2822), in flow collections too | treat PHP configuration files as code: they are executed | `YamlEdgeCasesTest::detectsTypeTag`, `YamlEdgeCasesTest::detectsAnchor`, `YamlEdgeCasesTest::detectsAlias`, `YamlEdgeCasesTest::detectsMergeKey`, `YamlCorpusTest::rejectsWhatTheSubsetExcludes` |
| V2.2.1 input validation | 1 | `SchemaValidator` checks required keys and types when the configuration is sealed; `int:`, `float:` and `bool:` reject what does not convert; strict interpolation, the default, fails on an undefined variable (CFG_2830) | declare a schema; leave interpolation strict | `ConfigurationPipelineTest::schemaValidationAtSealTime`, `ConfigurationPipelineTest::aConfigurationThatBreaksItsSchemaIsNotSealed`, `TypeCastProcessorTest::numericCastsRejectWhatIsNotANumber`, `TypeCastProcessorTest::boolCastThrowsOnInvalidValue`, `TypeCastProcessorTest::fileReadFailureIsNotAnEmptyString`, `EnvironmentProcessorTest::strictModeIsTheDefault`, `EnvironmentProcessorTest::strictModeThrowsOnUndefinedVariable`, `ConfigurationPipelineTest::anUndefinedVariableStopsTheBuildInEveryFormat` |
| V11.3.2, V11.2.3 approved cipher, 128-bit security | 1–2 | `ENC(...)` is AES-256-GCM with a 256-bit key (raw or hex); keys of another length are refused | — | `EncryptedValueProcessorTest::encryptDecryptRoundTrip`, `EncryptedValueProcessorTest::invalidKeyLengthThrows`, `EncryptedValueProcessorTest::roundTripWithHexKey` |
| V11.3.3 authenticated encryption | 2 | the GCM tag is checked on every decryption; a wrong key or a tampered value fails (CFG_2841), never with a wrong plaintext | — | `EncryptedValueProcessorTest::tamperedCiphertextThrows`, `EncryptedValueProcessorTest::wrongKeyCannotDecrypt` |
| V11.5.1 CSPRNG | 2 | each encryption takes a fresh 96-bit nonce from `random_bytes()` | generate the key with a CSPRNG | `EncryptedValueProcessorTest::samePlaintextProducesDifferentCiphertext` |
| V13.3.1 secrets management | 2 | values can be committed as `ENC(...)` and decrypt only when the configuration is sealed | keep the key in the environment or a secrets manager, never in a configuration file | `EcosystemIntegrationTest` |
| V14.2.2 sensitive data in caches | 2 | `CacheBridge` stores the merged tree before the processors run, so `ENC(...)` stays encrypted and `${VAR}` unresolved in the cache | protect the cache as the files, which may hold plaintext | `CacheBridge` (see its docblock), `CacheBridgeTest` |
| V15.3.5 strict types | 2 | typed reads (`getInt()`, `getBool()`, …) reject values of another type instead of coercing them | read through the typed accessors | `ConfigurationTest::getIntThrowsForNonNumeric`, `ConfigurationTest::getBoolThrowsForInvalidString`, `ConfigurationTest::getBoolRejectsAFloat`, `ConfigurationTest::getStringThrowsForArray` |
| V16.4.1 log injection | 2 | the exception base escapes control and bidirectional characters in identifiers, so a crafted key cannot forge a log line | — | `ExceptionTest::identifiersAreQuotedWithControlCharactersNeutralised` |
| V16.5.1 generic error messages | 2 | messages name files, keys, lines, variables and types, never values, payloads or keys; keys, plaintexts and processed values are `#[\SensitiveParameter]`, so traces show a placeholder for them | keep `zend.exception_ignore_args=1` in production, because the trace of a file that cannot be parsed holds its text; do not log `all()` or `get()` results that may hold credentials | `SecretsStayOutOfMessagesTest`, `SecretsStayOutOfMessagesTest::keysAndValuesStayOutOfStackTraces`, `SecretsStayOutOfMessagesTest::aFailedBuildKeepsEveryValueOutOfItsTrace` |
| V16.5.3 fail securely | 2 | a failed file read is rejected rather than converted to an empty value; a broken file during a reload keeps the last configuration that built and reports `ConfigReloadFailed`; an overlay loads only for its environment | configure a PSR-14 dispatcher or call `checkAndReload()`, so a failed reload is seen | `TypeCastProcessorTest::fileReadFailureIsNotAnEmptyString`, `ReloadableConfigurationTest::aBrokenFileKeepsTheLastGoodConfigurationForReads`, `ConfigurationBuilderTest::overlaysDoNotLoadWithoutAnEnvironment`, `ConfigurationBuilderTest::overlaysOfAnotherEnvironmentDoNotLoad` |

No secrets are committed: `kcode secret:scan` and its self-test run in CI.

## Supply Chain

- Runtime dependencies are `kariricode/contract`, interfaces only, and
  `kariricode/exception`, which builds on the contract alone; ext-openssl,
  bundled with PHP, is suggested for `ENC(...)` values. The parsers are
  part of the package (ADR-002, ADR-008).
- `composer.lock` and `devkit.lock` are committed, resolved from Packagist
  with a clean Composer home, with no path repository.
- `composer security` validates the manifest and the lock, audits the
  runtime lock and the toolchain lock (`.kcode/composer.lock`) for
  advisories, and scans the tree for secrets with `kcode secret:scan`,
  which has no allow marker: a test sample that would read as a
  credential is split at the URL scheme or built from two literals.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build
  artifact.
- The toolchain is pinned in `devkit.php`; CI installs kcode with a verified
  checksum, pins every action by its full commit SHA and runs the
  dependency review on pull requests.
- Release tags are signed by the maintainer after the applicable gates pass (§32.2).

## Hardening checklist for applications

- Keep the `ENC(...)` key in the environment or a secrets manager, never in
  a configuration file or the repository.
- Leave interpolation strict in production.
- Use `TypeCastProcessor` with `EnvironmentProcessor` only when you trust every
  variable: one that holds `file:/path` makes the process read that file.
- Do not give a variable a name that starts with `HTTP_`, or one such as
  `CONTENT_TYPE` and `QUERY_STRING`: PHP uses these names for the request.
- Treat PHP configuration files as code: review them, and restrict who may
  write the configuration directory.
- Configure a PSR-14 dispatcher for `ReloadableConfiguration`, or call
  `checkAndReload()` yourself, so a failed reload is seen.
- Do not log `all()` or `get()` results that may hold credentials.

## References

- OWASP ASVS 5.0: https://owasp.org/www-project-application-security-verification-standard/
- NIST SP 800-38D, Galois/Counter Mode (GCM): https://csrc.nist.gov/pubs/sp/800/38/d/final
- CWE-209, Generation of Error Message Containing Sensitive Information: https://cwe.mitre.org/data/definitions/209.html
- CWE-776, Improper Restriction of Recursive Entity References (billion laughs): https://cwe.mitre.org/data/definitions/776.html

## Fail-closed regression suite

Run `kcode test --group=fail-closed` to execute the fault-injection and
rejection controls explicitly: encrypted values, casts, interpolation, YAML
features, the limits of a sealed snapshot, configurations that break their schema
and failed reloads. `composer security` runs the same group.

## Risk-based remediation targets

For official supported releases, the maintainer applies these verified
severity-based targets (ASVS 5.0 V15.1.1). The targets are calendar days
from confirmed severity:

| Priority | Triage and remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; remediation within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

Specification §24.6 remains binding, including acknowledgement, confidential
handling, impact assessment, regression testing and coordinated disclosure.
Where another approved policy imposes a stricter deadline, that deadline
applies. A maintainer-approved exception must document the mitigating
controls, reason, responsible owner and an expiry date; an expired exception
requires renewed assessment. The target is a risk-based remediation
objective, not a guarantee or a waiver of a failing security gate.
