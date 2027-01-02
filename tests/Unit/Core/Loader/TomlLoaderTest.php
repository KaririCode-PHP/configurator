<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Loader;

use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Exception\ParseErrorException;
use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Core\Loader\TomlLoader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TomlLoaderTest extends TestCase
{
    private TomlLoader $loader;
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->loader = new TomlLoader();
        $this->fixtureDir = sys_get_temp_dir() . '/kariricode_toml_' . bin2hex(random_bytes(4));
        mkdir($this->fixtureDir, 0o755, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', self::filesIn($this->fixtureDir . '/*'));
        rmdir($this->fixtureDir);
    }

    // ── Extension Support ────────────────────────────────────────────────

    #[Test]
    public function supportsTomlExtension(): void
    {
        self::assertTrue($this->loader->supports('toml'));
        self::assertFalse($this->loader->supports('ini'));
    }

    // ── Scalars ──────────────────────────────────────────────────────────

    #[Test]
    public function stringIntFloatBool(): void
    {
        $result = $this->load("name = \"KaririCode\"\nport = 8080\nratio = 3.14\ndebug = true\n");

        self::assertSame('KaririCode', $result['name']);
        self::assertSame(8080, $result['port']);
        self::assertSame(3.14, $result['ratio']);
        self::assertTrue($result['debug']);
    }

    #[Test]
    public function integerRadixes(): void
    {
        $result = $this->load("h = 0xff\no = 0o17\nb = 0b1010\nsep = 1_000_000\n");

        self::assertSame(255, $result['h']);
        self::assertSame(15, $result['o']);
        self::assertSame(10, $result['b']);
        self::assertSame(1000000, $result['sep']);
    }

    #[Test]
    public function literalStringHasNoEscapes(): void
    {
        $result = $this->load("path = 'C:\\Users\\raw'\n");

        self::assertSame('C:\\Users\\raw', $result['path']);
    }

    #[Test]
    public function basicStringEscapes(): void
    {
        $result = $this->load('msg = "line1\nline2\ttab"' . "\n");

        self::assertSame("line1\nline2\ttab", $result['msg']);
    }

    #[Test]
    public function unicodeEscape(): void
    {
        $result = $this->load('emoji = "caf\u00e9 \u20ac \U0001F510"' . "\n");

        self::assertSame('café € 🔐', $result['emoji']);
    }

    #[Test]
    public function infinityAndNan(): void
    {
        $result = $this->load("a = inf\nb = -inf\nc = nan\n");

        self::assertSame(INF, $result['a']);
        self::assertSame(-INF, $result['b']);
        self::assertNan($result['c']);
    }

    // ── Tables and Keys ──────────────────────────────────────────────────

    #[Test]
    public function table(): void
    {
        $result = $this->load("[database]\nhost = \"localhost\"\nport = 5432\n");

        self::assertSame('localhost', self::at($result, 'database', 'host'));
        self::assertSame(5432, self::at($result, 'database', 'port'));
    }

    #[Test]
    public function dottedTable(): void
    {
        $result = $this->load("[a.b.c]\nvalue = 1\n");

        self::assertSame(1, self::at($result, 'a', 'b', 'c', 'value'));
    }

    #[Test]
    public function dottedKeys(): void
    {
        $result = $this->load("server.host = \"web1\"\nserver.port = 80\n");

        self::assertSame('web1', self::at($result, 'server', 'host'));
        self::assertSame(80, self::at($result, 'server', 'port'));
    }

    #[Test]
    public function twoTables(): void
    {
        $result = $this->load("[app]\nname = \"x\"\n\n[db]\nname = \"y\"\n");

        self::assertSame('x', self::at($result, 'app', 'name'));
        self::assertSame('y', self::at($result, 'db', 'name'));
    }

    // ── Arrays and Inline Tables ─────────────────────────────────────────

    #[Test]
    public function arrays(): void
    {
        $result = $this->load("ports = [80, 443, 8080]\nhosts = [\"a\", \"b\"]\n");

        self::assertSame([80, 443, 8080], $result['ports']);
        self::assertSame(['a', 'b'], $result['hosts']);
    }

    #[Test]
    public function nestedArray(): void
    {
        $result = $this->load("matrix = [[1, 2], [3, 4]]\n");

        self::assertSame([[1, 2], [3, 4]], $result['matrix']);
    }

    #[Test]
    public function multiLineArray(): void
    {
        $result = $this->load("items = [\n  1,\n  2,\n  3,\n]\n");

        self::assertSame([1, 2, 3], $result['items']);
    }

    #[Test]
    public function bracketsAndQuotesInTheStringsOfAMultiLineArrayAreText(): void
    {
        $result = $this->load(<<<'TOML'
            items = [
              "a]", # ] is "text" here
              '[b', "c\"]",
              [1,
               2],
            ]
            next = 1
            TOML);

        self::assertSame(['items' => ['a]', '[b', 'c"]', [1, 2]], 'next' => 1], $result);
    }

    #[Test]
    public function aLongArrayIsReadLineByLine(): void
    {
        $lines = 10_000;
        $toml = "items = [\n" . implode("\n", array_map(static fn(int $id): string => "  \"n, {$id}\",", range(1, $lines))) . "\n]\n";
        $started = hrtime(true);

        $items = $this->load($toml)['items'] ?? null;

        // Scanning the joined text again for each line took about a minute
        self::assertLessThan(10.0, (hrtime(true) - $started) / 1e9);
        self::assertIsArray($items);
        self::assertCount($lines, $items);
        self::assertSame("n, {$lines}", $items[$lines - 1]);
    }

    #[Test]
    public function inlineTable(): void
    {
        $result = $this->load("point = { x = 1, y = 2 }\n");

        self::assertSame(['x' => 1, 'y' => 2], $result['point']);
    }

    #[Test]
    public function emptyCollections(): void
    {
        $result = $this->load("a = []\nb = {}\n");

        self::assertSame([], $result['a']);
        self::assertSame([], $result['b']);
    }

    // ── Comments ─────────────────────────────────────────────────────────

    #[Test]
    public function commentsStripped(): void
    {
        $result = $this->load("# full line\nkey = \"val\"  # trailing\n");

        self::assertSame('val', $result['key']);
    }

    #[Test]
    public function hashInsideStringPreserved(): void
    {
        $result = $this->load("url = \"http://example.com#frag\"\n");

        self::assertSame('http://example.com#frag', $result['url']);
    }

    // ── Unsupported Feature Detection ────────────────────────────────────

    #[Test]
    public function detectsArrayOfTables(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('arrays of tables');

        $this->load("[[products]]\nname = \"x\"\n");
    }

    #[Test]
    public function detectsMultiLineString(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('multi-line strings');

        $this->load("desc = \"\"\"\nmany\nlines\n\"\"\"\n");
    }

    #[Test]
    public function detectsDateTime(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('date/time');

        $this->load("created = 1979-05-27T07:32:00Z\n");
    }

    // ── Errors ───────────────────────────────────────────────────────────

    #[Test]
    public function throwsForNonExistentFile(): void
    {
        $this->expectException(FileNotFoundException::class);

        $this->loader->load($this->fixtureDir . '/missing.toml');
    }

    // ── Utility ──────────────────────────────────────────────────────────

    // ── Strictness Regressions (V4.2 deep review) ────────────────────────

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDocuments(): iterable
    {
        yield 'unquoted string' => ["mode = production\n"];
        yield 'typo in number' => ["port = 80a\n"];
        yield 'leading zero' => ["x = 0755\n"];
        yield 'double underscore' => ["x = 1__0\n"];
        yield 'signed binary' => ["x = -0b1\n"];
        yield 'uppercase inf' => ["x = INF\n"];
        yield 'invalid escape' => ["s = \"\\q\"\n"];
        yield 'surrogate escape' => ["s = \"\\uD800\"\n"];
        yield 'empty key segment' => ["a..b = 1\n"];
        yield 'duplicate key' => ["a = 1\na = 2\n"];
        yield 'duplicate table' => ["[a]\nx = 1\n[a]\ny = 2\n"];
        yield 'extending a value' => ["a = 1\na.b = 2\n"];
        yield 'header over dotted table' => ["[fruit]\napple.color = \"red\"\n[fruit.apple]\n"];
        yield 'inline table trailing comma' => ["pt = { x = 1, }\n"];
        yield 'missing array comma' => ["a = [1 2]\n"];
        yield 'unterminated string' => ["s = \"abc\n"];
        yield 'unterminated string in a multi-line array' => ["a = [\n  \"b,\n  \"c\",\n]\n"];
        yield 'integer overflow' => ["x = 9223372036854775808\n"];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidDocuments')]
    #[Test]
    public function rejectsInvalidDocument(string $toml): void
    {
        $this->expectException(ParseErrorException::class);
        $this->expectExceptionCode(2820);

        $this->load($toml);
    }

    #[Test]
    public function escapedBackslashBeforeClosingQuote(): void
    {
        $data = $this->load("paths = [\"C:\\\\\", \"D:\\\\\"]\np = \"C:\\\\\" # win\n");

        self::assertSame(['C:\\', 'D:\\'], $data['paths']);
        self::assertSame('C:\\', $data['p']);
    }

    #[Test]
    public function quotedEmptyAndDottedKeySegments(): void
    {
        self::assertSame(['' => 1, 'a' => ['b.c' => 2]], $this->load("\"\" = 1\na.\"b.c\" = 2\n"));
    }

    #[Test]
    public function subTableOfDottedTableIsAllowed(): void
    {
        $data = $this->load("[fruit]\napple.color = \"red\"\n[fruit.apple.texture]\nsmooth = true\n");

        self::assertSame(['color' => 'red', 'texture' => ['smooth' => true]], self::at($data, 'fruit', 'apple'));
    }

    #[Test]
    public function errorReportsRealPathAndLineAfterMultiLineArray(): void
    {
        $path = $this->fixtureDir . '/diag.toml';
        file_put_contents($path, "items = [\n  1,\n  2,\n]\nport = 80a\n");

        try {
            $this->loader->load($path);
            self::fail('Expected ParseErrorException');
        } catch (ParseErrorException $exception) {
            self::assertStringContainsString($path, $exception->getMessage());
            self::assertStringContainsString('on line 5', $exception->getMessage());
        }
    }

    #[Test]
    public function unsupportedFeatureKeepsItsErrorCode(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(2823);

        $this->load("[[products]]\nname = \"x\"\n");
    }

    // ── Definition rules ─────────────────────────────────────────────────

    #[Test]
    public function aValueCannotBecomeATable(): void
    {
        foreach (["a = 1\na.b = 2\n", "a = 1\n[a.b]\n"] as $document) {
            try {
                $this->load($document);
                self::fail('a value cannot be extended: ' . $document);
            } catch (ParseErrorException $exception) {
                self::assertStringContainsString('key "a" is not a table', $exception->getMessage());
            }
        }
    }

    #[Test]
    public function aHeaderTableKeepsItsOriginBelowAChild(): void
    {
        $this->expectException(ParseErrorException::class);
        $this->expectExceptionMessage('table "a" is already defined');

        $this->load("[a]\n[a.b]\n[a]\n");
    }

    #[Test]
    public function aParentDeclaredAfterItsChildIsAllowedOnce(): void
    {
        self::assertSame(['a' => ['b' => ['x' => 1], 'y' => 2]], $this->load("[a.b]\nx = 1\n[a]\ny = 2\n"));
    }

    #[Test]
    public function aDottedKeyBelowAHeaderCreatesItsTables(): void
    {
        self::assertSame(['a' => ['b' => ['c' => 1], 'd' => 2]], $this->load("[a]\nb.c = 1\nd = 2\n"));
    }

    #[Test]
    public function quotedKeysThatLookLikePathsAreDistinct(): void
    {
        self::assertSame(['ab' => 1, 'a:b' => 2, 'a' => ['b' => 3]], $this->load("\"ab\" = 1\n\"a:b\" = 2\na.b = 3\n"));
    }

    #[Test]
    public function aDuplicateDottedKeyIsNamedInFull(): void
    {
        $this->expectException(ParseErrorException::class);
        $this->expectExceptionMessage('duplicate key "a.b" on line 2');

        $this->load("a.b = 1\na.b = 2\n");
    }

    /** @return array<mixed> */
    private function load(string $content): array
    {
        $path = $this->fixtureDir . '/config.toml';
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
