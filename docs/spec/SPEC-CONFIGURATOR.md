# SPEC-CONFIGURATOR: KaririCode\Configurator 7.1

## 1. Overview

Multi-format configuration management with type-safe access,
environment variable interpolation, value processor chains, schema
validation, ecosystem self-configuration via providers, hot reload for
long-running processes, encrypted values and Dotenv integration, with no
runtime dependency beyond kariricode/contract and kariricode/exception.

The shared contracts live in kariricode/contract (ADR-007); Dotenv
integrates through its EnvironmentResolver (ADR-010); every exception
carries a code from block 2800–2899 (ADR-011). Conformance: ARFA 1.3
level 1, KaririCode Specification 4.11.1, OWASP ASVS 5.0 level 2.

## 2. Contracts

### 2.1 Ecosystem Contracts (kariricode/contract ^2.11)

| Interface           | Namespace              | Responsibility                         |
|---------------------|------------------------|----------------------------------------|
| EnvironmentResolver | Contract\Environment   | Environment variable resolution        |
| ValueProcessor      | Contract\Configuration | Pluggable value transformation         |
| ConfigProvider      | Contract\Configuration | Ecosystem component self-configuration |

### 2.2 Local Contracts

| Interface       | Responsibility                       |
|-----------------|--------------------------------------|
| Configurator    | Type-safe dot-notation read access   |
| Loader          | File parsing (one format per impl)   |
| MergeStrategy   | Array merge policy                   |
| ConfigValidator | Validation before seal               |

## 3. Type Taxonomy

| Class                           | Category         | PHP Keyword          |
|---------------------------------|------------------|----------------------|
| Configuration                   | Entity           | final class          |
| ConfigurationBuilder            | Builder          | final class          |
| PhpLoader                       | Service          | final readonly class |
| JsonLoader                      | Service          | final readonly class |
| YamlLoader                      | Service          | final readonly class |
| IniLoader                       | Service          | final readonly class |
| TomlLoader                      | Service          | final readonly class |
| TomlDocument                    | Parser state     | final class          |
| QuoteMask                       | Scanner state    | final class          |
| TomlDefinition                  | Enum (internal)  | enum (pure)          |
| Utf8Encoding                    | Trait (internal) | trait                |
| RecursiveMerge                  | Service          | final readonly class |
| ReplaceMerge                    | Service          | final readonly class |
| SchemaValidator                 | Service          | final readonly class |
| CompositeValidator              | Composite        | final readonly class |
| EnvironmentProcessor            | Processor        | final readonly class |
| TypeCastProcessor               | Processor        | final class          |
| EncryptedValueProcessor         | Processor        | final readonly class |
| ValueProcessorChain             | Composite        | final class          |
| SystemEnvironmentResolver       | Service          | final readonly class |
| InMemoryEnvironmentResolver     | Service          | final class          |
| CompositeEnvironmentResolver    | Composite        | final readonly class |
| CacheBridge                     | Integration      | final readonly class |
| EventDispatcherBridge           | Integration      | final readonly class |
| ConfigurationProcessor          | Integration      | final readonly class |
| ContainerBridge                 | Integration      | final class          |
| ReloadableConfiguration         | Decorator        | final class          |
| ConfigLoaded                    | Event (DPO)      | final readonly class |
| ConfigLoadError                 | Event (DPO)      | final readonly class |
| ConfigSealed                    | Event (DPO)      | final readonly class |
| ConfigReloaded                  | Event (DPO)      | final readonly class |
| ConfigReloadFailed              | Event (DPO)      | final readonly class |
| ConfigurationException          | Exception marker | interface            |
| ConfigCode                      | Error codes      | enum (backed, E-003) |
| TypeMismatchException           | Exception        | final class          |
| ImmutableViolationException     | Exception        | final class          |
| InvalidSnapshotException        | Exception        | final class          |
| UnsupportedFormatException      | Exception        | final class          |
| FileNotFoundException           | Exception        | final class          |
| FileUnreadableException         | Exception        | final class          |
| PathTraversalException          | Exception        | final class          |
| ParseErrorException             | Exception        | final class          |
| InvalidReturnTypeException      | Exception        | final class          |
| UnsupportedYamlFeatureException | Exception        | final class          |
| UnsupportedTomlFeatureException | Exception        | final class          |
| UndefinedVariableException      | Exception        | final class          |
| TypeCastFailedException         | Exception        | final class          |
| InvalidEncryptionKeyException   | Exception        | final class          |
| DecryptionFailedException       | Exception        | final class          |
| EncryptionFailedException       | Exception        | final class          |
| SchemaViolationsException       | Exception        | final class          |
| RequiredMissingException        | Exception        | final class          |
| TypeConstraintException         | Exception        | final class          |
| MergeException                  | Exception        | final class          |

