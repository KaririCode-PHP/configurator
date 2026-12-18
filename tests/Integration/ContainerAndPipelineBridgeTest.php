<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Integration;

use KaririCode\Configurator\Exception\ImmutableViolationException;
use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\Integration\ConfigurationProcessor;
use KaririCode\Configurator\Integration\ContainerBridge;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContainerAndPipelineBridgeTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixture/Config';

    #[Test]
    public function thePsr11FactoryBuildsASealedConfigurationWhenCalled(): void
    {
        $factory = ContainerBridge::factory(self::FIXTURES);
        $config = $factory();

        self::assertInstanceOf(Configuration::class, $config);
        self::assertTrue($config->getBool('app.debug'));
        self::assertNotSame($config, $factory(), 'each call builds a new configuration');

        $this->expectException(ImmutableViolationException::class);

        $config->merge(['late' => true]);
    }

    #[Test]
    public function thePsr11FactoryAppliesTheEnvironmentOverlay(): void
    {
        $config = ContainerBridge::factory(self::FIXTURES, 'production')();

        self::assertFalse($config->getBool('app.debug'));
        self::assertSame('db.prod.example.com', $config->getString('database.host'));
        self::assertSame('TestApp', $config->getString('app.name'));
    }

    #[Test]
    public function thePsr11FactoryReadsTheDirectoryWhenCalled(): void
    {
        $directory = sys_get_temp_dir() . '/kariricode-config-lazy-' . bin2hex(random_bytes(4));
        $factory = ContainerBridge::factory($directory);
        mkdir($directory);
        file_put_contents($directory . '/app.json', '{"app": {"created": "after the factory"}}');

        try {
            self::assertSame('after the factory', $factory()->getString('app.created'));
        } finally {
            unlink($directory . '/app.json');
            rmdir($directory);
        }
    }

    #[Test]
    public function theProcessorReturnsASealedConfigurationAndIgnoresItsInput(): void
    {
        $config = new ConfigurationProcessor(self::FIXTURES)->process(['ignored' => true]);

        self::assertInstanceOf(Configuration::class, $config);
        self::assertTrue($config->getBool('app.debug'));
        self::assertFalse($config->has('ignored'));

        $this->expectException(ImmutableViolationException::class);

        $config->merge(['late' => true]);
    }

    #[Test]
    public function theProcessorAppliesTheEnvironmentAndTheExtraFilesInOrder(): void
    {
        $extra = sys_get_temp_dir() . '/kariricode-config-extra-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($extra, '{"cache": {"driver": "apcu"}, "extra": {"loaded": true}}');

        try {
            $config = new ConfigurationProcessor(self::FIXTURES, environment: 'production', additionalFiles: [$extra])->process(null);

            self::assertInstanceOf(Configuration::class, $config);
            self::assertFalse($config->getBool('app.debug'));
            self::assertSame('apcu', $config->getString('cache.driver'));
            self::assertSame(86400, $config->getInt('cache.ttl'));
            self::assertTrue($config->getBool('extra.loaded'));
        } finally {
            unlink($extra);
        }
    }
}
