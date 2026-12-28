<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit;

use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Core\MergeStrategy\ReplaceMerge;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConfigurationBuilderTest extends TestCase
{
    private string $fixturesPath;

    protected function setUp(): void
    {
        $this->fixturesPath = dirname(__DIR__) . '/Fixture/Config';
    }

    #[Test]
    public function buildsFromDirectory(): void
    {
        $config = ConfigurationBuilder::create()
            ->withDirectory($this->fixturesPath)
            ->build();

        // PHP files loaded
        self::assertSame('TestApp', $config->get('app.name'));
        // JSON files loaded
        self::assertSame('smtp', $config->get('services.mailer.transport'));
    }

    #[Test]
    public function buildsFromSingleFile(): void
    {
        $config = ConfigurationBuilder::create()
            ->withFile($this->fixturesPath . '/app.php')
            ->build();

        self::assertSame('TestApp', $config->get('app.name'));
        self::assertNull($config->get('services'));
    }

    #[Test]
    public function appliesEnvironmentOverlay(): void
    {
        $config = ConfigurationBuilder::create()
            ->withDirectory($this->fixturesPath)
            ->withEnvironment('production')
            ->build();

        // Production overlay changes debug to false
        self::assertFalse($config->get('app.debug'));
        // Production overlay changes database host
        self::assertSame('db.prod.example.com', $config->get('database.host'));
    }

    #[Test]
    public function overlaysDoNotLoadWithoutAnEnvironment(): void
    {
        $config = ConfigurationBuilder::create()
            ->withDirectory($this->fixturesPath)
            ->build();

        self::assertTrue($config->get('app.debug'));
        self::assertSame('localhost', $config->get('database.host'));
    }

    #[Test]
    public function overlaysOfAnotherEnvironmentDoNotLoad(): void
    {
        $config = ConfigurationBuilder::create()
            ->withDirectory($this->fixturesPath)
            ->withEnvironment('staging')
            ->build();

        self::assertTrue($config->get('app.debug'));
        self::assertSame('file', $config->get('cache.driver'));
    }

    #[Test]
    public function aGlobPatternLoadsEveryFileItMatches(): void
    {
        $config = ConfigurationBuilder::create()
            ->withDirectory($this->fixturesPath . '/app*.php')
            ->build();

        self::assertFalse($config->get('app.debug'), 'app.production.php sorts after app.php');
        self::assertNull($config->get('services'));
    }

    #[Test]
    public function appliesOverrides(): void
    {
        $config = ConfigurationBuilder::create()
            ->withFile($this->fixturesPath . '/app.php')
            ->withOverrides(['app' => ['name' => 'OverriddenApp']])
            ->build();

        self::assertSame('OverriddenApp', $config->get('app.name'));
    }

    #[Test]
    public function builtConfigIsSealedByDefault(): void
    {
        $config = ConfigurationBuilder::create()
            ->withFile($this->fixturesPath . '/app.php')
            ->build();

        $this->expectException(ConfigurationException::class);
        $config->merge(['new' => 'data']);
    }

    #[Test]
    public function unsealedBuildAllowsMutation(): void
    {
        $config = ConfigurationBuilder::create()
            ->withFile($this->fixturesPath . '/app.php')
            ->sealed(false)
            ->build();

        $config->merge(['extra' => 'value']);
        self::assertSame('value', $config->get('extra'));
    }

    #[Test]
    public function customMergeStrategy(): void
    {
        $config = ConfigurationBuilder::create()
            ->withMergeStrategy(new ReplaceMerge())
            ->withFile($this->fixturesPath . '/app.php')
            ->build();

        self::assertSame('TestApp', $config->get('app.name'));
    }

    #[Test]
    public function schemaValidation(): void
    {
        $config = ConfigurationBuilder::create()
            ->withFile($this->fixturesPath . '/app.php')
            ->withSchema([
                'app.name' => 'string',
                'app.debug' => 'bool',
                'app.port' => 'int',
            ])
            ->build();

        self::assertSame('TestApp', $config->get('app.name'));
    }

    // ── Providers, validators and loaders ────────────────────────────────

    #[Test]
    public function aProviderSchemaIsEnforced(): void
    {
        $this->expectException(\KaririCode\Configurator\Exception\SchemaViolationsException::class);

        ConfigurationBuilder::create()->withProvider(self::provider())->build();
    }

    #[Test]
    public function aProviderSchemaMergesWithTheApplicationSchema(): void
    {
        try {
            ConfigurationBuilder::create()
                ->withProvider(self::provider())
                ->withSchema(['app.name' => 'string'])
                ->build();
            self::fail('both schemas apply');
        } catch (\KaririCode\Configurator\Exception\SchemaViolationsException $exception) {
            self::assertSame(["Missing required key: 'mailer.dsn'.", "Missing required key: 'app.name'."], $exception->violations);
        }
    }

    #[Test]
    public function theApplicationSchemaWinsOnTheSamePath(): void
    {
        $config = ConfigurationBuilder::create()
            ->withProvider(self::provider())
            ->withSchema(['mailer.dsn' => '?string'])
            ->build();

        self::assertSame('smtp', $config->getString('mailer.transport'));
    }

    #[Test]
    public function aProviderSchemaRunsNextToACustomValidator(): void
    {
        $custom = new class implements \KaririCode\Configurator\Contract\ConfigValidator {
            #[\Override]
            public function validate(array $data): void
            {
                throw \KaririCode\Configurator\Exception\RequiredMissingException::atPath('tls.policy');
            }
        };

        try {
            ConfigurationBuilder::create()->withProvider(self::provider())->withValidator($custom)->build();
            self::fail('both validators apply');
        } catch (\KaririCode\Configurator\Exception\SchemaViolationsException $exception) {
            self::assertSame(["Missing required key: 'mailer.dsn'.", 'Missing required key: tls.policy'], $exception->violations);
        }
    }

    #[Test]
    public function aCustomLoaderIsRegisteredForItsExtensions(): void
    {
        $directory = sys_get_temp_dir() . '/kariricode-config-loader-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/settings.conf', 'ignored');

        try {
            $config = ConfigurationBuilder::create()
                ->withLoader(new class implements \KaririCode\Configurator\Contract\Loader {
                    #[\Override]
                    public function load(string $path): array
                    {
                        return ['from' => basename($path)];
                    }

                    #[\Override]
                    public function supports(string $extension): bool
                    {
                        return $extension === 'conf';
                    }
                }, 'conf')
                ->withFile($directory . '/settings.conf')
                ->build();

            self::assertSame('settings.conf', $config->getString('from'));
        } finally {
            unlink($directory . '/settings.conf');
            rmdir($directory);
        }
    }

    #[Test]
    public function envInterpolationIsStrictByDefault(): void
    {
        $this->expectException(\KaririCode\Configurator\Exception\UndefinedVariableException::class);

        ConfigurationBuilder::create()
            ->withEnvInterpolation(new \KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver())
            ->withOverrides(['value' => '${KCODE_SURELY_UNDEFINED_' . bin2hex(random_bytes(4)) . '}'])
            ->build();
    }

    #[Test]
    public function withDotenvIsStrictAndFallsBackToTheProcessByDefault(): void
    {
        $key = 'KCODE_DOTENV_DEFAULTS_' . bin2hex(random_bytes(4));
        $_ENV[$key] = 'from_process';

        try {
            $config = ConfigurationBuilder::create()
                ->withDotenv(new \KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver())
                ->withOverrides(['value' => '${' . $key . '}'])
                ->build();

            self::assertSame('from_process', $config->getString('value'));
        } finally {
            unset($_ENV[$key]);
        }

        $this->expectException(\KaririCode\Configurator\Exception\UndefinedVariableException::class);

        ConfigurationBuilder::create()
            ->withDotenv(new \KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver())
            ->withOverrides(['value' => '${' . $key . '}'])
            ->build();
    }

    #[Test]
    public function filesOfADirectoryLoadInNameOrderAcrossExtensions(): void
    {
        $directory = sys_get_temp_dir() . '/kariricode-config-order-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/a.json', '{"winner": "a.json"}');
        file_put_contents($directory . '/b.php', "<?php return ['winner' => 'b.php'];");

        try {
            $config = ConfigurationBuilder::create()->withDirectory($directory)->build();

            self::assertSame('b.php', $config->getString('winner'));
        } finally {
            array_map(unlink(...), [$directory . '/a.json', $directory . '/b.php']);
            rmdir($directory);
        }
    }

    /** In the C locale glob() already sorts by bytes: only a locale that puts "a" before "B" shows the difference. */
    #[Test]
    public function filesOfAPatternLoadInNameOrderInEveryLocale(): void
    {
        $previous = setlocale(LC_COLLATE, '0');
        self::assertIsString($previous);
        $directory = sys_get_temp_dir() . '/kariricode-config-locale-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/a.php', "<?php return ['winner' => 'a.php'];");
        file_put_contents($directory . '/B.php', "<?php return ['winner' => 'B.php'];");

        try {
            if (setlocale(LC_COLLATE, 'pt_BR.UTF-8', 'en_US.UTF-8') === false || strcoll('a', 'B') >= 0) {
                self::markTestSkipped('Needs the pt_BR.UTF-8 or en_US.UTF-8 locale: localedef -i pt_BR -f UTF-8 <folder>/pt_BR.UTF-8, then run with LOCPATH=<folder>.');
            }

            self::assertSame('a.php', ConfigurationBuilder::create()->withDirectory($directory . '/*.php')->build()->getString('winner'));
            self::assertSame('a.php', ConfigurationBuilder::create()->withDirectory($directory)->build()->getString('winner'));
        } finally {
            setlocale(LC_COLLATE, $previous);
            array_map(unlink(...), [$directory . '/a.php', $directory . '/B.php']);
            rmdir($directory);
        }
    }

    #[Test]
    public function aDirectoryLoadsOnlyTheFilesOfItsFormats(): void
    {
        $directory = sys_get_temp_dir() . '/kariricode-config-names-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $loaded = ['a.json' => '{"a": 1}', 'b.ini' => 'b = 1', 'c.toml' => 'c = 1', 'd.yaml' => 'd: 1', 'e.yml' => 'e: 1', 'f.php' => '<?php return ["f" => 1];'];
        $left = array_fill_keys(['.hidden.php', '0.txt', 'g', 'g.PHP', 'g.php.bak', 'g.php~', 'g.txt', 'php', 'g.staging.php'], '<?php return ["left" => __FILE__];');

        foreach ($loaded + $left as $name => $content) {
            file_put_contents("{$directory}/{$name}", $content);
        }

        try {
            $config = ConfigurationBuilder::create()->withDirectory($directory)->withEnvironment('production')->build();

            self::assertSame(['a', 'b', 'c', 'd', 'e', 'f'], $config->keys);
        } finally {
            array_map(static fn(string $name): bool => unlink("{$directory}/{$name}"), array_keys($loaded + $left));
            rmdir($directory);
        }
    }

    #[Test]
    public function aDirectoryAfterAGlobPatternStillLoads(): void
    {
        $config = ConfigurationBuilder::create()
            ->withDirectory($this->fixturesPath . '/app.php*')
            ->withDirectory($this->fixturesPath)
            ->build();

        self::assertSame('smtp', $config->get('services.mailer.transport'));
    }

    #[Test]
    public function aDirectoryWhoseNameHoldsPatternCharactersLoads(): void
    {
        $directory = sys_get_temp_dir() . '/kariricode-config-' . bin2hex(random_bytes(4)) . '-app[1]?';
        mkdir($directory);
        file_put_contents($directory . '/app.json', '{"name": "demo"}');

        try {
            self::assertSame(['name' => 'demo'], ConfigurationBuilder::create()->withDirectory($directory)->build()->all());
        } finally {
            unlink($directory . '/app.json');
            rmdir($directory);
        }
    }

    #[Test]
    public function aMissingDirectoryIsSkipped(): void
    {
        self::assertSame([], ConfigurationBuilder::create()->withDirectory($this->fixturesPath . '/does-not-exist')->build()->all());

        $config = ConfigurationBuilder::create()
            ->withDirectory($this->fixturesPath . '/does-not-exist')
            ->withDirectory($this->fixturesPath)
            ->build();

        self::assertSame('smtp', $config->get('services.mailer.transport'));
    }

    private static function provider(): \KaririCode\Contract\Configuration\ConfigProvider
    {
        return new class implements \KaririCode\Contract\Configuration\ConfigProvider {
            #[\Override]
            public function namespace(): string
            {
                return 'mailer';
            }

            #[\Override]
            public function defaults(): array
            {
                return ['transport' => 'smtp'];
            }

            #[\Override]
            public function schema(): array
            {
                return ['dsn' => 'string', 'transport' => 'string'];
            }
        };
    }

    #[Test]
    public function aCustomValidatorAloneKeepsItsOwnException(): void
    {
        $custom = new class implements \KaririCode\Configurator\Contract\ConfigValidator {
            #[\Override]
            public function validate(array $data): void
            {
                throw \KaririCode\Configurator\Exception\RequiredMissingException::atPath('tls.policy');
            }
        };

        $this->expectException(\KaririCode\Configurator\Exception\RequiredMissingException::class);
        $this->expectExceptionCode(2851);

        ConfigurationBuilder::create()->withValidator($custom)->build();
    }
}
