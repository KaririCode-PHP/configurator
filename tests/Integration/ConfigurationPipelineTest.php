<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Integration;

use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Contract\Loader;
use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Exception\SchemaViolationsException;
use KaririCode\Configurator\Exception\UndefinedVariableException;
use KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver;
use KaririCode\Configurator\Core\Validator\SchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConfigurationPipelineTest extends TestCase
{
    private string $fixturesPath;

    protected function setUp(): void
    {
        $this->fixturesPath = dirname(__DIR__) . '/Fixture/Config';
    }

    // ── Multi-Format Loading ─────────────────────────────────────────────

    #[Test]
    public function loadsPhpJsonYamlAndMerges(): void
    {
        $config = new Configuration();
        $config->load($this->fixturesPath . '/app.php');
        $config->load($this->fixturesPath . '/services.json');
        $config->load($this->fixturesPath . '/logging.yaml');
        $config->seal();

        // From PHP
        self::assertSame('TestApp', $config->getString('app.name'));
        self::assertTrue($config->getBool('app.debug'));
        self::assertSame(8080, $config->getInt('app.port'));

        // From JSON
        self::assertSame('smtp', $config->getString('services.mailer.transport'));
        self::assertSame(587, $config->getInt('services.mailer.port'));

        // From YAML
        self::assertSame('info', $config->getString('logging.level'));
        self::assertTrue($config->getBool('security.rate_limit.enabled'));
        self::assertSame(60, $config->getInt('security.rate_limit.requests_per_minute'));
    }

    // ── Environment Cascade ──────────────────────────────────────────────

    #[Test]
    public function environmentCascadeOverrides(): void
    {
        $config = ConfigurationBuilder::create()
            ->withDirectory($this->fixturesPath)
            ->withEnvironment('production')
            ->build();

        // Base values from app.php
        self::assertSame('TestApp', $config->getString('app.name'));
        self::assertSame(8080, $config->getInt('app.port'));

        // Overridden by app.production.php
        self::assertFalse($config->getBool('app.debug'));
        self::assertSame('db.prod.example.com', $config->getString('database.host'));
        self::assertSame('redis', $config->getString('cache.driver'));
    }

    // ── Schema Validation Pipeline ───────────────────────────────────────

    #[Test]
    public function schemaValidationAtSealTime(): void
    {
        $validator = new SchemaValidator([
            'app.name' => 'string',
            'app.debug' => 'bool',
            'database.host' => 'string',
            'database.port' => 'int',
        ]);

        $config = new Configuration(validator: $validator);
        $config->load($this->fixturesPath . '/app.php');
        $config->seal();

        self::assertSame('TestApp', $config->getString('app.name'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConfigurationThatBreaksItsSchemaIsNotSealed(): void
    {
        $config = new Configuration(validator: new SchemaValidator(['database.host' => 'string', 'database.port' => 'int']));
        $config->merge(['database' => ['port' => 'unknown']]);

        try {
            $config->seal();
            self::fail('A configuration that breaks its schema was sealed.');
        } catch (SchemaViolationsException $exception) {
            self::assertSame(["Missing required key: 'database.host'.", "Type mismatch at 'database.port': expected int, got string."], $exception->violations);
        }

        $config->merge(['database' => ['host' => 'localhost', 'port' => 3306]])->seal();
        self::assertSame(3306, $config->getInt('database.port'));
    }

    // ── Immutability After Seal ──────────────────────────────────────────

    #[Test]
    public function sealedConfigIsReadOnly(): void
    {
        $config = ConfigurationBuilder::create()
            ->withFile($this->fixturesPath . '/app.php')
            ->build();

        // Reads work
        self::assertSame('TestApp', $config->getString('app.name'));

        // Writes throw
        $this->expectException(ConfigurationException::class);
        $config->merge(['new' => 'data']);
    }

    // ── Custom Loader Registration ───────────────────────────────────────

    #[Test]
    public function customLoaderForNewFormat(): void
    {
        $iniLoader = new class implements Loader {
            public function load(string $path): array
            {
                $data = parse_ini_file($path, true);

                return $data !== false ? $data : [];
            }

            public function supports(string $extension): bool
            {
                return $extension === 'ini';
            }
        };

        // Create a temp .ini file
        $tempFile = sys_get_temp_dir() . '/ini_' . bin2hex(random_bytes(4)) . '.ini';
        file_put_contents($tempFile, "[section]\nkey=value\ncount=42\n");

        try {
            $config = new Configuration();
            $config->registerLoader($iniLoader, 'ini');
            $config->load($tempFile);

            self::assertSame('value', $config->get('section.key'));
            self::assertSame('42', $config->get('section.count'));
        } finally {
            unlink($tempFile);
        }
    }

    // ── Programmatic Overrides ───────────────────────────────────────────

    #[Test]
    public function programmaticOverridesApplyLast(): void
    {
        $config = ConfigurationBuilder::create()
            ->withFile($this->fixturesPath . '/app.php')
            ->withOverrides([
                'app' => ['name' => 'CLI-Override', 'extra' => 'cli-only'],
            ])
            ->build();

        self::assertSame('CLI-Override', $config->getString('app.name'));
        self::assertSame('cli-only', $config->getString('app.extra'));
        // Non-overridden preserved
        self::assertTrue($config->getBool('app.debug'));
    }

    // ── Deep Nesting ─────────────────────────────────────────────────────

    #[Test]
    public function deepDotNotationAccess(): void
    {
        $config = new Configuration();
        $config->merge([
            'level1' => [
                'level2' => [
                    'level3' => [
                        'level4' => [
                            'value' => 'deep',
                        ],
                    ],
                ],
            ],
        ]);

        self::assertSame('deep', $config->get('level1.level2.level3.level4.value'));
        self::assertTrue($config->has('level1.level2.level3.level4.value'));
        self::assertFalse($config->has('level1.level2.level3.level4.missing'));
    }

    // ── Property Hooks After Full Pipeline ───────────────────────────────

    #[Test]
    public function propertyHooksAfterMultiFilePipeline(): void
    {
        $config = new Configuration();
        $config->load($this->fixturesPath . '/app.php');
        $config->load($this->fixturesPath . '/services.json');

        self::assertFalse($config->isEmpty);
        self::assertGreaterThan(0, $config->count);
        self::assertContains('app', $config->keys);
        self::assertContains('services', $config->keys);
    }

    // ── Strict Interpolation ─────────────────────────────────────────────

    /** @return iterable<string, array{string, string}> */
    public static function filesWithAnUndefinedVariable(): iterable
    {
        yield 'PHP' => ['db.php', "<?php return ['host' => '\${KC_CONFIG_NOPE}'];"];
        yield 'JSON' => ['db.json', '{"host": "${KC_CONFIG_NOPE}"}'];
        yield 'YAML' => ['db.yaml', 'host: ${KC_CONFIG_NOPE}'];
        yield 'TOML' => ['db.toml', 'host = "${KC_CONFIG_NOPE}"'];
        yield 'INI' => ['db.ini', 'host = ${KC_CONFIG_NOPE}'];
        yield 'INI in double quotes' => ['db.ini', 'host = "${KC_CONFIG_NOPE}"'];
        yield 'INI in single quotes' => ['db.ini', "host = '\${KC_CONFIG_NOPE}'"];
    }

    #[DataProvider('filesWithAnUndefinedVariable')]
    #[Test]
    #[Group('fail-closed')]
    public function anUndefinedVariableStopsTheBuildInEveryFormat(string $name, string $content): void
    {
        $file = sys_get_temp_dir() . '/kariricode-config-' . bin2hex(random_bytes(4)) . '-' . $name;
        file_put_contents($file, $content);

        try {
            $this->expectException(UndefinedVariableException::class);

            ConfigurationBuilder::create()->withEnvInterpolation()->withFile($file)->build();
        } finally {
            unlink($file);
        }
    }

    #[Test]
    public function anIniReferenceTakesItsDefaultAndItsVariable(): void
    {
        $file = sys_get_temp_dir() . '/kariricode-config-' . bin2hex(random_bytes(4)) . '.ini';
        file_put_contents($file, "host = \${DB_HOST}\nport = \${DB_PORT:5432}\n");

        try {
            $config = ConfigurationBuilder::create()
                ->withEnvInterpolation(new InMemoryEnvironmentResolver(['DB_HOST' => 'db']))
                ->withFile($file)
                ->build();

            self::assertSame(['host' => 'db', 'port' => '5432'], $config->all());
        } finally {
            unlink($file);
        }
    }
}
