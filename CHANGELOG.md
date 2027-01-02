# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- `kariricode/contract` ^3.0 is required, and 2.x is no longer accepted. This package used none of the types
  that 3.0 removes, so nothing else changes with it. While another package of a project asks for 2.x,
  Composer keeps the release before this one.

## [7.2.0] — 2027-01-02

### Changed

- `SystemEnvironmentResolver` treats the names that PHP gives to the other parts of a
  request, such as `CONTENT_TYPE`, `QUERY_STRING`, `REMOTE_ADDR`, `SERVER_NAME` and
  `PHP_AUTH_USER`, like `HTTP_*`: they come from the process or from what a `.env`
  loader wrote in `$_ENV`, never from the request or from `$_SERVER`.
- A YAML file that holds a key twice in one mapping fails (`ParseErrorException`, 2820).
  The last value took the place of the first without a word, so a second `security:` block
  could undo the first. Put the two blocks together.
- A YAML file that holds several documents fails (`UnsupportedYamlFeatureException`, 2822).
  They were merged into one. Put each in a file of its own.

### Fixed

- `YamlLoader` reads a pair without braces in a flow sequence, such as `[home: /]`, as
  `[{home: /}]`, as YAML does. It was the text `home: /`: write `["home: /"]` if you want
  the text.

### Performance

- `YamlLoader` scans each line of a flow collection once. The time grew with the
  square of the number of lines.
- `TomlLoader` scans each line of an array once. The time grew with the square of the
  number of lines: an array of 2,000 lines took 2.7 seconds, and takes 21 milliseconds.

### Documentation

- The README and the specification name two limits: YAML numbers with a plus sign, or with
  an exponent and no dot (`+12`, `1e3`), are text, and of two equal keys in a JSON or an INI
  file PHP keeps the last.

## [7.1.1] — 2026-12-30

### Changed

- The package declares KaririCode Specification 4.11.1. Its erratum concerns `kariricode/contract`
  only, so no rule changes here.

### Fixed

- `EncryptedValueProcessor::encrypt()` could return values that do not open (CFG_2841), when PHP
  runs with the tracing JIT and is older than 8.4.29 or 8.5.14. PHP lost the authentication tag
  once it had compiled the method (php-src GH-25359). The JIT is off by default; `opcache.jit` set
  to `tracing`, `on` or a number such as `1255` turns the tracing JIT on. Releases 4.2.0 to 7.1.0
  are affected. A small number of texts does not mean that you are safe: when measured, it began
  after 28 to 130 texts in one process, and then in every process that shares the OPcache, as the
  workers of a PHP-FPM pool do. If values were encrypted with such a PHP, open each of them once.
  Delete every value that does not open, and encrypt its text again.

### Documentation

- The README, under *Compatibility*, ADR-002, ADR-004, ADR-005 and ADR-008 name what
  7.1.0 refuses and 7.0.1 accepted, in the environment, in YAML, in INI files and in
  `file:` values, as exceptions to the compatibility promise.
- SECURITY.md names `devkit.lock`, the committed lock of the toolchain.

## [7.1.0] — 2026-12-28

### Security

- `SystemEnvironmentResolver` reads a name that starts with `HTTP_` only from the
  process, or from what a `.env` loader wrote in `$_ENV`, never from the request.
  Update if your configuration uses such a name. If your code wrote one only in
  `$_SERVER`, write it in `$_ENV` or rename it.
- When a cast, an interpolation, a decryption, a schema check or a snapshot fails,
  the arguments in the stack trace show a placeholder instead of the values of
  the configuration. Before, with `zend.exception_ignore_args=0`, they held the
  value and its neighbours. The trace of a file that cannot be parsed can still
  hold its text.
- `SECURITY.md` says that an environment variable holding `file:/path` makes
  `TypeCastProcessor` read that file, and what the application must do.
- `SECURITY.md` gives the time limits for fixing a vulnerability, by severity.

### Fixed