## 4. Schema Validation Format

```php
$schema = [
    'app.name'    => 'string',      // required string
    'app.debug'   => 'bool',        // required bool
    'app.port'    => 'int',         // required int
    'app.rate'    => '?float',      // optional float (nullable)
    'db.host'     => 'string',      // required string
    'db.options'  => '?array',      // optional array
];
```

Leading `?` marks a key as optional. Without `?`, the key must
exist in the configuration data.

## 5. Lifecycle

```text
Construction → load()* → merge()* → seal() → get()*
              ├─ mutable phase ──┤  ├─ immutable ─┤

seal() pipeline:
  raw data → detached input → ValueProcessors → detached result → Validation → publish
```

After seal(), load() and merge() throw ImmutableViolationException (CFG_2801).
ConfigurationBuilder.build() calls seal() automatically. Repeated calls to
`seal()` do not re-run processors or validators. If detaching the tree or
validating it fails, the previous raw tree stays unpublished.

A sealed snapshot preserves PHP scalar and null values, array keys, plain
`stdClass` records, enum cases and exact `DateTimeImmutable` values without
dynamic properties. Arrays are rebuilt without PHP reference cells. Records
and dates are detached again when returned from `get()`, `getArray()` or
`all()`. Scalar and array-only snapshots do not need a deep copy per read.
The root counts as the first of up to 64 containers on a path, and a tree
holds up to 100,000 values. A cycle, an
unsupported object (including subclasses of the supported classes), a
resource, an excessive container depth or an excessive number of values
rejects the snapshot with
`InvalidSnapshotException` (CFG_2802), without logging values. Use scalar
or array representations for runtime objects. Processors receive detached
input and validators cannot retain an alias to the published tree.

ConfigurationBuilder loads its sources in priority order: provider
defaults, directory files, explicit files, overrides. In a directory,
base files have no dot before the extension (`app.php`) and load first,
sorted by name; files named `<name>.<environment>.<ext>`
(`app.production.php`) are overlays and load after them only when
withEnvironment() selected that environment. Without an environment, or
with another one, overlays do not load. A glob pattern given to
withDirectory() loads every file it matches, in name order. Names compare
byte by byte in both cases, so the order does not follow the locale of the
process: `B.php` loads before `a.php`.

## 6. Value Processor Chain

Processors apply at seal() time, before validation. Order matters.

```text
${DB_HOST:localhost} → EnvironmentProcessor → "db.prod.example.com"
int:8080             → TypeCastProcessor    → 8080 (int)
ENC(base64...)       → EncryptedValueProcessor → "plaintext_secret"
```

### 6.1 Environment Interpolation Syntax

| Pattern                | Behavior                                |
|------------------------|-----------------------------------------|
| `${VAR}`               | Resolve VAR; throw if undefined (strict)|
| `${VAR:default}`       | Resolve VAR; fall back to 'default'     |
| `${VAR:-default}`      | Same (bash-style default operator)      |
| `${A:${B:fallback}}`   | Nested defaults — recursive resolution  |

### 6.2 Type Cast Syntax

| Prefix   | Output type | Example                          |
|----------|-------------|----------------------------------|
| `int:`   | int         | `int:8080` → 8080                |
| `float:` | float       | `float:3.14` → 3.14              |
| `bool:`  | bool        | `bool:true` → true               |
| `json:`  | array/mixed | `json:{"a":1}` → ['a' => 1]     |
| `csv:`   | array       | `csv:a,b,c` → ['a','b','c']     |
| `base64:`| string      | `base64:dGVzdA==` → 'test'       |
| `file:`  | string      | `file:/path/key` → file contents |
| `trim:`  | string      | `trim:  hello  ` → 'hello'       |
| `lower:` | string      | `lower:HELLO` → 'hello'          |
| `upper:` | string      | `upper:hello` → 'HELLO'          |

