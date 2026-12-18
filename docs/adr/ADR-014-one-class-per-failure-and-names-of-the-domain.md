# ADR-014: One Class per Failure, Names of the Domain, and What 5.1.0 Deprecated Goes

## Status

Accepted — V6.0.0; amends ADR-011 (the codes and the marker stay, the classes change) and ADR-013 (its plan for 6.0.0 is carried out)

## Date

2026-12-17

## Context

Specification 4.8.1 asks for one final class per failure, whose private
constructor fixes its code (§8.4, E-073, E-074; `kariricode/exception`
ADR-006). 5.1.0 brought every named constructor to one rule and typed data
(ADR-013) and kept four classes that carry several codes until the next
major release: `AccessException` (2800, 2801), `LoaderException` (eight
codes), `ProcessorException` (five) and `ValidationException` (three). It
also deprecated, for 6.0.0, the public constructors that `AccessException`,
`MergeException` and `ProcessorException` inherited, and the seven named
constructors that took a text.

A class is a noun phrase of the domain (§16.0). `Psr11Bridge` named the
standard it serves; the class hands a container a factory, so it is a
bridge to a container.

No application uses the package yet, so the release carries every change
at once instead of a deprecation cycle.

## Decision

1. **One class per code.** Each `ConfigCode` case has its own final class,
   named after the case with the `Exception` suffix of §16.3, on the
   Configuration base of `kariricode/exception` and implementing the
   package marker `ConfigurationException`; its private constructor fixes
   the code:

   | Code | Class | Named constructors |
   |---|---|---|
   | 2800 | `TypeMismatchException` | `atPath` |
   | 2801 | `ImmutableViolationException` | `afterLoading` |
   | 2810 | `UnsupportedFormatException` | `noLoaderFor` |
   | 2811 | `FileNotFoundException` | `atPath` |
   | 2812 | `FileUnreadableException` | `atPath` |
   | 2813 | `PathTraversalException` | `outsideBaseDirectory` |
   | 2820 | `ParseErrorException` | `unparseable`, `jsonUnparseable`, `iniUnparseable`, `atLine` and the 32 syntax rules, same names |
   | 2821 | `InvalidReturnTypeException` | `notAnArray` |
   | 2822 | `UnsupportedYamlFeatureException` | `anchor`, `mergeKey`, `alias`, `typeTag`, `tabIndentation`, `multiLineQuotedScalar` |
   | 2823 | `UnsupportedTomlFeatureException` | `arrayOfTables`, `multiLineString`, `dateTime` |
   | 2830 | `UndefinedVariableException` | `withoutDefault` |
   | 2831 | `TypeCastFailedException` | `notAnInteger`, `notAFloat`, `notABoolean`, `notJson`, `notBase64`, `fileUnreadable` |
   | 2840 | `InvalidEncryptionKeyException` | `wrongLength` |
   | 2841 | `DecryptionFailedException` | `notBase64`, `tooShort`, `rejected` |
   | 2842 | `EncryptionFailedException` | `refusedByOpenSsl` |
   | 2850 | `SchemaViolationsException` | `collected` |
   | 2851 | `RequiredMissingException` | `atPath` |
   | 2852 | `TypeConstraintException` | `atPath` |
   | 2860 | `MergeException` | `conflict` |

   Each class keeps the message and the typed data of the constructors it
   took over; the data that every constructor of a class sets is no longer
   nullable (`TypeMismatchException::$path`, `MergeException::$baseType`…).
2. **The type routes a failure.** The TOML and YAML loaders catch
   `ParseErrorException` to add the file or the line, instead of reading
   the code of a `LoaderException`; an unsupported feature passes through
   untouched. `CompositeValidator` gathers the violations of the three
   validation failures.
3. **What 5.1.0 deprecated goes:** the public constructors, and
   `invalidSyntax()`, `parseError()`, `unsupportedYamlFeature()`,
   `unsupportedTomlFeature()`, `typeCastFailed()`, `decryptionFailed()` and
   `encryptionFailed()`.
4. **`Integration\Psr11Bridge` is `Integration\ContainerBridge`.**
5. **The conformance tests check the shape:** `ExceptionShapeTest` lists no
   public constructor and no class with several codes, and
   `ArfaConformanceTest` asks each of the 19 classes for a private
   constructor that fixes its own case.

## Consequences

- A 5.x caller changes the class names, the factory names of decision 1,
  and a `catch` of one of the four removed classes; a `catch` of the
  marker `ConfigurationException` or of the Configuration family keeps
  working, and the codes keep their values and meanings.
- 53 public types instead of 39.

## Alternatives Considered

1. **Split in a later major release** — rejected: ADR-013 planned the split
   for 6.0.0, and the removal of the deprecated members is a major release
   already; a second one would break the same callers twice.
2. **Keep the old names as deprecated aliases** — rejected: no application
   uses the package, and an alias keeps the name that the change removes.

## References

- KaririCode Specification §8.4, §16.0, §16.3, §32.3
- `kariricode/exception` ADR-006
- ADR-011, ADR-013