- A `${NAME}` in a value of an INI file reaches the interpolation. Before, PHP's
  own parser replaced it first when it had double quotes or none: an undefined
  variable became an empty string in strict mode too, `${NAME:default}` lost its
  default, and the resolver of `withDotenv()` or `withEnvInterpolation()` was not
  asked. Without interpolation, as in `CacheBridge`, `${NAME}` now stays text, as
  in the other formats: if you counted on PHP to replace it, call
  `withEnvInterpolation()`.
- YAML that was read as something else fails, as the documentation says: an
  integer beyond 64 bits (CFG_2820; it became the largest or smallest integer),
  and an anchor `&name`, an alias `*name`, a merge key or a tag inside `[...]` and
  `{...}`, on a key or on a nested item, and a tag with one `!`, such as
  `!secret db`, anywhere (CFG_2822; they became text). If a file has such a value
  as text, put it in quotes. Values such as `*.log` and `*/5 * * * *` are still
  text. The check doubles the time to load a collection in `[...]` or `{...}`
  that spans many lines: 400 lines took 0.2 to 1.5 seconds. Write a long list
  with one `- ` per line instead.
- Hot reload reads a changed PHP file again when OPcache is on. Before, a worker
  with `opcache.enable_cli=1` reported a reload and kept the old values. Where
  `opcache.restrict_api` refuses the call to OPcache, the reload goes on without
  it.
- An edit made while hot reload rebuilds the configuration is loaded at the next
  check. Before, it was missed until the file changed once more.
- `withDirectory()` loads a directory whose path has a `[` or a `?`, such as
  `app[1]`. Before, it loaded nothing and did not fail.
- A `file:` value whose file cannot be opened fails with `TypeCastFailedException`
  (CFG_2831). Before, a file that was found but could not be opened gave an empty
  string. An empty file still gives an empty string.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- The docblock of every public type has an example that runs.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101). *Limits* says that `${NAME}` has
  no escape and which integrations run no value processors.

## [7.0.1] — 2026-12-23

### Changed

- **Building a configuration takes less than half the instructions**: 54%
  fewer for 31 settings in six PHP files, and 53% fewer with the JIT. Under
  PHP-FPM each request pays for the build. `GET /health` of an application of
  kcli 5.6.0 takes 27% fewer with those settings, and 4% fewer with the one
  it is created with. `${VAR:default}` is read from marker to marker instead of
  character by character, a directory is listed once, the parser of a format
  loads with the first file that needs it, and sealing skips the values it need
  not copy. Results and failures are the same
  ([ADR-013](docs/adr/ADR-013-specification-4-8-1.md)).

### Fixed

- The files of a pattern, such as `withDirectory('/config/*.php')`, load by
  name, byte by byte, like those of a directory. Before, they followed the
  locale of the process: with `a.php` and `B.php` setting the same key, `a.php`
  won in the C locale and `B.php` after `setlocale(LC_ALL, 'pt_BR.UTF-8')`.
  Now `a.php` wins in every locale.

## [7.0.0] — 2026-12-22

A major release: `withProvider()` and `build()` refuse what 6.x accepted
by letting the last declaration win, two providers on one namespace and a
default key inside another (§32.3 of the Specification). To upgrade, join
the providers that share a namespace, and declare each default once.
`getInt()` also refuses a number it used to cut: read a setting that holds a
fraction with `getFloat()`, or write it as a whole number. `build()`
and `seal()` also refuse values that cannot be copied into an isolated
snapshot: keep plain data in the configuration, and build services, closures
and connections from it where the application is composed.

### Security

- `var_dump()` and `print_r()` of a `Configuration` show its state and the
  names of its sections, and of an `InMemoryEnvironmentResolver` the names of
  its variables. Before, a dump, or a diagnostic report built from one, showed
  every value, credentials included. `var_export()`, `serialize()` and `all()`
  still give the values.

### Fixed

