<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Exception;

use KaririCode\Configurator\Exception\UnsupportedYamlFeatureException;
use KaririCode\Configurator\Exception\UnsupportedTomlFeatureException;
use KaririCode\Configurator\Exception\UnsupportedFormatException;
use KaririCode\Configurator\Exception\UndefinedVariableException;
use KaririCode\Configurator\Exception\TypeMismatchException;
use KaririCode\Configurator\Exception\TypeConstraintException;
use KaririCode\Configurator\Exception\TypeCastFailedException;
use KaririCode\Configurator\Exception\SchemaViolationsException;
use KaririCode\Configurator\Exception\ProviderConflictException;
use KaririCode\Configurator\Exception\RequiredMissingException;
use KaririCode\Configurator\Exception\PathTraversalException;
use KaririCode\Configurator\Exception\ParseErrorException;
use KaririCode\Configurator\Exception\InvalidReturnTypeException;
use KaririCode\Configurator\Exception\InvalidSnapshotException;
use KaririCode\Configurator\Exception\InvalidEncryptionKeyException;
use KaririCode\Configurator\Exception\ImmutableViolationException;
use KaririCode\Configurator\Exception\FileUnreadableException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Exception\EncryptionFailedException;
use KaririCode\Configurator\Exception\DecryptionFailedException;
use KaririCode\Configurator\Exception\ConfigCode;
use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Exception\MergeException;
use KaririCode\Contract\Exception\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExceptionTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(): ConfigurationException, ConfigCode, string}>
     */
    public static function exceptions(): iterable
    {
        yield 'type mismatch' => [static fn(): TypeMismatchException => TypeMismatchException::atPath('app.port', 'int', 'array'), ConfigCode::TypeMismatch, '[CFG_2800] Type mismatch at "app.port": expected int, got array.'];
        yield 'immutable violation' => [static fn(): ImmutableViolationException => ImmutableViolationException::afterLoading(), ConfigCode::ImmutableViolation, '[CFG_2801] Configuration is immutable after loading completes.'];
        yield 'snapshot unsupported value' => [static fn(): InvalidSnapshotException => InvalidSnapshotException::unsupportedValue(), ConfigCode::InvalidSnapshot, '[CFG_2802] Configuration snapshot contains an unsupported value.'];
        yield 'snapshot reference cycle' => [static fn(): InvalidSnapshotException => InvalidSnapshotException::circularReference(), ConfigCode::InvalidSnapshot, '[CFG_2802] Configuration snapshot contains a circular reference.'];
        yield 'snapshot depth limit' => [static fn(): InvalidSnapshotException => InvalidSnapshotException::depthExceeded(), ConfigCode::InvalidSnapshot, '[CFG_2802] Configuration snapshot exceeds its maximum container depth.'];
        yield 'unsupported format' => [static fn(): UnsupportedFormatException => UnsupportedFormatException::noLoaderFor('xml'), ConfigCode::UnsupportedFormat, '[CFG_2810] No loader registered for extension: "xml".'];
        yield 'file not found' => [static fn(): FileNotFoundException => FileNotFoundException::atPath('/app/config.php'), ConfigCode::FileNotFound, '[CFG_2811] Configuration file not found: "/app/config.php".'];
        yield 'file unreadable' => [static fn(): FileUnreadableException => FileUnreadableException::atPath('/app/config.php'), ConfigCode::FileUnreadable, '[CFG_2812] Configuration file is not readable: "/app/config.php".'];
        yield 'path traversal' => [static fn(): PathTraversalException => PathTraversalException::outsideBaseDirectory('../../etc/passwd'), ConfigCode::PathTraversal, '[CFG_2813] Path traversal detected: "../../etc/passwd".'];
        yield 'invalid return type' => [static fn(): InvalidReturnTypeException => InvalidReturnTypeException::notAnArray('/app/config.php', 'string'), ConfigCode::InvalidReturnType, '[CFG_2821] Configuration file "/app/config.php" must hold an array, got string.'];
        yield 'undefined variable' => [static fn(): UndefinedVariableException => UndefinedVariableException::withoutDefault('DB_HOST'), ConfigCode::UndefinedVariable, '[CFG_2830] Undefined environment variable: "DB_HOST". Provide a default value with ${DB_HOST:default} or define the variable in your environment.'];
        yield 'unparseable' => [static fn(): ParseErrorException => ParseErrorException::unparseable('/app/config.toml', ParseErrorException::atLine(ParseErrorException::unterminatedArray(), 4)), ConfigCode::ParseError, '[CFG_2820] Failed to parse "/app/config.toml": unterminated array on line 4.'];
        yield 'JSON unparseable' => [static fn(): ParseErrorException => ParseErrorException::jsonUnparseable('/app/config.json', new \JsonException('Syntax error')), ConfigCode::ParseError, '[CFG_2820] Failed to parse "/app/config.json": not valid JSON.'];
        yield 'INI unparseable' => [static fn(): ParseErrorException => ParseErrorException::iniUnparseable('/app/config.ini', 2), ConfigCode::ParseError, '[CFG_2820] Failed to parse "/app/config.ini": not valid INI syntax on line 2.'];
        yield 'INI unparseable, no line' => [static fn(): ParseErrorException => ParseErrorException::iniUnparseable('/app/config.ini', 0), ConfigCode::ParseError, '[CFG_2820] Failed to parse "/app/config.ini": not valid INI syntax.'];
        yield 'YAML anchor' => [static fn(): UnsupportedYamlFeatureException => UnsupportedYamlFeatureException::anchor(3), ConfigCode::UnsupportedYamlFeature, '[CFG_2822] Unsupported YAML feature at line 3: YAML anchors (&name) are not supported. Use PHP format for advanced YAML features, or remove the unsupported syntax.'];
        yield 'TOML array of tables' => [static fn(): UnsupportedTomlFeatureException => UnsupportedTomlFeatureException::arrayOfTables(7), ConfigCode::UnsupportedTomlFeature, '[CFG_2823] Unsupported TOML feature at line 7: TOML arrays of tables ([[table]]) are not supported. Use PHP format for advanced TOML features, or remove the unsupported syntax.'];
        yield 'cast to int' => [static fn(): TypeCastFailedException => TypeCastFailedException::notAnInteger(), ConfigCode::TypeCastFailed, "[CFG_2831] Type cast to 'int' failed: not a decimal integer within the 64-bit range."];
        yield 'cast of an unreadable file' => [static fn(): TypeCastFailedException => TypeCastFailedException::fileUnreadable(), ConfigCode::TypeCastFailed, "[CFG_2831] Type cast to 'file' failed: the file is not readable."];
        yield 'ciphertext rejected' => [static fn(): DecryptionFailedException => DecryptionFailedException::rejected(), ConfigCode::DecryptionFailed, '[CFG_2841] Configuration value decryption failed: invalid key, corrupted data, or tampered ciphertext.'];
        yield 'encryption refused' => [static fn(): EncryptionFailedException => EncryptionFailedException::refusedByOpenSsl(), ConfigCode::EncryptionFailed, '[CFG_2842] Configuration value encryption failed: OpenSSL could not encrypt the value.'];
        yield 'invalid encryption key' => [static fn(): InvalidEncryptionKeyException => InvalidEncryptionKeyException::wrongLength(), ConfigCode::InvalidEncryptionKey, '[CFG_2840] Encryption key must be 32 bytes (256 bits). Provide raw 32 bytes or 64 hex characters.'];
        yield 'schema violations' => [static fn(): SchemaViolationsException => SchemaViolationsException::collected(["Missing required key: 'app.name'."]), ConfigCode::SchemaViolations, "[CFG_2850] Configuration validation failed (1 violation(s)): Missing required key: 'app.name'.."];
        yield 'required missing' => [static fn(): RequiredMissingException => RequiredMissingException::atPath('app.name'), ConfigCode::RequiredMissing, '[CFG_2851] Required configuration key missing: "app.name".'];
        yield 'type constraint' => [static fn(): TypeConstraintException => TypeConstraintException::atPath('app.port', 'int', 'string'), ConfigCode::TypeConstraint, '[CFG_2852] Type constraint failed at "app.port": expected int, got string.'];
        yield 'merge conflict' => [static fn(): MergeException => MergeException::conflict('database.options', 'string', 'array'), ConfigCode::MergeConflict, '[CFG_2860] Merge conflict at "database.options": cannot merge string with array.'];
        yield 'provider namespace taken' => [static fn(): ProviderConflictException => ProviderConflictException::namespaceTaken('cache.redis', 'cache'), ConfigCode::ProviderConflict, '[CFG_2861] Config provider namespace "cache.redis" overlaps "cache", already registered.'];
        yield 'provider default overlaps' => [static fn(): ProviderConflictException => ProviderConflictException::defaultOverlaps('db', 'pool.max', 'pool'), ConfigCode::ProviderConflict, '[CFG_2861] Config provider "db" declares the default "pool.max" inside or around "pool".'];
    }

    /**
     * @param \Closure(): ConfigurationException $build
     */
    #[DataProvider('exceptions')]
    #[Test]
    public function everyFactoryCarriesItsCodeAndMessage(\Closure $build, ConfigCode $code, string $message): void
    {
        $exception = $build();

        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame($message, $exception->getMessage());
        self::assertInstanceOf(Configuration::class, $exception);
    }

    #[Test]
    public function everyCodeHasAFactory(): void
    {
        $covered = array_map(static fn(array $case): ConfigCode => $case[1], iterator_to_array(self::exceptions(), false));

        self::assertSame([], array_values(array_diff(
            array_map(static fn(ConfigCode $code): string => $code->name, ConfigCode::cases()),
            array_map(static fn(ConfigCode $code): string => $code->name, $covered),
        )));
    }

    #[Test]
    public function codesComeFromTheRegisteredBlock(): void
    {
        self::assertSame('CFG', ConfigCode::prefix());
        self::assertSame(2800, ConfigCode::block()->first);
        self::assertSame(2899, ConfigCode::block()->last);
    }

    #[Test]
    public function parseFailuresKeepTheirReason(): void
    {
        $inner = ParseErrorException::atLine(ParseErrorException::invalidKey(), 4);
        $outer = ParseErrorException::unparseable('/app/config.toml', $inner);

        self::assertSame('invalid key on line 4', $inner->reason);
        self::assertSame('invalid key on line 4', $outer->reason);
        self::assertSame($inner, $outer->getPrevious());
    }

    #[Test]
    public function aSyntaxErrorCarriesTheFileTheLineAndTheKey(): void
    {
        $rule = ParseErrorException::duplicateKey('database.host');
        $onLine = ParseErrorException::atLine($rule, 7);
        $outer = ParseErrorException::unparseable('/app/config.toml', $onLine);

        self::assertSame(['', 0, 'database.host'], [$rule->path, $rule->lineNumber, $rule->key]);
        self::assertSame(['duplicate key "database.host" on line 7', 7, 'database.host', $rule], [$onLine->reason, $onLine->lineNumber, $onLine->key, $onLine->getPrevious()]);
        self::assertSame(['/app/config.toml', 7, 'database.host', $onLine], [$outer->path, $outer->lineNumber, $outer->key, $outer->getPrevious()]);
        self::assertSame('/app/config.yaml', FileNotFoundException::atPath('/app/config.yaml')->path);
        self::assertSame(3, UnsupportedYamlFeatureException::alias(3)->lineNumber);
        self::assertSame(12, ParseErrorException::unterminatedFlowCollection(12)->lineNumber);
        self::assertSame('bad indentation', ParseErrorException::badIndentation(null)->reason);
        self::assertSame(['bad indentation at the key "db"', 'db'], [ParseErrorException::badIndentation('db')->reason, ParseErrorException::badIndentation('db')->key]);
    }

    #[Test]
    public function whatAHandlerReadsIsTypedData(): void
    {
        $mismatch = TypeMismatchException::atPath('app.port', 'int', 'array');
        $conflict = MergeException::conflict('database.options', 'string', 'array');
        $json = new \JsonException('Syntax error');

        self::assertSame(['app.port', 'int', 'array'], [$mismatch->path, $mismatch->expected, $mismatch->actual]);
        self::assertSame(['database.options', 'string', 'array'], [$conflict->path, $conflict->baseType, $conflict->sourceType]);
        self::assertSame('DB_HOST', UndefinedVariableException::withoutDefault('DB_HOST')->variable);
        self::assertSame(
            ['int', 'float', 'bool', 'json', 'base64', 'file'],
            [TypeCastFailedException::notAnInteger()->type, TypeCastFailedException::notAFloat()->type, TypeCastFailedException::notABoolean()->type, TypeCastFailedException::notJson($json)->type, TypeCastFailedException::notBase64()->type, TypeCastFailedException::fileUnreadable()->type],
        );
        self::assertSame($json, TypeCastFailedException::notJson($json)->getPrevious());
        self::assertSame($json, ParseErrorException::jsonUnparseable('/app/config.json', $json)->getPrevious());
    }

    #[Test]
    public function aSchemaFailureListsEveryViolation(): void
    {
        $violations = ['first', 'second', 'third', 'fourth', 'fifth', 'sixth'];
        $exception = SchemaViolationsException::collected($violations);

        self::assertSame($violations, $exception->violations);
        self::assertSame('[CFG_2850] Configuration validation failed (6 violation(s)): first; second; third; fourth; fifth.', $exception->getMessage());
        self::assertSame(['Missing required key: app.name'], RequiredMissingException::atPath('app.name')->violations);
        self::assertSame(['Type constraint: app.port expected int, got string'], TypeConstraintException::atPath('app.port', 'int', 'string')->violations);
    }

    #[Test]
    public function identifiersAreQuotedWithControlCharactersNeutralised(): void
    {
        $message = TypeMismatchException::atPath("app\nport", 'int', 'array')->getMessage();

        self::assertStringNotContainsString("\n", $message);
        self::assertStringContainsString('"app\\nport"', $message);
    }
}
