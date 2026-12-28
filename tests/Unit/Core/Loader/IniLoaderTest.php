<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Loader;

use KaririCode\Configurator\Exception\ParseErrorException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Core\Loader\IniLoader;
use PHPUnit\Framework\Attributes\DataProvider;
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

    // ── References ───────────────────────────────────────────────────────

    /** @return iterable<string, array{string, array<array-key, mixed>}> */
    public static function references(): iterable
    {
        yield 'without quotes' => ['a = ${KC_NOPE}', ['a' => '${KC_NOPE}']];
        yield 'in double quotes' => ['a = "x ${KC_NOPE} y"', ['a' => 'x ${KC_NOPE} y']];
        yield 'in single quotes' => ["a = '\${KC_NOPE}'", ['a' => '${KC_NOPE}']];
        yield 'with a default' => ['a = ${KC_NOPE:5432}', ['a' => '${KC_NOPE:5432}']];
        yield 'with a shell default' => ['a = ${KC_NOPE:-5432}', ['a' => '${KC_NOPE:-5432}']];
        yield 'with nested defaults' => ['a = ${KC_A:${KC_B:x}}/${KC_C}', ['a' => '${KC_A:${KC_B:x}}/${KC_C}']];
        yield 'the name of a php.ini setting' => ['a = ${memory_limit}', ['a' => '${memory_limit}']];
        yield 'with characters INI gives a meaning' => ["a = \${KC_A:it's;a|b=(c)}\nb = 1", ['a' => '${KC_A:it\'s;a|b=(c)}', 'b' => 1]];
        yield 'between text and a comment' => ['a = pre${KC_A}post ; ${KC_B}', ['a' => 'pre${KC_A}post']];
        yield 'in a section, a dotted key and a list' => [
            "[db]\nmain.host = \${KC_A}\nlist[] = \${KC_B}\nlist[] = 2",
            ['db' => ['main' => ['host' => '${KC_A}'], 'list' => ['${KC_B}', 2]]],
        ];
        yield 'in single quotes inside double quotes' => ["a = \"host='\${KC_A}'\"", ['a' => "host='\${KC_A}'"]];
        yield 'on the second line of a quoted value' => ["a = \"x\ny = \${KC_A} (z)\"\nb = 2", ['a' => "x\ny = \${KC_A} (z)", 'b' => 2]];
        yield 'after an escaped backslash' => ['a = "C:\\\\${KC_A}"', ['a' => 'C:\\${KC_A}']];
        yield 'after an escaped dollar' => ['a = "\\${KC_A}"', ['a' => '${KC_A}']];
        yield 'after a backslash without quotes' => ['a = C:\\${KC_A}', ['a' => 'C:\\${KC_A}']];
        yield 'after a carriage return' => ["b = 1\ra = \${KC_A}", ['b' => 1, 'a' => '${KC_A}']];
        yield 'after a dollar and a quote' => ['a = p$"${KC_A}', ['a' => 'p$"${KC_A}']];
        yield 'where a stray quote makes PHP read a key' => ["a = ''\${KC_A}'=b", ['a' => '', "'\${KC_A}'" => 'b']];
        yield 'on an indented line' => ["  a = \${KC_A}", ['a' => '${KC_A}']];
    }

    /** @param array<array-key, mixed> $expected */
    #[DataProvider('references')]
    #[Test]
    public function aReferenceReachesTheProcessorsAsItIsWritten(string $ini, array $expected): void
    {
        self::assertSame($expected, $this->load($ini));
    }

    #[Test]
    public function phpStillReplacesReferencesInSectionNamesKeysAndExpressions(): void
    {
        putenv('KC_INI_TEST=5');

        try {
            self::assertSame(
                ['5' => ['a' => ['5' => 'x'], 'b' => 7]],
                $this->load("[\${KC_INI_TEST}]\na[\${KC_INI_TEST}] = x\nb = \${KC_INI_TEST} | 2"),
            );
        } finally {
            putenv('KC_INI_TEST');
        }
    }

    #[Test]
    public function aReferenceThatIsNotClosedIsASyntaxError(): void
    {
        $this->expectException(ParseErrorException::class);

        $this->load("a = \${KC_NOPE\nb = 1}");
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