- `seal()` publishes a detached, schema-validated snapshot. External PHP
  references and returned mutable records can no longer change it.
  A subtree without references or records is shared, not copied: sealing plain
  arrays keeps no second tree in memory, and the typed reads stay within 1% of
  the instructions of 6.0.1.
- Provider defaults written as dot paths (`'logging.level' => 'Debug'`), the form `schema()` uses, now load as nested values. Before, `build()` kept them under the literal key and failed validation: 14 violations with the Observability provider alone. A dotted namespace nests the same way.

### Changed

- **Breaking:** `seal()`, and so `ConfigurationBuilder::build()`, throws `InvalidSnapshotException` (`CFG_2802`) on values 6.x kept by identity ([ADR-015](docs/adr/ADR-015-sealed-snapshots-hold-plain-data.md)):
  - an object other than an enum case, a plain `stdClass` or a plain `DateTimeImmutable`: closures, services, `DateTime`, subclasses of `stdClass` and of `DateTimeImmutable` (`CarbonImmutable`, for one) and a `DateTimeImmutable` with dynamic properties;
  - a resource;
  - an array or an object that contains itself;
  - more than 64 nested containers, counting the root;
  - more than 100,000 values, counting every entry of every nested array and record.

  Use scalars, arrays, enum cases, `stdClass` records or `DateTimeImmutable` instead: a class name for a service, `$carbon->toDateTimeImmutable()` or an ISO 8601 string for a date.
- **Breaking:** with a custom `MergeStrategy`, `load()` and `merge()` refuse the same values, before the strategy runs and in its result. The strategy receives copies, so one that changes its arguments, throws or is suspended cannot reach the published tree. The default `RecursiveMerge` accepts them until `seal()`.
- **Breaking:** `get()`, `getArray()` and `all()` return a copy of a `stdClass` or `DateTimeImmutable` value of a sealed configuration: compare it with `==`, not `===`. Scalars, arrays without such values and enum cases are returned as before.
- **Breaking:** a loader, merge strategy, processor or validator that calls `load()`, `merge()`, `seal()` or `registerLoader()` on the configuration that is running it gets `ImmutableViolationException` (`CFG_2801`).
- A second `seal()` changes nothing. Before, it ran the processors and the validator again on values already processed.
- A provider can no longer overwrite another. `withProvider()` refuses a namespace equal to, inside or around a registered one, and `build()` refuses a `defaults()` key inside another; both throw `ProviderConflictException` (`CFG_2861`). Before, the last declaration won silently, schema types included. An application that registered two providers on one namespace must join them.
- `getInt()` refuses a number an integer cannot hold, such as `1.9`, `'1.9'` or `1e30`, with `TypeMismatchException` (`CFG_2800`). Before, it cut the number in silence: `'1.9'` read as 1. A whole number still reads, whatever its form (`'42'`, `'42.0'`, `1e3`).

## [6.0.1] — 2026-12-20

### Changed

- SECURITY.md: private vulnerability reports go to `security@kariricode.org`,
  and a "Policy boundaries" section states what the policy covers.
  Documentation only; no runtime changes.

## [6.0.0] — 2026-12-17

One final class per failure and names of the domain (ADR-014). Codes,
messages and the `ConfigurationException` marker stay.

### Changed

- **Breaking:** each `ConfigCode` case has its own final class, whose
  private constructor fixes the code. `AccessException`,
  `LoaderException`, `ProcessorException` and `ValidationException` give
  way to `TypeMismatchException` (2800), `ImmutableViolationException`
  (2801), `UnsupportedFormatException` (2810), `FileNotFoundException`
  (2811), `FileUnreadableException` (2812), `PathTraversalException`
  (2813), `ParseErrorException` (2820), `InvalidReturnTypeException`
  (2821), `UnsupportedYamlFeatureException` (2822),
  `UnsupportedTomlFeatureException` (2823), `UndefinedVariableException`
  (2830), `TypeCastFailedException` (2831), `InvalidEncryptionKeyException`
  (2840), `DecryptionFailedException` (2841), `EncryptionFailedException`
  (2842), `SchemaViolationsException` (2850), `RequiredMissingException`
  (2851) and `TypeConstraintException` (2852); `MergeException` keeps
  2860. The named constructors that repeated their class take shorter
  names: `atPath()`, `afterLoading()`, `noLoaderFor()`,
  `outsideBaseDirectory()`, `notAnArray()`, `anchor()`…, `arrayOfTables()`…,
  `withoutDefault()`, `notAnInteger()`…, `wrongLength()`, `notBase64()`,
  `tooShort()`, `rejected()`, `refusedByOpenSsl()` and `collected()`; the
  syntax rules keep theirs.