`int:` takes a decimal integer within the 64-bit range and `float:` a
decimal number (`1e3` included); any other payload, and a `bool:` outside
true, false, 1, 0, yes, no, on, off, raises TypeCastFailedException
(CFG_2831) instead of converting to 0 or false. A failed cast names the
type and the cause, never the payload.

Custom casters: `$processor->registerCaster('hex', fn($v) => hexdec($v))`

### 6.3 Encrypted Values

Envelope: `ENC(base64(nonce || ciphertext || tag))`
Algorithm: AES-256-GCM (NIST SP 800-38D)

## 7. Config Providers

```php
// Ecosystem contract (kariricode/contract): Configuration\ConfigProvider
interface ConfigProvider {
    public function namespace(): string;       // e.g. 'cache'
    public function defaults(): array;         // default values
    public function schema(): array;           // validation schema
}
```

Loading priority: Provider defaults → directory files → explicit
files → programmatic overrides. Higher priority wins on conflicts.

Each key of defaults() and schema() is a dot path under the namespace:
`'logging.level' => 'Debug'` and `'logging' => ['level' => 'Debug']`
load the same tree, and a dotted namespace nests the same way
(`'cache.redis'` under `cache`). A provider owns its namespace:
withProvider() refuses one equal to, inside or around a registered
namespace, and build() refuses defaults() with one key inside another
(`'pool'` and `'pool.max'`). Both raise ProviderConflictException
(CFG_2861) instead of letting the last declaration win.

Each provider's schema applies under its namespace. It merges with the
schema given to withSchema() (the application's entry wins on the same
path), or runs next to a custom validator through CompositeValidator,
so a provider's requirements are checked whatever validator the
application brings.

## 8. Dot-Notation Resolution

Algorithm: iteratively descend nested array using each segment.
Complexity: O(d) where d = dot-depth of the path.

```text
'database.connections.default.host'
 → $data['database']['connections']['default']['host']
```

## 9. Built-in Parser Capabilities

The YAML, TOML and INI parsers have no third-party dependency (ADR-002,
ADR-008) and fail loudly: unsupported features raise
UnsupportedYamlFeatureException (CFG_2822) or
UnsupportedTomlFeatureException (CFG_2823); malformed documents raise
ParseErrorException (CFG_2820) naming the file (and, for TOML, the line).

### 9.1 YAML (subset of YAML 1.2)

Parsing runs in two phases. The lexical phase consumes block scalars and
multi-line flow collections from the raw text and rewrites each as a
single-line equivalent before comments and blank lines are removed. The
structural phase builds mappings and sequences from indentation and
rejects any line it cannot place.

Supported:
- Block mappings and sequences: sequences of mappings (`- host: a` with
  continuation keys), bare `-` items, nested sequences (`- - x`), and
  sequences written at the parent key's indentation.
- Flow collections (`[a, b]`, `{k: v}`) on one or several lines, trailing
  comma, JSON-style keys (`{"k":"v"}`), and pairs without braces in a
  sequence (`[k: v]` is `[{k: v}]`).
- Plain, single-quoted (`''`) and double-quoted scalars with the YAML
  escape set, including `\xHH`, `\uHHHH`, `\UHHHHHHHH`; multi-line plain
  scalars fold with spaces.
- Block scalars `|` and `>` with chomping (`-` strip, `+` keep, default
  clip) and indentation indicators (`|2`); blank lines and `#` inside a
  block are content.
- Comments, UTF-8 BOM, `---` / `...` markers, CRLF line endings.
- Scalars: null (`~`, `null`), booleans (`true/false/yes/no/on/off`,
  case-insensitive), integers in four radixes (`42`, `0xff`, `0o17`,
  `0b1010`; a leading zero is decimal per YAML 1.2) checked for 64-bit
  overflow (ParseErrorException, CFG_2820), floats including
  `.inf`, `-.inf`, `.nan`.

Behaviour change in 4.2: `|` and `>` blocks end with one line break (clip
chomping, as YAML 1.2 specifies and PyYAML does). Earlier versions
dropped it; `|-` / `>-` give the previous result.

Rejected with ParseErrorException (CFG_2820): a key that comes twice in
one mapping, in the same notation or in another (`a` and `"a"`).

Unsupported (UnsupportedYamlFeatureException, CFG_2822): anchors and aliases, merge
keys (checked before aliases), tags (`!!str`, `!name`), tab indentation,
quoted scalars spanning several lines, and content behind a `---` or a
`...` that follows other content (a file holds one document). Anchors,
aliases and tags are refused where a key, a value, an item or a node of a
flow collection starts; a `&`, `*` or `!` that no name follows (`*.log`,
`*/5 * * * *`) is read as text.

