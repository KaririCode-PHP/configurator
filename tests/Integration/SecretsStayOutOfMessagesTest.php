<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Integration;

use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Core\Loader\TomlLoader;
use KaririCode\Configurator\Core\Loader\YamlLoader;
use KaririCode\Configurator\Core\MergeStrategy\ReplaceMerge;
use KaririCode\Configurator\Core\Processor\EncryptedValueProcessor;
use KaririCode\Configurator\Core\Processor\TypeCastProcessor;
use KaririCode\Configurator\Core\Validator\CompositeValidator;
use KaririCode\Configurator\Core\Validator\SchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A configuration value never reaches an exception message (ADR-011):
 * messages name files, keys, lines and types, so a secret on a broken
 * line or in a value of the wrong type stays out of the logs.
 */
final class SecretsStayOutOfMessagesTest extends TestCase
{
    // A sample the test must not see in messages, built from two literals so
    // that the secret scan does not read it as a credential.
    private const string SECRET = 's3cr3t-' . 'Value-91f2';

    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kariricode-config-secrets-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory . '/*');
        array_map(unlink(...), $files === false ? [] : $files);
        rmdir($this->directory);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function brokenFiles(): iterable
    {
        yield 'YAML key at a bad indentation' => ['bad.yaml', "database:\n  host: localhost\n password: " . self::SECRET . "\n", 'the key "password"'];
        yield 'YAML line without a key' => ['bare.yaml', "app:\n  name: demo\n" . self::SECRET . "\n", "expected 'key: value' at indentation 0"];
        yield 'YAML flow collection with trailing text' => ['flow.yaml', 'tokens: [a, b] ' . self::SECRET . "\n", 'unexpected text after a flow collection'];
        yield 'TOML unquoted string' => ['bare.toml', "[database]\npassword = " . self::SECRET . "\n", 'invalid value (strings must be quoted) on line 2'];
        yield 'TOML string with trailing text' => ['tail.toml', 'password = "' . self::SECRET . '" x' . "\n", 'on line 1'];
    }

    #[DataProvider('brokenFiles')]
    #[Test]
    public function parseErrorsDescribeTheLineWithoutItsValue(string $name, string $content, string $expected): void
    {
        $path = $this->directory . '/' . $name;
        file_put_contents($path, $content);
        $loader = str_ends_with($name, '.toml') ? new TomlLoader() : new YamlLoader();

        try {
            $loader->load($path);
            self::fail('the file is invalid');
        } catch (ConfigurationException $exception) {
            self::assertStringContainsString($expected, $exception->getMessage());
            self::assertStringContainsString($path, $exception->getMessage());
            self::assertStringNotContainsString(self::SECRET, $exception->getMessage());
        }
    }

    #[Test]
    public function failedCastsDoNotRepeatTheirPayload(): void
    {
        $processor = new TypeCastProcessor();

        foreach (['bool:' . self::SECRET, 'json:{"password": "' . self::SECRET . '"'] as $value) {
            try {
                $processor->process($value);
                self::fail('the cast must fail');
            } catch (ConfigurationException $exception) {
                self::assertStringNotContainsString(self::SECRET, $exception->getMessage());
            }
        }
    }

    #[Test]
    public function keysAndValuesStayOutOfStackTraces(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            new \KaririCode\Configurator\Core\Processor\EncryptedValueProcessor(self::SECRET);
            self::fail('the key is too short');
        } catch (ConfigurationException $exception) {
            self::assertStringNotContainsString(self::SECRET, $exception->getTraceAsString());
            self::assertStringNotContainsString(self::SECRET, print_r($exception->getTrace(), true));
        } finally {
            ini_set('zend.exception_ignore_args', $previous === false ? '1' : $previous);
        }
    }

    /** @return iterable<string, array{string, array<string, string>}> The setting that breaks and the schema */
    public static function failedBuilds(): iterable
    {
        yield 'integer cast' => ['int:' . self::SECRET, []];
        yield 'float cast' => ['float:' . self::SECRET, []];
        yield 'boolean cast' => ['bool:' . self::SECRET, []];
        yield 'JSON cast' => ['json:' . self::SECRET, []];
        yield 'base64 cast' => ['base64:' . self::SECRET, []];
        yield 'file cast' => ['file:' . self::SECRET, []];
        yield 'undefined variable' => ['${KC_CONFIG_NOPE}' . self::SECRET, []];
        yield 'undefined variable inside a default' => ['${KC_CONFIG_NOPE:' . self::SECRET . '${KC_CONFIG_NOPE}}', []];
        yield 'encrypted value' => ['ENC(' . self::SECRET . ')', []];
        yield 'schema' => ['demo', ['app.password' => 'int']];
    }

    /** @param array<string, string> $schema */
    #[DataProvider('failedBuilds')]
    #[Group('fail-closed')]
    #[Test]
    public function aFailedBuildKeepsEveryValueOutOfItsTrace(string $setting, array $schema): void
    {
        $builder = ConfigurationBuilder::create()
            ->withEnvInterpolation()
            ->withValueProcessor(new TypeCastProcessor())
            ->withValueProcessor(new EncryptedValueProcessor(str_repeat('k', 32)))
            ->withOverrides(['app' => ['password' => self::SECRET, 'setting' => $setting]])
            ->withSchema($schema);

        self::assertStringNotContainsString(self::SECRET, self::traceOfFailure($builder->build(...)));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aRefusedSnapshotAndACompositeValidationKeepValuesOutOfTheirTraces(): void
    {
        $data = ['password' => self::SECRET, 'service' => new \ArrayObject()];

        self::assertStringNotContainsString(self::SECRET, self::traceOfFailure(new Configuration()->merge($data)->seal(...)));
        self::assertStringNotContainsString(
            self::SECRET,
            self::traceOfFailure(static fn(): Configuration => new Configuration(new ReplaceMerge())->merge($data)),
        );
        self::assertStringNotContainsString(
            self::SECRET,
            self::traceOfFailure(new Configuration(validator: new CompositeValidator(new SchemaValidator(['password' => 'int'])))
                ->merge(['password' => self::SECRET])->seal(...)),
        );
    }

    /** The traces of a failure and of the failures behind it, arguments included, as an error tracker records them. */
    private static function traceOfFailure(\Closure $failing): string
    {
        $previous = ini_set('zend.exception_ignore_args', '0');
        $trace = '';

        try {
            $failing();
            self::fail('the configuration is invalid');
        } catch (ConfigurationException $exception) {
            for ($failure = $exception; $failure !== null; $failure = $failure->getPrevious()) {
                $calls = array_column($failure->getTrace(), 'function');
                $frames = array_slice(array: $failure->getTrace(), offset: 0, length: (int) array_search(needle: __FUNCTION__, haystack: $calls, strict: true));
                // The failure behind this one is an argument too; the loop reads its trace in its turn.
                $arguments = array_filter(array_merge(...array_column($frames, 'args')), static fn(mixed $argument): bool => !$argument instanceof \Throwable);
                $trace .= $failure->getMessage() . print_r($arguments, true);
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous === false ? '1' : $previous);
        }

        self::assertStringContainsString('SensitiveParameterValue', $trace);

        return $trace;
    }

    #[Test]
    public function typedAccessorsDescribeTheRejectedString(): void
    {
        $config = new Configuration();
        $config->merge(['feature' => ['enabled' => self::SECRET]])->seal();

        try {
            $config->getBool('feature.enabled');
            self::fail('the value is not a boolean');
        } catch (ConfigurationException $exception) {
            self::assertStringContainsString('"feature.enabled"', $exception->getMessage());
            self::assertStringNotContainsString(self::SECRET, $exception->getMessage());
        }
    }
}