- **Breaking:** `Integration\Psr11Bridge` is `Integration\ContainerBridge`.
- The TOML and YAML loaders route a syntax failure by its class, and
  `CompositeValidator` gathers the violations of the three validation
  failures.

### Removed

- **Breaking:** what 5.1.0 deprecated for 6.0.0: the public constructors of
  `AccessException`, `MergeException` and `ProcessorException`, and
  `invalidSyntax()`, `parseError()`, `unsupportedYamlFeature()`,
  `unsupportedTomlFeature()`, `typeCastFailed()`, `decryptionFailed()` and
  `encryptionFailed()`.

## [5.1.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-013). Nothing a 5.0
caller uses is removed.

### Added

- One named constructor per rule: 32 syntax rules of the TOML and YAML
  parsers (`unterminatedArray()`, `badIndentation()`, `duplicateKey()`…),
  the unsupported features (`yamlAnchor()`, `tomlDateTime()`…),
  `unparseable()`, `jsonUnparseable()`, `iniUnparseable()` and `atLine()`
  on `LoaderException`; the casts (`castNotAnInteger()`…), the decryption
  failures and `encryptionRefused()` on `ProcessorException`.
- Typed failure data: `LoaderException::$path`, `$lineNumber` and `$key`;
  `ProcessorException::$variable` and `$type`; `AccessException::$path`,
  `$expected` and `$actual`; `MergeException::$path`, `$baseType` and
  `$sourceType`.
- Instruction lane `configurator-read`, with its baseline in
  `tools/quality/devkit-instructions.json` and `composer perf-cachegrind`
  (§13.4); 5.1.0 counts the same instructions as 5.0.0.
- `ExceptionShapeTest` in the conformance suite.

### Changed

- No message repeats what a broken file held (E-047): the invalid key, the
  malformed table header, the escape, the bracket and the code point that
  broke a rule, the path a `file:` cast could not read, PHP's INI warning
  (its line number stays) and a `JsonException`'s message, which is chained
  as the previous exception. A YAML syntax error names the key of a badly
  indented line and no longer describes the other lines. Messages are not
  part of the compatibility promise (§32.3).
- `CompositeValidator` spreads the violations once, after the loop
  (KC-PERF-007).
- The thirteen inline `@var mixed` tags name the Psalm limitation they work
  around, and the `@psalm-suppress` of `PhpLoader` its own; one tag that
  changed nothing goes (E-077).
- Tests carry `#[Test]` and no `test` prefix (§19.8); the PER-CS rule set
  takes its canonical name, `@PER-CS3x0`.
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by SHA-256;
  `composer.json` declares Specification 4.8.1.

### Deprecated

- `LoaderException::invalidSyntax()`, `parseError()`,
  `unsupportedYamlFeature()` and `unsupportedTomlFeature()`, and
  `ProcessorException::typeCastFailed()`, `decryptionFailed()` and
  `encryptionFailed()`, which take a text: use the named constructor of the
  rule. All go in 6.0.0.
- The public constructors of `AccessException`, `MergeException` and
  `ProcessorException`, inherited from their `kariricode/exception` base:
  each class now declares it with `@deprecated 5.1.0 Private in 6.0.0`.

## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Configurator\Environment\` | `KaririCode\Configurator\Core\Environment\` |
  | `KaririCode\Configurator\Loader\` | `KaririCode\Configurator\Core\Loader\` |
  | `KaririCode\Configurator\MergeStrategy\` | `KaririCode\Configurator\Core\MergeStrategy\` |
  | `KaririCode\Configurator\Processor\` | `KaririCode\Configurator\Core\Processor\` |
  | `KaririCode\Configurator\Validator\` | `KaririCode\Configurator\Core\Validator\` |

- The tests mirror the new folders.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.10.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.2.1] — 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.

## [4.2.0] — 2026-11-28

The first release of the 4.x line, which was developed outside this
repository and delivered as tarballs (4.0, 4.1, 4.2); none of them was
published, so 4.2.0 follows 1.0.0 directly and replaces its API. The
sections below record what changed from the 4.2 tarball to this release,
then the tarball's own review.

### Spec V4.3.3 conformance (2026-11-28)

**Breaking**

- The package installs from the published `kariricode/contract` ^2.11
  instead of an unpublished ^4.1, and names its types without the
  `Interface` suffix: `Environment\EnvironmentResolver`,
  `Configuration\ValueProcessor`, `Configuration\ConfigProvider`. The
  local aliases `Contract\EnvironmentResolver`, `Contract\ValueProcessor`
  and `Contract\ConfigProvider` are removed (ADR-009).
- `ConfigurationBuilder::withDotenv()` takes an `EnvironmentResolver`;
  objects with an `all()` method are no longer accepted, and
  `Integration\DotenvBridge` is removed. kariricode/dotenv 4.5 ships
  `Integration\DotenvEnvironmentResolver` (ADR-010).
- Every exception carries a code from block 2800–2899 under the prefix
  CFG (ADR-011): `Exception\ConfigurationException` is now the interface
  every exception implements; `typeMismatch()` and `immutableViolation()`
  move to the new `AccessException`; `unsupportedFormat()` and the two
  unsupported-feature factories to `LoaderException`; interpolation,
  casts and encryption to the new `ProcessorException`. All 19 codes
  changed (1000–1399, which kariricode/async-primitives holds, became
  CFG_2800–CFG_2860); `pathNotFound()` is removed.
- An encryption key of the wrong size raises
  `ProcessorException::invalidEncryptionKey()` (CFG_2840) instead of an
  uncoded `InvalidArgumentException`.
- `ValidationException::getViolations()` becomes the readonly property
  `$violations`, and `EventDispatcherBridge::getInner()` the readonly
  property `$inner`.
- In a directory, only files without a dot before the extension are base
  files; `<name>.<env>.<ext>` is an overlay that loads only when
  `withEnvironment()` selects `<env>`.
- `int:` and `float:` reject payloads that are not numbers (CFG_2831).
- Parse errors no longer repeat the broken line: YAML errors name the
  key and the indentation, TOML errors the line.

**Added**

- `Exception\ConfigCode`, the code table, checked against the registry of
  kariricode/exception.
- `Validator\CompositeValidator`, which reports the violations of several
  validators at once.
- `Event\ConfigReloadFailed`, dispatched when a hot reload cannot rebuild
  the configuration (ADR-012).
- `#[\SensitiveParameter]` on keys, plaintexts and processed values, so
  stack traces do not carry them.
- A conformance suite for the ARFA 1.3 and Spec V4.3.3 rules, the error
  code registry and the documentation layout; integration tests for the
  four bridges that had none; YAML and TOML corpora.
- SECURITY.md, CONTRIBUTING.md, ADR-009 to ADR-012 and the QD-V433
  record.

**Changed**

- The gates run through KaririCode Devkit with the root configs:
  PHPStan level max on `src` and `tests`, Psalm level 1, PER-CS 3.0,
  the §13 budgets with an empty baseline, Infection with MSI ≥ 80, the
  secret scan and both audits; `composer.lock` is committed and CI pins
  actions by SHA and kcode by SHA-256 (ADR-009).