Known limitations:
- A blank line inside a multi-line *plain* scalar folds into a space;
  YAML would turn it into a line break.
- A number with a plus sign, or with an exponent and no dot, is text
  (`+12`, `1e3`), although the core schema of YAML 1.2 reads a number: a
  telephone number would lose its plus, and a hash such as `12e4567`
  would become infinite. The typed reads convert such a text.

Verification: differential test of the PHP loader against PyYAML 6.0.3
on 42 documents (37 identical parses, 5 required rejections), plus
PHPUnit regression tests.

### 9.2 TOML (subset of TOML 1.0)

Supported, with the specification's strictness: bare, quoted and dotted
keys (whitespace around dots; quoted segments may be empty); tables
`[a.b]`; basic and literal strings with the TOML 1.0 escape set;
integers (decimal without leading zeros, `0x` / `0o` / `0b`, underscores
only between digits) checked for 64-bit overflow; floats including
`inf` / `nan`; booleans; arrays (nested, multi-line, trailing comma);
single-line inline tables.

Rejected with ParseErrorException (CFG_2820) and the line number: unquoted
strings, malformed numbers, invalid escapes and surrogate code points,
empty bare key segments, duplicate keys or tables, keys that extend a
value, a header that redeclares a table created by dotted keys (and
dotted keys that reopen a header-declared table), trailing comma in an
inline table.

Unsupported (UnsupportedTomlFeatureException, CFG_2823): arrays of tables `[[t]]`,
multi-line strings, date/time values (quote them as strings).

Verification: differential test of the PHP loader against Python's
tomllib on 33 documents (17 identical parses, 16 required rejections).

### 9.3 INI

Delegates to `parse_ini_string()` with sections and `INI_SCANNER_TYPED`
(booleans, null, integers and floats are typed). Dotted keys and dotted
section names expand into nested arrays. A `${NAME}` in a value is kept as
it is written, without quotes or with either kind, so EnvironmentProcessor
resolves it (§6.1); without that processor it stays text, as in the other
formats. PHP still replaces one in a section name, in the brackets of a key
and in an expression (`${A} | 4`). Parse warnings become
ParseErrorException (CFG_2820) through a scoped error handler (no `@`).

## 10. Hot Reload

`ReloadableConfiguration` decorator monitors config files via
filemtime() polling, at most once per interval (default 5 s), from
checkAndReload() or from any read. The new configuration is built
completely before the swap, so readers see the old or the new one.
The file times are recorded before the rebuild, so an edit made during it
counts as a change at the next check, and the changed files are dropped
from OPcache, so a PHP file is compiled again. Where
`opcache.restrict_api` refuses that call, the reload goes on without it.
A successful rebuild dispatches ConfigReloaded; a failed one keeps the
last good configuration and those file times (the same broken files
are not rebuilt until they change) and dispatches ConfigReloadFailed.
Reads never fail because of a reload; checkAndReload() and
forceReload() rethrow the failure (ADR-012).

## 11. ARFA 1.3 Compliance

| Principle | Implementation                                         |
|-----------|--------------------------------------------------------|
| P1        | Seal pattern — immutable after loading; stateless services are final readonly classes |
| P2        | Ecosystem contracts in kariricode/contract; Dotenv composability; ConfigurationProcessor for reactive flows |
| P3        | Environment-aware cascade loading + Dotenv integration  |
| P4        | Protocol-agnostic (no HTTP/CLI coupling)                |
| P5        | EventDispatcherBridge, ConfigReloaded and ConfigReloadFailed events; coded exceptions (CFG_2800–CFG_2860) |

## 12. Ecosystem Integration

### 12.1 Bridges

| Bridge                  | Requires                          | Purpose                                                   |
|-------------------------|-----------------------------------|-----------------------------------------------------------|
| CacheBridge             | PSR-16 CacheInterface             | Raw-data caching; key = ordered file list + merge strategy |
| EventDispatcherBridge   | PSR-14 EventDispatcherInterface   | Lifecycle events (observe-and-rethrow on load errors)     |
| ConfigurationProcessor  | Processor (kariricode/contract)   | Pipeline flow step                                        |
| ContainerBridge         | — (returns a factory closure)     | DI container registration                                 |
| ReloadableConfiguration | (optional PSR-14)                 | Hot reload for long-running processes                     |

