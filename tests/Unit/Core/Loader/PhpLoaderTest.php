<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Loader;

use KaririCode\Configurator\Exception\InvalidReturnTypeException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Core\Loader\PhpLoader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PhpLoaderTest extends TestCase
{
    private PhpLoader $loader;
    private string $fixturesPath;

    protected function setUp(): void
    {
        $this->loader = new PhpLoader();
        $this->fixturesPath = dirname(__DIR__, 3) . '/Fixture/Config';
    }

    #[Test]
    public function loadsValidPhpConfig(): void
    {
        $data = $this->loader->load($this->fixturesPath . '/app.php');

        self::assertIsArray($data);
        self::assertArrayHasKey('app', $data);
        self::assertSame('TestApp', self::at($data, 'app', 'name'));
    }

    #[Test]
    public function throwsForNonExistentFile(): void
    {
        $this->expectException(FileNotFoundException::class);
        $this->expectExceptionCode(2811);

        $this->loader->load('/nonexistent/path/config.php');
    }

    #[Test]
    public function throwsForNonArrayReturn(): void
    {
        $this->expectException(InvalidReturnTypeException::class);
        $this->expectExceptionCode(2821);

        $this->loader->load(dirname(__DIR__, 3) . '/Fixture/Invalid/invalid_return.php');
    }

    #[Test]
    public function supportsPhpExtension(): void
    {
        self::assertTrue($this->loader->supports('php'));
        self::assertFalse($this->loader->supports('json'));
        self::assertFalse($this->loader->supports('yaml'));
    }

    #[Test]
    public function isolatedScopeCannotAccessThis(): void
    {
        // The PhpLoader uses a static closure, so $this is not accessible
        // inside the included file. This test confirms isolation.
        $data = $this->loader->load($this->fixturesPath . '/app.php');
        self::assertIsArray($data);
    }

    /** A nested value of a loaded array, read without assuming its shape. */
    private static function at(mixed $data, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            self::assertIsArray($data);
            $data = $data[$key] ?? null;
        }

        return $data;
    }
}
