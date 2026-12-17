# ADR-013: Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, a Read Lane

## Status

Accepted — V5.1.0; amends ADR-011 (decisions 6 and 7)

## Date

2026-12-17

## Context

KaririCode Specification 4.8.1 gives a failure class its shape (§8.4,
E-073, E-074): one named constructor per rule, none taking a part of its
text from its caller; what a handler needs in typed properties; the
constructor private, or, where a class inherited the public constructor of
its `kariricode/exception` base, declared with
`@deprecated <version> Private in <next major>` in the next minor release
(`kariricode/exception` ADR-006); and the exception built at the line that
finds the fault. A message never repeats a rejected value (E-047). An inline
override of an analyser names the tool limitation beside it (E-077), and a
component on the request path declares instruction lanes (§13.4, E-078).

5.0.0 had seven named constructors that took a text, the survey of the
specification counted the package among those that did (proof checklist
E23), and ADR-011 had chosen them: `LoaderException::invalidSyntax($reason)`,
which the TOML and YAML parsers called from 39 places,
`parseError($path, $reason)`, `unsupportedYamlFeature($feature)`,
`unsupportedTomlFeature($feature)`, and `ProcessorException::typeCastFailed($type,
$reason)`, `decryptionFailed($reason)` and `encryptionFailed($reason)`. Some
texts repeated what the file held: the key or table header that broke the
rule, the escape and the bracket that did not fit, a code point, the path a
`file:` cast could not read, PHP's INI warning and the message of a
`JsonException`. `AccessException`, `MergeException` and
`ProcessorException` inherited the public constructor of their base.
Thirteen inline `@var mixed` tags gave the reason but not the tool
limitation, one more had no effect, and `CompositeValidator` copied the list
of violations into itself once per failing validator (KC-PERF-007). The
typed reads, which an application makes on the requests it serves, had no
lane.

## Decision

1. **One rule per named constructor.** `LoaderException` gains one named
   constructor per syntax rule, 32 of them (`unterminatedArray()`,
   `malformedTableHeader()`, `badIndentation()`, `duplicateKey()`…), per
   unsupported feature (`yamlAnchor()`, `tomlDateTime()`…) and per way a
   file fails to parse (`unparseable()`, `jsonUnparseable()`,
   `iniUnparseable()`), and `atLine()`, with which the TOML parser adds the
   line, as 5.0.0 did. `ProcessorException` gains one per cast
   (`castNotAnInteger()`…), per decryption failure and
   `encryptionRefused()`. The seven that take a text are deprecated until
   6.0.0 and keep their behaviour.
2. **No rejected value in a text (E-047).** The rules no longer quote the
   key that is invalid, the table header that is malformed, the escape, the
   bracket or the code point that broke them, the path of a `file:` cast,
   PHP's INI warning or a `JsonException`'s message; the INI warning gives
   its line number, and the exceptions of PHP's JSON parser are chained as
   the previous one. A valid identifier that locates the fault stays, quoted
   by `quote()`: a duplicated key, a table defined twice, the key of a line
   with bad indentation.
3. **Typed failure data.** `LoaderException::$path`, `$lineNumber` and
   `$key` beside `$reason`; `ProcessorException::$variable` and `$type`;
   `AccessException::$path`, `$expected` and `$actual`;
   `MergeException::$path`, `$baseType` and `$sourceType`.
   `LoaderException::$line` would clash with `Exception::$line`. The new
   properties are `public private(set)`, set after `new self`, so the
   private constructor keeps the four parameters of §13.
4. **Constructors.** `AccessException`, `MergeException` and
   `ProcessorException` declare the constructor they inherited, with
   `@deprecated 5.1.0 Private in 6.0.0`; their typed data is
   `public private(set)`, set by the named constructor after `new self`.
5. **Inline overrides.** The thirteen `@var mixed` tags stay where Psalm
   reports `MixedAssignment` without them, now naming that limitation; the
   tag in `PhpLoader` that changed nothing goes, and its
   `@psalm-suppress UnresolvableInclude` names the limitation: Psalm cannot
   resolve an include whose path is a runtime value.
6. **Algorithmic cost.** `CompositeValidator` collects each validator's
   violations and spreads them once, after the loop.
7. **What waits for 6.0.0.** A class for each failure (`ExceptionShapeTest`
   lists the classes with several codes), the private constructors, and the
   removal of the deprecated named constructors.
8. **A read lane.** `configurator-read` makes 1,000 typed reads per pass at
   dot paths two to four segments deep in a sealed configuration, reads
   every value (E-094) and fails when the total differs from the expected
   one. Instructions per steady pass on PHP 8.4.28,
   `tools/quality/devkit-instructions.json`:

   | Mode | 5.1.0 (baseline) | 5.0.0, same lane |
   |---|---|---|
   | opcache | 3,785,498 | 3,788,006 |
   | jit | 2,553,796 | 2,556,134 |

   The runs set `opcache.file_update_protection=0` through
   `PHP_INI_SCAN_DIR`: with its default of 2 seconds, Devkit 1.9.0 can count
   about 240,000 more instructions in the first lane of a run.

## Consequences

- A handler reads the file, the line and the key from typed properties;
  messages are not part of the compatibility promise (§32.3).
- A YAML message names the key of a badly indented line, and no longer
  describes the other lines it rejects; a TOML message keeps its line.
- A 5.0 caller of `new` on the three classes and of the seven deprecated
  named constructors keeps working until 6.0.0.
- `composer perf-cachegrind` gates the cost of a typed read, where Valgrind
  is installed.

## Alternatives Considered

- **One named constructor that takes a rule from an enum.** Rejected: one
  constructor would state many rules, and §8.4 asks for one rule each.
- **Keep the rejected key, header or escape in the text, quoted.**
  Rejected: E-047 keeps rejected values out of messages, and a broken line
  can hold a secret.
- **Private constructors in 5.1.0.** Rejected: `new` on the three classes
  would break inside 5.x (§32.3).
- **A lane for loading a file.** Rejected: an application loads its files
  once, at boot.

## References

- KaririCode Specification 4.8.1 §8.4, §13.3, §13.4, §29.2, §32.3; errata
  E-047, E-073, E-074, E-077, E-078, E-094; proof checklist E23.
- `kariricode/exception` SPEC-001 §2.3 and §4; its ADR-006.
- ADR-002, ADR-008, ADR-011.
