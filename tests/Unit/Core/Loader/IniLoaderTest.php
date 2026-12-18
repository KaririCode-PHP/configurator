<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Loader;

use KaririCode\Configurator\Exception\ParseErrorException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Core\Loader\IniLoader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IniLoaderTest extends TestCase
{
    private IniLoader $loader;
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->loader = new IniLoader();
        $this->fixtureDir = sys_get_temp_dir() . '/kariricode_ini_' . bin2hex(random_bytes(4));
        mkdir($this->fixtureDir, 0o755, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', self::filesIn($this->fixtureDir . '/*'));
        rmdir($this->fixtureDir);
    }

    // ── Extension Support ────────────────────────────────────────────────

    #[Test]
    public function supportsIniExtension(): void
    {
        self::assertTrue($this->loader->supports('ini'));
        self::assertFalse($this->loader->supports('toml'));
        self::assertFalse($this->loader->supports('json'));
    }

    // ── Sections and Typed Scanning ──────────────────────────────────────

    #[Test]
    public function sectionsBecomeNestedArrays(): void
    {
        $result = $this->load("[database]\nhost = localhost\nport = 5432\n");

        self::assertSame('localhost', self::at($result, 'database', 'host'));
        self::assertSame(5432, self::at($result, 'database', 'port'));
    }

    #[Test]
    public function typedScanningCastsScalars(): void
    {
        $result = $this->load(
            "[app]\ndebug = true\nworkers = 4\nratio = 1.5\nname = kariri\n",
        );

        self::assertTrue(self::at($result, 'app', 'debug'));
        self::assertSame(4, self::at($result, 'app', 'workers'));
        self::assertSame(1.5, self::at($result, 'app', 'ratio'));
        self::assertSame('kariri', self::at($result, 'app', 'name'));
    }

    #[Test]
    public function booleanKeywordsAreTyped(): void
    {
        $result = $this->load("[flags]\na = yes\nb = no\nc = on\nd = off\n");

        self::assertTrue(self::at($result, 'flags', 'a'));
        self::assertFalse(self::at($result, 'flags', 'b'));
        self::assertTrue(self::at($result, 'flags', 'c'));
        self::assertFalse(self::at($result, 'flags', 'd'));
    }

    // ── Dotted-Key Expansion ─────────────────────────────────────────────

    #[Test]
    public function topLevelDottedKeysExpand(): void
    {
        $result = $this->load("database.host = localhost\ndatabase.port = 5432\n");

        self::assertSame('localhost', self::at($result, 'database', 'host'));
        self::assertSame(5432, self::at($result, 'database', 'port'));
    }

    #[Test]
    public function dottedKeysInsideSectionExpand(): void
    {
        $result = $this->load("[cache]\nredis.host = 127.0.0.1\nredis.db = 2\n");

        self::assertSame('127.0.0.1', self::at($result, 'cache', 'redis', 'host'));
        self::assertSame(2, self::at($result, 'cache', 'redis', 'db'));
    }

    #[Test]
    public function overlappingDottedKeysMergeNotOverwrite(): void
    {
        $result = $this->load("service.host = web1\nservice.port = 80\nservice.tls = true\n");

        self::assertSame('web1', self::at($result, 'service', 'host'));
        self::assertSame(80, self::at($result, 'service', 'port'));
        self::assertTrue(self::at($result, 'service', 'tls'));
    }

    #[Test]
    public function deeplyNestedDottedKey(): void
    {
        $result = $this->load("a.b.c.d = deep\n");

        self::assertSame('deep', self::at($result, 'a', 'b', 'c', 'd'));
    }

    // ── Errors ───────────────────────────────────────────────────────────

    #[Test]
    public function throwsForNonExistentFile(): void
    {
        $this->expectException(FileNotFoundException::class);

        $this->loader->load($this->fixtureDir . '/missing.ini');
    }

    #[Test]
    public function throwsForMalformedIni(): void
    {
        $this->expectException(ParseErrorException::class);

        // An unterminated section header is a parse error.
        $this->load("[unterminated\nkey = value\n");
    }

    #[Test]
    public function aDirectoryIsNotAConfigurationFile(): void
    {
        $this->expectException(FileNotFoundException::class);
        $this->expectExceptionCode(2811);

        $this->loader->load($this->fixtureDir);
    }

    #[Test]
    public function numericKeysStayKeys(): void
    {
        self::assertSame([1 => 'one', 'list' => ['a' => 'x']], $this->load("1 = one\n[list]\na = x\n"));
    }

    #[Test]
    public function aParseErrorCarriesTheLineOfThePhpWarningButNotItsText(): void
    {
        try {
            $this->load("[broken\nkey = value\n");
            self::fail('the section header is not closed');
        } catch (ParseErrorException $exception) {
            self::assertSame(2820, $exception->getCode());
            self::assertGreaterThan(0, $exception->lineNumber);
            self::assertSame("not valid INI syntax on line {$exception->lineNumber}", $exception->reason);
            self::assertStringNotContainsString('syntax error', $exception->getMessage(), 'PHP\'s warning can quote the file (E-047)');
        }
    }

    // ── Utility ──────────────────────────────────────────────────────────

    /** @return array<mixed> */
    private function load(string $content): array
    {
        $path = $this->fixtureDir . '/config.ini';
        file_put_contents($path, $content);

        return $this->loader->load($path);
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

    /** @return list<string> */
    private static function filesIn(string $pattern): array
    {
        $files = glob($pattern);

        return $files === false ? [] : $files;
    }
}