### 12.2 Dotenv Integration (ADR-010)

The builder reads a `.env` store through `Core\Environment\EnvironmentResolver`
of kariricode/contract; kariricode/dotenv 4.5 and later implement it over a
loaded store:

```php
// illustrative — needs kariricode/dotenv
use KaririCode\Configurator\ConfigurationBuilder;

$config = ConfigurationBuilder::create()
    ->withDotenv(new DotenvEnvironmentResolver($dotenv))
    ->withDirectory('/app/config')
    ->build();
```

withDotenv(EnvironmentResolver $resolver, bool $strict = true,
bool $systemFallback = true) composes the resolver with
SystemEnvironmentResolver unless $systemFallback is false: the store's
values take priority, the process environment fills the gaps.
withEnvInterpolation() takes a resolver without the fallback.

### 12.3 Contract Ownership (ADR-007)

```text
kariricode/contract ^2.11
├── Environment\EnvironmentResolver
├── Configuration\ValueProcessor
└── Configuration\ConfigProvider

kariricode/dotenv 4.5+
└── Integration\DotenvEnvironmentResolver      ← implements EnvironmentResolver

kariricode/configurator 7.1
└── every implementation and parameter is typed on the contracts above
```

## 13. Error Codes

Every exception implements the marker `Exception\ConfigurationException`,
extends the kariricode/exception base of the Configuration family, has one
code of its own, which its private constructor fixes (ADR-014), and is
created by a static named constructor with a code from block 2800–2899
under the prefix CFG (ADR-011): the message starts with `[CFG_<code>]`,
`getCode()` returns the integer and `$errorCode` the ConfigCode case.
Messages name files, keys, variables and types, never configuration
values. Rows marked *custom* are never raised by built-in components: they
are the vocabulary for user implementations of the extension contracts
(Loader, ConfigValidator, MergeStrategy).

| Code     | Class and named constructors | Raised by |
|----------|------------------------------|-----------|
| CFG_2800 | TypeMismatchException::atPath() | Configuration typed getters |
| CFG_2801 | ImmutableViolationException::afterLoading() | Configuration after seal() |
| CFG_2802 | InvalidSnapshotException | The tree cannot be published as an isolated snapshot |
| CFG_2810 | UnsupportedFormatException::noLoaderFor() | Configuration::load() |
| CFG_2811 | FileNotFoundException::atPath() | all loaders |
| CFG_2812 | FileUnreadableException::atPath() | all loaders |
| CFG_2813 | PathTraversalException::outsideBaseDirectory() | *custom* loaders that confine paths |
| CFG_2820 | ParseErrorException::unparseable(), jsonUnparseable(), iniUnparseable(), atLine(), and one per syntax rule | JSON, YAML, TOML and INI loaders |
| CFG_2821 | InvalidReturnTypeException::notAnArray() | PHP and JSON loaders |
| CFG_2822 | UnsupportedYamlFeatureException::anchor(), mergeKey(), alias(), typeTag(), tabIndentation(), multiLineQuotedScalar(), severalDocuments() | YamlLoader |
| CFG_2823 | UnsupportedTomlFeatureException::arrayOfTables(), multiLineString(), dateTime() | TomlLoader |
| CFG_2830 | UndefinedVariableException::withoutDefault() | EnvironmentProcessor (strict mode) |
| CFG_2831 | TypeCastFailedException::notAnInteger(), notAFloat(), notABoolean(), notJson(), notBase64(), fileUnreadable() | TypeCastProcessor |
| CFG_2840 | InvalidEncryptionKeyException::wrongLength() | EncryptedValueProcessor |
| CFG_2841 | DecryptionFailedException::notBase64(), tooShort(), rejected() | EncryptedValueProcessor |
| CFG_2842 | EncryptionFailedException::refusedByOpenSsl() | EncryptedValueProcessor::encrypt() |
| CFG_2850 | SchemaViolationsException::collected() | SchemaValidator, CompositeValidator |
| CFG_2851 | RequiredMissingException::atPath() | *custom* validators |
| CFG_2852 | TypeConstraintException::atPath() | *custom* validators |
| CFG_2860 | MergeException::conflict() | *custom* merge strategies |
| CFG_2861 | ProviderConflictException::namespaceTaken(), defaultOverlaps() | withProvider(), build() |