- The YAML and TOML parsers return typed values instead of `mixed`;
  their scanners split into named predicates, and TOML's definition rules
  live in the internal `Loader\TomlDocument`.
- Parsers raise `LoaderException::invalidSyntax()`, which the loaders
  report as `parseError()` for the file; `src` throws no SPL exception.
- Every type documents its preconditions, thread safety, side effects,
  an example and its references; calls with three or more arguments name
  them; patterns anchor their end with `\z`.
- ADR-001 to ADR-008 follow the canonical layout and record their
  amendments.

**Fixed**

- Overlays of other environments loaded as base files:
  `app.production.php` merged over `app.php` with no environment, or with
  another one, selected.
- `int:abc` became 0, and an integer past 64 bits saturated.
- A failed hot reload threw from the read that triggered it and rebuilt
  the same broken files every interval; the last good configuration now
  stays and the failure is dispatched once.
- A config provider's schema was dropped when the application set a
  validator other than SchemaValidator.
- `TypeCastProcessor` and `getBool()` quoted the values they rejected,
  and parse errors quoted lines of the file, so a secret could reach a
  log.
- The YAML and TOML parsers counted square brackets and braces together,
  so a collection closed by the other kind loaded silently: `{x: 1]` as
  a mapping, `a = [1, 2}` as an array. A closing bracket must now match
  the innermost open one (CFG_2820).
- YAML block scalars turned a blank line into an empty one even when it
  held spaces past the block's indentation, and accepted a leading blank
  line indented past the first line; both follow YAML 1.2 now.

### Review of the 4.2 tarball

Recorded in `docs/DEEP-REVIEW-V4.2.md` (historical, in Portuguese).

- `EncryptedValueProcessor` could not decrypt an encrypted empty string;
  the minimum payload is now nonce plus tag.
- YAML: merge keys were detected as aliases; a bare `-` followed by an
  indented mapping became an empty map; `0b`/`0o` integers became 0. A
  differential test against PyYAML (42 documents) led to the two-phase
  parser of ADR-002.
- TOML: a differential test against tomllib (33 documents) found 15
  invalid documents accepted, some with silent data loss; the parser
  enforces TOML 1.0's definition rules (ADR-008).
- Documentation stopped claiming path containment for `PhpLoader` and
  value processing for `CacheBridge`.

## [1.0.0] — 2024-09-28

First release: PHP, JSON and YAML loaders (YAML through symfony/yaml), a
tree-map storage, overwrite and strict merge strategies, and an automatic
validator, for PHP 8.3.

[Unreleased]: https://github.com/KaririCode-PHP/configurator/compare/v7.2.0...HEAD
[7.2.0]: https://github.com/KaririCode-PHP/configurator/compare/v7.1.1...v7.2.0
[7.1.1]: https://github.com/KaririCode-PHP/configurator/compare/v7.1.0...v7.1.1
[7.1.0]: https://github.com/KaririCode-PHP/configurator/compare/v7.0.1...v7.1.0
[7.0.1]: https://github.com/KaririCode-PHP/configurator/compare/v7.0.0...v7.0.1
[7.0.0]: https://github.com/KaririCode-PHP/configurator/compare/v6.0.1...v7.0.0
[6.0.1]: https://github.com/KaririCode-PHP/configurator/compare/v6.0.0...v6.0.1
[6.0.0]: https://github.com/KaririCode-PHP/configurator/compare/v5.1.0...v6.0.0
[5.1.0]: https://github.com/KaririCode-PHP/configurator/compare/v5.0.0...v5.1.0
[5.0.0]: https://github.com/KaririCode-PHP/configurator/compare/v4.2.1...v5.0.0
[4.2.1]: https://github.com/KaririCode-PHP/configurator/compare/v4.2.0...v4.2.1
[4.2.0]: https://github.com/KaririCode-PHP/configurator/compare/v1.0.0...v4.2.0
[1.0.0]: https://github.com/KaririCode-PHP/configurator/releases/tag/v1.0.0
