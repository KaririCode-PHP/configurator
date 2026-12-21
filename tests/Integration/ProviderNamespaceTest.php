<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Integration;

use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Exception\ProviderConflictException;
use KaririCode\Contract\Configuration\ConfigProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A provider declares defaults as dot paths, like its schema, and never overwrites another provider. */
final class ProviderNamespaceTest extends TestCase
{
    #[Test]
    public function dotPathDefaultsLoadUnderTheirSchemaPaths(): void
    {
        $config = ConfigurationBuilder::create()->withProvider(self::provider(
            namespace: 'observability',
            defaults: ['service_name' => 'unknown', 'logging.level' => 'Debug', 'tracing.sample_rate' => 1.0, 'metrics.buckets' => [0.1, 0.5]],
            schema: ['service_name' => 'string', 'logging.level' => 'string', 'tracing.sample_rate' => 'float', 'metrics.buckets' => 'array'],
        ))->build();

        self::assertSame('Debug', $config->get('observability.logging.level'));
        self::assertSame(1.0, $config->get('observability.tracing.sample_rate'));
        self::assertSame([0.1, 0.5], $config->get('observability.metrics.buckets'));
    }

    #[Test]
    public function aDottedNamespaceNestsLikeItsSchema(): void
    {
        $config = ConfigurationBuilder::create()
            ->withProvider(self::provider(namespace: 'cache.redis', defaults: ['host' => 'localhost'], schema: ['host' => 'string']))
            ->build();

        self::assertSame('localhost', $config->get('cache.redis.host'));
    }

    #[Test]
    public function aDefaultInsideAnotherIsRefusedInEitherOrder(): void
    {
        foreach ([['pool' => ['min' => 1], 'pool.max' => 8], ['pool.max' => 8, 'pool' => ['min' => 1]]] as $defaults) {
            $builder = ConfigurationBuilder::create()->withProvider(self::provider(namespace: 'db', defaults: $defaults, schema: []));

            try {
                $builder->build();
                self::fail('Overlapping defaults were accepted.');
            } catch (ProviderConflictException $conflict) {
                self::assertSame('db', $conflict->namespace);
            }
        }
    }

    #[Test]
    public function aNamespaceEqualToInsideOrAroundARegisteredOneIsRefused(): void
    {
        foreach ([['cache', 'cache'], ['cache', 'cache.redis'], ['cache.redis', 'cache']] as [$first, $second]) {
            $builder = ConfigurationBuilder::create()->withProvider(self::provider(namespace: $first, defaults: [], schema: ['ttl' => 'int']));

            try {
                $builder->withProvider(self::provider(namespace: $second, defaults: [], schema: ['ttl' => 'string']));
                self::fail("'{$second}' was accepted next to '{$first}'.");
            } catch (ProviderConflictException $conflict) {
                self::assertSame($first, $conflict->other);
            }
        }
    }

    #[Test]
    public function namespacesThatOnlyShareAPrefixCoexist(): void
    {
        $config = ConfigurationBuilder::create()
            ->withProvider(self::provider(namespace: 'cache', defaults: ['ttl' => 60], schema: ['ttl' => 'int']))
            ->withProvider(self::provider(namespace: 'cachex', defaults: ['ttl' => 5], schema: ['ttl' => 'int']))
            ->build();

        self::assertSame(60, $config->get('cache.ttl'));
        self::assertSame(5, $config->get('cachex.ttl'));
    }

    /**
     * @param array<string, mixed>  $defaults
     * @param array<string, string> $schema
     */
    private static function provider(string $namespace, array $defaults, array $schema): ConfigProvider
    {
        return new readonly class ($namespace, $defaults, $schema) implements ConfigProvider {
            /**
             * @param array<string, mixed>  $defaults
             * @param array<string, string> $schema
             */
            public function __construct(private string $name, private array $defaults, private array $schema)
            {
            }

            public function namespace(): string
            {
                return $this->name;
            }

            /** @return array<string, mixed> */
            public function defaults(): array
            {
                return $this->defaults;
            }

            /** @return array<string, string> */
            public function schema(): array
            {
                return $this->schema;
            }
        };
    }
}
