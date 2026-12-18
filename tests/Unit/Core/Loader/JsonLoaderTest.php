<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Loader;

use KaririCode\Configurator\Exception\InvalidReturnTypeException;
use KaririCode\Configurator\Exception\ParseErrorException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Core\Loader\JsonLoader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JsonLoaderTest extends TestCase
{
    private JsonLoader $loader;
    private string $fixturesPath;

    protected function setUp(): void
    {
        $this->loader = new JsonLoader();
        $this->fixturesPath = dirname(__DIR__, 3) . '/Fixture/Config';
    }

    #[Test]
    public function loadsValidJsonConfig(): void
    {
        $data = $this->loader->load($this->fixturesPath . '/services.json');

        self::assertIsArray($data);
        self::assertSame('smtp', self::at($data, 'services', 'mailer', 'transport'));
        self::assertSame(587, self::at($data, 'services', 'mailer', 'port'));
    }

    #[Test]
    public function throwsForNonExistentFile(): void
    {
        $this->expectException(FileNotFoundException::class);
        $this->expectExceptionCode(2811);

        $this->loader->load('/nonexistent/file.json');
    }

    #[Test]
    public function throwsForInvalidJson(): void
    {
        $this->expectException(ParseErrorException::class);
        $this->expectExceptionCode(2820);

        $this->loader->load(dirname(__DIR__, 3) . '/Fixture/Invalid/invalid.json');
    }

    #[Test]
    public function supportsJsonExtension(): void
    {
        self::assertTrue($this->loader->supports('json'));
        self::assertFalse($this->loader->supports('php'));
        self::assertFalse($this->loader->supports('yaml'));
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

    #[Test]
    public function aDirectoryIsNotAConfigurationFile(): void
    {
        $this->expectException(FileNotFoundException::class);
        $this->expectExceptionCode(2811);

        $this->loader->load($this->fixturesPath);
    }

    #[Test]
    public function aDocumentThatIsNotAnObjectOrArrayIsRejected(): void
    {
        $path = sys_get_temp_dir() . '/kariricode-config-scalar-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($path, '"only a string"');

        try {
            $this->loader->load($path);
            self::fail('a scalar document must be rejected');
        } catch (InvalidReturnTypeException $exception) {
            self::assertSame(2821, $exception->getCode());
            self::assertStringContainsString('string', $exception->getMessage());
            self::assertStringNotContainsString('only a string', $exception->getMessage());
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function documentsDecodeUpToTheDepthLimit(): void
    {
        $path = sys_get_temp_dir() . '/kariricode-config-depth-' . bin2hex(random_bytes(4)) . '.json';

        try {
            file_put_contents($path, '{"a": ' . str_repeat('[', 510) . str_repeat(']', 510) . '}');
            self::assertArrayHasKey('a', $this->loader->load($path));

            file_put_contents($path, '{"a": ' . str_repeat('[', 511) . str_repeat(']', 511) . '}');
            $this->expectException(ParseErrorException::class);
            $this->loader->load($path);
        } finally {
            unlink($path);
        }
    }
}
