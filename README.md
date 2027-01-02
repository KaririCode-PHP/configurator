# KaririCode Configurator

[![CI](https://github.com/KaririCode-PHP/configurator/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/configurator/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/configurator)](https://packagist.org/packages/kariricode/configurator)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.1)

Configuration from YAML, TOML, INI, JSON and PHP files, with interpolation, typed casts, schema checks and hot reload.

The settings of an application come from several places: files in different
formats, one set per environment, variables of the server, secrets, and defaults
of the packages it uses. This library joins them into one checked, read-only
configuration, and can stop the boot when something is missing or wrong. Use it to
give a web application or a command its settings per environment, keep encrypted
passwords next to ordinary settings, let a package declare its own defaults, or
change the settings of a running worker without a restart.

It works in any PHP 8.4 project, without a framework or a running service. The
YAML and TOML parsers are built in.

## Contents

- [Overview](#overview)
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

## Overview

A builder takes your sources in a fixed order of priority, merges them, replaces
variables, converts and decrypts values, checks the result against a schema and
seals it. After that your code reads settings by path, such as `database.host`,
with the type it expects, and nothing can change them.

| You want to | Use | See |
|---|---|---|
| keep production settings apart from development ones | environment overlays such as `app.production.php` | [Usage](#usage) |
| fail at boot when `DB_HOST` is not set | strict interpolation | [Environment interpolation](#environment-interpolation) |
| read variables from a `.env` file or a vault | an environment resolver | [Dotenv](#dotenv), [Resolvers](#resolvers) |
| commit a password in encrypted form | `ENC(...)` values | [Encrypted values](#encrypted-values) |
| read a secret mounted as a file | the `file:` prefix | [Value processors](#value-processors) |
| see every wrong or missing setting in one report | a schema | [Providers and schema](#providers-and-schema) |
| ship a package with its own default settings | a config provider | [Providers and schema](#providers-and-schema) |
| change settings in a long-running worker | hot reload | [Hot reload](#hot-reload) |

**Boundaries.** The application decides which files are trusted, holds the
encryption key and chooses the environment name. The library reads settings; it
does not write them back or store secrets for you. Reading `.env` files is the
work of [`kariricode/dotenv`](https://github.com/KaririCode-PHP/dotenv).

## Features

**Sources**

| Format | Read by | Choose it for |
|---|---|---|
| PHP | `require`, so the file is trusted code | values that are computed |
| YAML, a subset of 1.2 | built-in parser | nested settings people edit |
| TOML, a subset of 1.0 | built-in parser | strict typed settings |
| INI | PHP's own parser | flat sections |
| JSON | PHP's own parser | files that tools generate |

Another format is one class that implements `Loader`. Details:
[Parsers](#parsers).

- **Order and overlays.** Package defaults, directories, the files of the chosen
  environment, single files, then values set in code. [Usage](#usage)
- **Merging.** Key by key by default, with lists replaced whole; or a whole
  top-level section at a time; or your own `MergeStrategy`.
  [ADR-001](docs/adr/ADR-001-recursive-merge-default.md)

**Values**

- **Variables.** `${VAR}` with nested defaults, from the process, a `.env` store, a
  map for tests or several sources in order.
  [Environment interpolation](#environment-interpolation)
- **Conversion.** Prefixes turn text into integers, booleans, JSON, lists or the
  content of a file, and you can add your own. [Value processors](#value-processors)
- **Encryption.** AES-256-GCM values, decrypted when the configuration is sealed.
  [Encrypted values](#encrypted-values)

**Checks and reads**

- **Schema.** Types and required keys, with all violations in one failure; a
  validator of your own can run beside it.
  [Providers and schema](#providers-and-schema)
- **Typed reads.** String, integer, float, boolean and array, by path and with a
  default. A value that cannot be read as that type fails, with the path in the
  message. [Usage](#usage)
- **Immutable result.** A sealed configuration holds plain data and refuses
  changes. [ADR-003](docs/adr/ADR-003-seal-pattern-immutability.md)
- **Failures without secrets.** Each failure is a class with a code, and no message
  repeats a value. [Errors](#errors)

**In a running application**

- **Hot reload.** A worker rebuilds its settings when a watched file changes, and
  keeps the last good ones when the new file is broken.
  [Hot reload](#hot-reload)
- **Package defaults.** A component declares its settings and their types in a
  `ConfigProvider`. [Providers and schema](#providers-and-schema)
- **Integrations.** PSR-14 events, a PSR-16 cache for parsed files, a factory for a
  PSR-11 container and a step for `kariricode/processor-pipeline`, all optional.
  [Bridges](#bridges)

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.11
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0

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

After installing the package, save this example as `configuration.php` in the Composer project root and run `php -d zend.assertions=1 -d assert.exception=1 configuration.php`. It needs no file and no service. The assertions check the typed reads.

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

echo $config->getInt('server.port'), PHP_EOL; // 8080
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
| `SystemEnvironmentResolver` | `$_ENV`, then `$_SERVER`, then `getenv()` (the default); `HTTP_*` names and the other names of a request have a rule of their own ([Limits](#limits)) |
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
"${APP_PORT}" → EnvironmentProcessor → "int:8080" → TypeCastProcessor → 8080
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

**YAML** (subset of 1.2): block and flow collections, lists of objects, sequences at the parent key's indentation, multi-line flow collections, pairs without braces (`[home: /]`); plain, single- and double-quoted scalars with the escape set; block scalars `|` and `>` with chomping and indentation indicators; overflow-checked integers in four radixes, `.inf`, `.nan`; a repeated key is rejected. Unsupported: anchors, aliases, merge keys, tags, tab indentation, quoted scalars spanning lines, several documents in one file, a flow collection as the whole document.

**TOML** (subset of 1.0): bare, quoted and dotted keys, tables, strings, overflow-checked integers, floats, booleans, arrays, single-line inline tables; invalid documents are rejected with the line. Unsupported: arrays of tables, multi-line strings, dates.

**INI**: PHP's `parse_ini_string()` with sections and typed values; dotted keys nest. A `${NAME}` in a value reaches the interpolation, with or without quotes.

Details and the differential tests against PyYAML and tomllib: [SPEC §9](docs/spec/SPEC-CONFIGURATOR.md).

## Bridges

| Bridge | Requires | Purpose |
|---|---|---|
| `CacheBridge` | PSR-16 | caches the merged files as written; it runs no value processor, so `${VAR}` and `ENC(...)` stay unresolved ([Limits](#limits)) |
| `EventDispatcherBridge` | PSR-14 | `ConfigLoaded`, `ConfigLoadError`, `ConfigSealed` |
| `ReloadableConfiguration` | optional PSR-14 | hot reload, `ConfigReloaded`, `ConfigReloadFailed` |
| `ContainerBridge` | — | a factory closure for any container: one directory and an environment |
| `ConfigurationProcessor` | `Processor` (kariricode/contract) | configuration as a pipeline step |

Interpolation, casts and decryption run where you add them: in
`ConfigurationBuilder`, and so in `ReloadableConfiguration`. For a container that
needs them, register a closure that calls the builder.

## Limits

- The YAML loader is a subset: anchors (`&name`), aliases (`*name`), merge keys and tags (`!!type`, `!name`) are not supported and fail with CFG_2822, and an integer beyond 64 bits fails with CFG_2820 ([ADR-002](docs/adr/ADR-002-zero-dependency-yaml-parser.md)). Quote such a value to read it as text.
- A YAML number with a plus sign, or with an exponent and no dot, is text: `+12`, `1e3`. A typed read converts it; write `12` and `1.0e3` to have the number in the tree ([SPEC §9.1](docs/spec/SPEC-CONFIGURATOR.md)).
- Of two equal keys in a JSON file, or in one section of an INI file, PHP keeps the last without a word, and so does a second INI section with the same name. YAML and TOML files fail.
- In an INI file, PHP itself still replaces a `${NAME}` in a section name, in the brackets of a key or in an expression such as `${FLAGS} | 4`, with an empty string when it is undefined, and the unquoted name of a constant such as `PHP_VERSION`, except one that touches a reference (`${NAME}PHP_VERSION`), which stays text. Put a value with an apostrophe in double quotes: PHP ignores the rest of the file after one that nothing closes ([SPEC §9.3](docs/spec/SPEC-CONFIGURATOR.md)).
- With interpolation on, `${NAME}` in a value is always read as a variable: there is no escape for a literal one. Put such text in an environment variable, whose content is not read again ([ADR-004](docs/adr/ADR-004-env-interpolation.md)).
- A typed read of a missing path returns its default, which is `''`, `0`, `0.0`, `false` or `[]` when you give none, and a directory that does not exist loads nothing. Declare a schema for the keys the application cannot run without ([SPEC §4](docs/spec/SPEC-CONFIGURATOR.md)). A required key that is present with a null value, such as `password:` in YAML, passes the schema.
- `TypeCastProcessor` also converts a value that came from an environment variable, and `file:` reads any file the process can read. Add it only when the variables come from a trusted source ([ADR-005](docs/adr/ADR-005-value-processor-chain.md)).
- PHP gives request headers names that start with `HTTP_`, and the other parts of a request names such as `CONTENT_TYPE`, `QUERY_STRING`, `REMOTE_ADDR`, `SERVER_NAME` and `PHP_AUTH_USER`, so `SystemEnvironmentResolver` reads such a name only from the process or from what a `.env` loader wrote in `$_ENV`, never from a header or from `$_SERVER`. Avoid these names all the same: a value that only a loader wrote counts as undefined when a header of the same name holds the same text, or any text where `filter.default` is not `unsafe_raw`, and under plain CGI the headers are the process environment.
- `CacheBridge`, `EventDispatcherBridge`, `ContainerBridge` and `ConfigurationProcessor` run no value processors. The cache keeps the content of the files, plaintext secrets included, and shows an edit only after the TTL or `invalidate()` ([SPEC §12](docs/spec/SPEC-CONFIGURATOR.md)).
- Hot reload sees only the files you list: not a new file in the directory, a deleted one or a changed environment variable. Without a dispatcher, a reload that fails during a read is silent ([ADR-012](docs/adr/ADR-012-hot-reload-keeps-the-last-good-configuration.md)).
- Hot reload polls file modification times (every 5 s by default) instead of inotify, so a change is seen at the next poll, not at once ([ADR-006](docs/adr/ADR-006-hot-reload-decorator.md)). Where `opcache.restrict_api` keeps the application from calling OPcache, a changed PHP file can keep its old values until OPcache checks the file itself; a CLI worker needs `opcache.revalidate_freq=0` or a restart for that.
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
| `CFG_2822` | `UnsupportedYamlFeatureException::anchor()`, `mergeKey()`, `alias()`, `typeTag()`, `tabIndentation()`, `multiLineQuotedScalar()`, `severalDocuments()` | YamlLoader |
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

This revision declares KaririCode Specification 4.11.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4111-COMPLIANCE](docs/quality/QD-V4111-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | CFG 2800–2899 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 55 public types tagged `@api` are covered: within 7.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.1 §32.3). A member to be removed is deprecated first, in a minor release, with its replacement named in its `@deprecated` tag, and goes in the next major. The 4 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

7.1.0 makes four exceptions. The first is for security, and the others correct wrong results:

- `SystemEnvironmentResolver` no longer reads a name that starts with `HTTP_` from the request or from `$_SERVER`. Unless the process or `$_ENV` has it, such a variable is undefined, which fails the build in strict mode (`UndefinedVariableException`, 2830): rename it, or write it in `$_ENV` ([Limits](#limits), [ADR-004](docs/adr/ADR-004-env-interpolation.md)).
- YAML that 7.0.1 read as something else fails. An integer beyond 64 bits (`ParseErrorException`, 2820) became the largest or the smallest integer. An anchor, an alias or a merge key that 7.0.1 did not see, inside `[...]` or `{...}`, on a key or on a nested item, and a tag with one `!` anywhere (`UnsupportedYamlFeatureException`, 2822) became text. Put such a value in quotes to read it as text ([ADR-002](docs/adr/ADR-002-zero-dependency-yaml-parser.md)).
- In an INI file, `${NAME}` reaches the interpolation, as in the other formats; in 7.0.1 PHP replaced it first. In strict mode, an undefined variable without a default fails the build (`UndefinedVariableException`, 2830) and is no longer an empty string: write `${NAME:}` to keep that. Without interpolation `${NAME}` stays text: call `withEnvInterpolation()` if you counted on PHP to replace it ([ADR-008](docs/adr/ADR-008-ini-and-toml-loaders.md)).
- A `file:` value fails (`TypeCastFailedException`, 2831) also when the file is there but cannot be opened. 7.0.1 gave an empty string. When the read fails after the file was opened, the value is still what was read until then, such as an empty string ([ADR-005](docs/adr/ADR-005-value-processor-chain.md)).

They did not wait for 8.0, because a setting belongs to the application and not to a request, and because an application could start with a value that its files do not hold.

7.2.0 makes two more, for the same reasons:

- `SystemEnvironmentResolver` treats the other names of a request, such as `CONTENT_TYPE`, `QUERY_STRING`, `REMOTE_ADDR`, `SERVER_NAME` and `PHP_AUTH_USER`, like those that start with `HTTP_` ([ADR-004](docs/adr/ADR-004-env-interpolation.md)).
- A YAML file with a key twice in one mapping (`ParseErrorException`, 2820) or with several documents (`UnsupportedYamlFeatureException`, 2822) fails. 7.1.1 kept the last of the two values, and merged the documents. In a flow sequence, `[home: /]` is a mapping with one key and no longer the text `home: /` ([ADR-002](docs/adr/ADR-002-zero-dependency-yaml-parser.md)).

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), which installs the versions that `devkit.php` pins and runs them with the configs at the root of this repository ([ADR-009](docs/adr/ADR-009-toolchain-through-kcode.md)). Install once the `kcode` release that [ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then:

```bash
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
composer perf-cachegrind  # the instructions of a build and of the reads, where Valgrind is installed (ADR-013)
```

[CONTRIBUTING.md](CONTRIBUTING.md) describes the setup and each gate.

## Documentation

- [SPEC-CONFIGURATOR: KaririCode\Configurator 7.1](docs/spec/SPEC-CONFIGURATOR.md)
- [Architecture decision records](docs/adr) (15)
- [Snapshot isolation: local benchmark](docs/ARFA-SNAPSHOT-BENCHMARK.md)
- [QD-V4111-COMPLIANCE: kariricode/configurator 7.2.0](docs/quality/QD-V4111-COMPLIANCE.md)
- [QD-V4110-COMPLIANCE: kariricode/configurator 7.1.0](docs/quality/QD-V4110-COMPLIANCE.md)
- [QD-V4103-COMPLIANCE: an earlier candidate of 7.1.0](docs/quality/QD-V4103-COMPLIANCE.md)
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
