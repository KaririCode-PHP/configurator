<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Integration;

use KaririCode\Configurator\Exception\SchemaViolationsException;
use KaririCode\Configurator\Exception\ImmutableViolationException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Contract\Loader;
use KaririCode\Configurator\Event\ConfigLoaded;
use KaririCode\Configurator\Event\ConfigLoadError;
use KaririCode\Configurator\Event\ConfigSealed;
use KaririCode\Configurator\Integration\EventDispatcherBridge;
use KaririCode\Configurator\Core\MergeStrategy\ReplaceMerge;
use KaririCode\Configurator\Core\Validator\SchemaValidator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EventDispatcherBridgeTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixture/Config';

    private RecordingDispatcher $dispatcher;

    #[\Override]
    protected function setUp(): void
    {
        $this->dispatcher = new RecordingDispatcher();
    }

    #[Test]
    public function loadDispatchesConfigLoadedForEachFile(): void
    {
        $bridge = new EventDispatcherBridge($this->dispatcher);

        $bridge->load(self::FIXTURES . '/app.php')->load(self::FIXTURES . '/services.json');

        self::assertSame(
            [self::FIXTURES . '/app.php', self::FIXTURES . '/services.json'],
            array_map(static fn(ConfigLoaded $event): string => $event->filePath, $this->dispatcher->of(ConfigLoaded::class)),
        );
    }

    #[Test]
    public function aFailedLoadDispatchesConfigLoadErrorAndRethrows(): void
    {
        $bridge = new EventDispatcherBridge($this->dispatcher);
        $missing = self::FIXTURES . '/missing.yaml';

        try {
            $bridge->load($missing);
            self::fail('the file does not exist');
        } catch (FileNotFoundException $exception) {
            $errors = $this->dispatcher->of(ConfigLoadError::class);

            self::assertCount(1, $errors);
            self::assertSame($missing, $errors[0]->filePath);
            self::assertSame($exception, $errors[0]->exception);
            self::assertSame([], $this->dispatcher->of(ConfigLoaded::class));
        }
    }

    #[Test]
    public function sealDispatchesTheTopLevelKeysAsStrings(): void
    {
        $bridge = new EventDispatcherBridge($this->dispatcher);
        $bridge->inner->merge(['app' => ['name' => 'demo'], 7 => 'seven']);

        $bridge->seal();

        $sealed = $this->dispatcher->of(ConfigSealed::class);
        self::assertCount(1, $sealed);
        self::assertSame(['app', '7'], $sealed[0]->keys);
    }

    #[Test]
    public function readsDelegateToTheDecoratedConfiguration(): void
    {
        $bridge = new EventDispatcherBridge($this->dispatcher);
        $bridge->load(self::FIXTURES . '/app.php')->seal();

        self::assertSame('TestApp', $bridge->get('app.name'));
        self::assertSame('fallback', $bridge->get('app.missing', 'fallback'));
        self::assertSame('pgsql', $bridge->getString('database.driver'));
        self::assertSame(5432, $bridge->getInt('database.port'));
        self::assertSame(1.5, $bridge->getFloat('app.rate'));
        self::assertTrue($bridge->getBool('app.debug'));
        self::assertSame(['auth', 'cors', 'logging'], $bridge->getArray('middleware'));
        self::assertTrue($bridge->has('cache.ttl'));
        self::assertFalse($bridge->has('cache.missing'));
        self::assertSame($bridge->inner->all(), $bridge->all());
    }

    #[Test]
    public function defaultsPassThroughTheTypedReads(): void
    {
        $bridge = new EventDispatcherBridge($this->dispatcher);
        $bridge->seal();

        self::assertSame('x', $bridge->getString('a', 'x'));
        self::assertSame(3, $bridge->getInt('a', 3));
        self::assertSame(2.5, $bridge->getFloat('a', 2.5));
        self::assertTrue($bridge->getBool('a', true));
        self::assertSame(['d'], $bridge->getArray('a', ['d']));
    }

    #[Test]
    public function theMergeStrategyAndTheValidatorReachTheConfiguration(): void
    {
        $bridge = new EventDispatcherBridge($this->dispatcher, new ReplaceMerge(), new SchemaValidator(['app.missing' => 'string']));
        $bridge->load(self::FIXTURES . '/app.php')->load(self::FIXTURES . '/app.production.php');

        self::assertSame(['debug' => false], $bridge->getArray('app'));

        $this->expectException(SchemaViolationsException::class);

        $bridge->seal();
    }

    #[Test]
    public function theInnerConfigurationTakesLoadersTheBridgeDoesNotWrap(): void
    {
        $bridge = new EventDispatcherBridge($this->dispatcher);
        $bridge->inner->registerLoader(new class implements Loader {
            #[\Override]
            public function load(string $path): array
            {
                return ['loaded' => basename($path)];
            }

            #[\Override]
            public function supports(string $extension): bool
            {
                return $extension === 'custom';
            }
        }, 'custom');

        $bridge->load('/virtual/settings.custom')->seal();

        self::assertSame('settings.custom', $bridge->getString('loaded'));
    }

    #[Test]
    public function aSealedBridgeRejectsLoads(): void
    {
        $bridge = new EventDispatcherBridge($this->dispatcher);
        $bridge->seal();

        $this->expectException(ImmutableViolationException::class);

        $bridge->load(self::FIXTURES . '/app.php');
    }

    #[Test]
    public function typedReadsWithoutADefaultUseTheContractDefaults(): void
    {
        $bridge = new EventDispatcherBridge($this->dispatcher);
        $bridge->seal();

        self::assertSame(0, $bridge->getInt('missing'));
        self::assertSame(0.0, $bridge->getFloat('missing'));
        self::assertFalse($bridge->getBool('missing'));
        self::assertSame('', $bridge->getString('missing'));
        self::assertSame([], $bridge->getArray('missing'));
    }
}
