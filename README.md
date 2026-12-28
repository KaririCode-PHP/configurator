# KaririCode Configurator

[![CI](https://github.com/KaririCode-PHP/configurator/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/configurator/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/configurator)](https://packagist.org/packages/kariricode/configurator)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Configuration from YAML, TOML, INI, JSON and PHP files, with interpolation, typed casts, schema checks and hot reload.

Loads PHP, JSON, YAML, INI and TOML files, merges them with environment overlays, interpolates `${VAR}`, applies type casts and decrypts `ENC(...)` values, validates the result against a schema, and serves it through typed dot-notation reads. Once sealed, a configuration is immutable.

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Environment interpolation](#environment-interpolation)
- [Value processors](#value-processors)
- [Providers and schema](#providers-and-schema)
- [Hot reload](#hot-reload)
- [Parsers](#parsers)
- [Bridges](#bridges)
- [Limits](#limits)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Features

- Five formats, with built-in YAML and TOML parsers (no symfony/yaml, no TOML library) that fail loudly on what they do not support.
- Typed reads: `getString()`, `getInt()`, `getFloat()`, `getBool()`, `getArray()`; `get()` and `has()` never throw.
- Environment overlays (`app.production.php` over `app.php`), recursive merge by default.
- A value processor chain run at seal time: `${VAR:default}` interpolation (strict by default), type prefixes (`int:`, `bool:`, `json:`, `file:`…) and AES-256-GCM `ENC(...)` values.
- Schema validation that reports every violation at once; config providers that declare their defaults and schema.
- Hot reload for long-running workers that keeps the last good configuration when a file breaks.
- PSR-11, PSR-14 and PSR-16 bridges; Dotenv integration through the contract's `EnvironmentResolver`.
- Coded exceptions (`CFG_2800`–`CFG_2861`) whose messages never carry configuration values.

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.11
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.0.3

## Installation

```bash
composer require kariricode/configurator
```

| Feature | Needs |
|---|---|
| `ENC(...)` values | `ext-openssl` |
| `CacheBridge` | a PSR-16 implementation (`psr/simple-cache`) |
| `EventDispatcherBridge`, reload events | a PSR-14 dispatcher (`psr/event-dispatcher`) |
| `.env` files | `kariricode/dotenv` 4.5 or later |

## Usage

After installing the package, save this example as `configuration.php` in the Composer project root and run `php -d zend.assertions=1 -d assert.exception=1 configuration.php`. No directory or external service is required; the assertions demonstrate typed reads from a sealed configuration.

```php
<?php

declare(strict_types=1);

use KaririCode\Configurator\ConfigurationBuilder;

require_once 'vendor/autoload.php';

$config = ConfigurationBuilder::create()
    ->withOverrides([
        'database' => ['host' => 'localhost'],
        'app' => ['debug' => false],
        'server' => ['port' => 8080],
    ])
    ->build();

assert($config->getString('database.host') === 'localhost');
assert($config->getBool('app.debug') === false);
assert($config->getInt('server.port') === 8080);
```

For file-based configuration, add `->withDirectory(__DIR__ . '/config')`, `->withEnvironment('production')` and, when interpolating environment variables, `->withEnvInterpolation()` before `->build()`. A directory loads its base files, sorted by name, then the overlays of the selected environment:

```text
config/
├── app.php              ← base
├── app.production.php   ← overlay, loads only with withEnvironment('production')
├── database.yaml        ← base
└── services.json        ← base
```

Base files have no dot before the extension; `<name>.<env>.<ext>` is an overlay and never loads for another environment, or without one. A glob pattern (`withDirectory('/config/*.php')`) loads every file it matches.

**Priority** (lowest to highest): provider defaults, directory files (base, then overlays), explicit files (`withFile()`), overrides (`withOverrides()`).

## Environment interpolation

```yaml
# config/database.yaml
database:
  host: ${DB_HOST}
  port: ${DB_PORT:5432}
  user: ${DB_USER:-app}
  url: ${DATABASE_URL:${DB_FALLBACK_URL:sqlite::memory:}}
```

| Syntax | Meaning |
|---|---|
| `${VAR}` | the variable; fails when undefined (strict mode) |
| `${VAR:default}` | the variable, or `default` |
| `${VAR:-default}` | the same, shell style |
| `${A:${B:fallback}}` | defaults nest |

Strict mode is the default: an undefined variable without a default stops the boot (`CFG_2830`) instead of becoming an empty string. The name ends at the first colon.

### Dotenv

kariricode/dotenv 4.5 and later implement the contract's `EnvironmentResolver` over a loaded store (ADR-010):

```php
// illustrative — needs kariricode/dotenv and an /app/.env file
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Integration\DotenvEnvironmentResolver;

$dotenv = new Dotenv('/app');
$dotenv->load();

$config = ConfigurationBuilder::create()
    ->withDotenv(new DotenvEnvironmentResolver($dotenv))
    ->withDirectory('/app/config')
    ->build();
```

The store's values win; variables it does not define come from the process (`$_ENV`, `$_SERVER`, `getenv()`) unless `systemFallback: false`.

### Resolvers

| Resolver | Source |
|---|---|
| `SystemEnvironmentResolver` | `$_ENV`, then `$_SERVER`, then `getenv()` (the default) |
| `InMemoryEnvironmentResolver` | a map, for tests and tools |
| `CompositeEnvironmentResolver` | several resolvers in priority order |
| `DotenvEnvironmentResolver` | a loaded `.env` store (kariricode/dotenv) |

Any `KaririCode\Contract\Environment\EnvironmentResolver` works, such as a vault client:

```php
// illustrative — VaultResolver is a resolver of your own
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Core\Environment\CompositeEnvironmentResolver;
use KaririCode\Configurator\Core\Environment\SystemEnvironmentResolver;

$resolver = new CompositeEnvironmentResolver(
    new VaultResolver($vaultClient),
    new DotenvEnvironmentResolver($dotenv),
    new SystemEnvironmentResolver(),
);

$config = ConfigurationBuilder::create()->withEnvInterpolation($resolver)->build();
```

## Value processors

Processors run at seal time, before validation, in the order they are added; each one's output is the next one's input.

```php
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Core\Processor\EncryptedValueProcessor;
use KaririCode\Configurator\Core\Processor\TypeCastProcessor;

$config = ConfigurationBuilder::create()
    ->withEnvInterpolation()                                    // ${VAR}
    ->withValueProcessor(new TypeCastProcessor())               // int:, bool:, json:
    ->withValueProcessor(new EncryptedValueProcessor($key))     // ENC(...)
    ->withDirectory('/app/config')
    ->build();
```

```text
"${HTTP_PORT}" → EnvironmentProcessor → "int:8080" → TypeCastProcessor → 8080
```

| Prefix | Result |
|---|---|
| `int:8080` | `8080`; a decimal integer within 64 bits, anything else fails |
| `float:3.14` | `3.14`; a decimal number (`1e3` included), anything else fails |
| `bool:true` | `true`; true, false, 1, 0, yes, no, on, off, any case |
| `json:{"a":1}` | `['a' => 1]` |
| `csv:a,b,c` | `['a', 'b', 'c']` |
| `base64:dGVzdA==` | `'test'` |
| `file:/run/secrets/db` | the file's contents, trimmed |
| `trim:`, `lower:`, `upper:` | the string, transformed |

A payload that does not convert fails with `CFG_2831`, and the message never repeats it. `registerCaster('hex', fn(string $v): int => hexdec($v))` adds a prefix.

### Encrypted values

```php
use KaririCode\Configurator\Core\Processor\EncryptedValueProcessor;

$encrypted = EncryptedValueProcessor::encrypt('s3cr3t_password', $key); // ENC(base64...)
```

```yaml
database:
  password: ENC(Ym9vdHN0cmFwLWtleS1oZXJl...)
```

AES-256-GCM (NIST SP 800-38D); the key is 32 raw bytes or 64 hex characters and belongs in the environment or a secrets manager. A tampered value fails (`CFG_2841`); it never decrypts to garbage.

## Providers and schema

Components declare their defaults and their schema through the contract's `ConfigProvider`:

```php
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Contract\Configuration\ConfigProvider;

final class CacheConfigProvider implements ConfigProvider
{
    public function namespace(): string { return 'cache'; }

    public function defaults(): array { return ['driver' => 'file', 'ttl' => 3600]; }

    public function schema(): array { return ['driver' => 'string', 'ttl' => 'int']; }
}

$config = ConfigurationBuilder::create()
    ->withProvider(new CacheConfigProvider())
    ->withOverrides(['cache' => ['driver' => 'redis'], 'app' => ['name' => 'shop']])
    ->withSchema(['app.name' => 'string', 'db.host' => '?string'])
    ->build();
```

Types are `string`, `int`, `float`, `bool`, `array`, `numeric`, `scalar` or a class name; a leading `?` makes a key optional. Provider schemas merge with `withSchema()` (the application wins on the same path) and still apply next to a custom validator. Every violation is reported in one `SchemaViolationsException` (`CFG_2850`) and in its `$violations`.

## Hot reload

```php
// illustrative — watches files under /app/config and needs your event dispatcher
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Integration\ReloadableConfiguration;

$config = new ReloadableConfiguration(
    watchFiles: ['/app/config/app.yaml', '/app/config/database.yaml'],
    builder: ConfigurationBuilder::create()->withDirectory('/app/config'),
    checkIntervalSec: 5.0,
    dispatcher: $eventDispatcher,
);

$config->getString('app.name'); // checks the files at most once per interval
```

`filemtime()` polling works on every platform and on container volumes. A rebuild completes before the swap, so readers never see a partial state. When a file breaks, the last good configuration stays, `ConfigReloadFailed` is dispatched once, and reads keep working; `checkAndReload()` and `forceReload()` rethrow the failure (ADR-012).

## Parsers

All parsers fail loudly: malformed files raise `ParseErrorException` (`CFG_2820`) with the file, and unsupported features `UnsupportedYamlFeatureException` (`CFG_2822`) or `UnsupportedTomlFeatureException` (`CFG_2823`).

**YAML** (subset of 1.2): block and flow collections, lists of objects, sequences at the parent key's indentation, multi-line flow collections; plain, single- and double-quoted scalars with the escape set; block scalars `|` and `>` with chomping and indentation indicators; integers in four radixes, `.inf`, `.nan`. Unsupported: anchors, aliases, merge keys, type tags, tab indentation, quoted scalars spanning lines, a flow collection as the whole document.

**TOML** (subset of 1.0): bare, quoted and dotted keys, tables, strings, overflow-checked integers, floats, booleans, arrays, single-line inline tables; invalid documents are rejected with the line. Unsupported: arrays of tables, multi-line strings, dates.

**INI**: PHP's `parse_ini_string()` with sections and typed values; dotted keys nest.

Details and the differential tests against PyYAML and tomllib: [SPEC §9](docs/spec/SPEC-CONFIGURATOR.md).

## Bridges

| Bridge | Requires | Purpose |
|---|---|---|
| `CacheBridge` | PSR-16 | caches the merged tree before processing, so no decrypted value reaches the cache |
| `EventDispatcherBridge` | PSR-14 | `ConfigLoaded`, `ConfigLoadError`, `ConfigSealed` |
| `ReloadableConfiguration` | optional PSR-14 | hot reload, `ConfigReloaded`, `ConfigReloadFailed` |
| `ContainerBridge` | — | a factory closure for any container |
| `ConfigurationProcessor` | `Processor` (kariricode/contract) | configuration as a pipeline step |

## Limits

- The YAML loader is a subset: anchors and aliases are not supported, and an unsupported feature fails with CFG_2822 instead of being guessed ([ADR-002](docs/adr/ADR-002-zero-dependency-yaml-parser.md)).
- A literal `${` in a value must be escaped, or it is read as interpolation ([ADR-004](docs/adr/ADR-004-env-interpolation.md)).
- Hot reload polls file modification times (every 5 s by default) instead of inotify, so a change is seen at the next poll, not at once ([ADR-006](docs/adr/ADR-006-hot-reload-decorator.md)).
- A reload that fails keeps the previous configuration and dispatches `ConfigReloadFailed`; the broken files are not rebuilt again until they change ([ADR-012](docs/adr/ADR-012-hot-reload-keeps-the-last-good-configuration.md)).
- A sealed configuration holds plain data: scalars, arrays, enum cases, `stdClass` records and `DateTimeImmutable`. Another object, a resource, a cycle, more than 64 nested containers or more than 100,000 values fails with CFG_2802 at `seal()` ([ADR-015](docs/adr/ADR-015-sealed-snapshots-hold-plain-data.md)).

## Errors

Every exception implements `KaririCode\Configurator\Exception\ConfigurationException`, so one `catch` covers the package, extends the kariricode/exception base of the Configuration family, and carries one code from block 2800–2899 (ADR-011): each code has its own final class, whose private constructor fixes it (ADR-014). Messages name files, keys, lines and types, never configuration values. Each named constructor states one rule and takes no text from its caller; what a handler reads is typed data, such as `ParseErrorException::$reason`, `$path`, `$lineNumber` and `$key` or `TypeCastFailedException::$type` (ADR-013).

| Code | Class and named constructors | Raised by |
|---|---|---|
| `CFG_2800` | `TypeMismatchException::atPath()` | typed reads |
| `CFG_2801` | `ImmutableViolationException::afterLoading()` | changes after `seal()`, or from inside a running load, merge or seal |
| `CFG_2802` | `InvalidSnapshotException::unsupportedValue()`, `circularReference()`, `depthExceeded()`, `budgetExceeded()` | `seal()`, `build()`; `load()` and `merge()` with a custom merge strategy |
| `CFG_2810` | `UnsupportedFormatException::noLoaderFor()` | `Configuration::load()` |
| `CFG_2811` | `FileNotFoundException::atPath()` | all loaders |
| `CFG_2812` | `FileUnreadableException::atPath()` | all loaders |
| `CFG_2813` | `PathTraversalException::outsideBaseDirectory()` | *custom* loaders that confine paths |
| `CFG_2820` | `ParseErrorException::unparseable()`, `jsonUnparseable()`, `iniUnparseable()`, `atLine()`, and one per syntax rule (`unterminatedArray()`, `badIndentation()`…) | JSON, YAML, TOML and INI loaders |
| `CFG_2821` | `InvalidReturnTypeException::notAnArray()` | PHP and JSON loaders |
| `CFG_2822` | `UnsupportedYamlFeatureException::anchor()`, `mergeKey()`, `alias()`, `typeTag()`, `tabIndentation()`, `multiLineQuotedScalar()` | YamlLoader |
| `CFG_2823` | `UnsupportedTomlFeatureException::arrayOfTables()`, `multiLineString()`, `dateTime()` | TomlLoader |
| `CFG_2830` | `UndefinedVariableException::withoutDefault()` | EnvironmentProcessor, strict mode |
| `CFG_2831` | `TypeCastFailedException::notAnInteger()`, `notAFloat()`, `notABoolean()`, `notJson()`, `notBase64()`, `fileUnreadable()` | TypeCastProcessor |
| `CFG_2840` | `InvalidEncryptionKeyException::wrongLength()` | EncryptedValueProcessor |
| `CFG_2841` | `DecryptionFailedException::notBase64()`, `tooShort()`, `rejected()` | EncryptedValueProcessor |
| `CFG_2842` | `EncryptionFailedException::refusedByOpenSsl()` | `EncryptedValueProcessor::encrypt()` |
| `CFG_2850` | `SchemaViolationsException::collected()` | SchemaValidator, CompositeValidator |
| `CFG_2851` | `RequiredMissingException::atPath()` | *custom* validators |
| `CFG_2852` | `TypeConstraintException::atPath()` | *custom* validators |
| `CFG_2860` | `MergeException::conflict()` | *custom* merge strategies |
| `CFG_2861` | `ProviderConflictException::namespaceTaken()`, `defaultOverlaps()` | `withProvider()`, `build()` |

*Custom* rows are never raised by built-in components; they are the vocabulary for your own `Loader`, `ConfigValidator` and `MergeStrategy`.

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). The [7.0.2 quality record (QD-V4103)](docs/quality/QD-V4103-COMPLIANCE.md) identifies measured CI and independent security revisions, the file-read correction, and the existing declaration. The [4.8.1 quality record (QD-V480)](docs/quality/QD-V480-COMPLIANCE.md) is historical; earlier records remain in [docs/quality](docs/quality). Admission requires current revision-bound evidence, not the declaration alone.

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | CFG 2800–2899 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 55 public types tagged `@api` are covered: within 7.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8.1 §32.3). A member to be removed is deprecated first, in a minor release, with its replacement named in its `@deprecated` tag, and goes in the next major. The 4 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The quality gates of KaririCode Specification 4.8.1 run through [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`) 1.14.0, which installs the toolchain pinned in `devkit.php` into `.kcode/` (ADR-009); [CONTRIBUTING.md](CONTRIBUTING.md) has the setup.

```bash
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer perf-cachegrind  # the instructions of a build and of the reads, where Valgrind is installed (ADR-013)
```

## Documentation

- [SPEC-CONFIGURATOR: KaririCode\Configurator 4.2](docs/spec/SPEC-CONFIGURATOR.md)
- [Architecture decision records](docs/adr) (15)
- [QD-V4103-COMPLIANCE: 7.0.2 quality record](docs/quality/QD-V4103-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/configurator](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/configurator](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/configurator 4.2.0](docs/quality/QD-V433-COMPLIANCE.md)
- [Deep Review — KaririCode Configurator V4.2](docs/DEEP-REVIEW-V4.2.md)

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/configurator/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
