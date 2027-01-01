<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Loader;

use KaririCode\Configurator\Core\Loader\YamlLoader;
use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Exception\ParseErrorException;
use KaririCode\Configurator\Exception\UnsupportedYamlFeatureException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Conformance tests for the YAML config-subset parser.
 *
 * Covers edge cases, unsupported feature detection, and boundary
 * conditions that the basic unit tests do not exercise.
 */
final class YamlEdgeCasesTest extends TestCase
{
    private YamlLoader $loader;
    private string $fixtureDir;

    protected function setUp(): void
    {
        $this->loader = new YamlLoader();
        $this->fixtureDir = sys_get_temp_dir() . '/kariricode_yaml_' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->fixtureDir)) {
            return;
        }

        array_map('unlink', self::filesIn($this->fixtureDir . '/*'));
        rmdir($this->fixtureDir);
    }

    // ── Unsupported Feature Detection ────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function detectsAnchor(): void
    {
        $this->writeFixture('anchor.yaml', <<<'YAML'
            defaults: &defaults
              timeout: 30
            YAML);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('anchors');

        $this->loader->load($this->fixtureDir . '/anchor.yaml');
    }

    #[Test]
    #[Group('fail-closed')]
    public function detectsAlias(): void
    {
        $this->writeFixture('alias.yaml', <<<'YAML'
            production:
              settings: *defaults
            YAML);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('aliases');

        $this->loader->load($this->fixtureDir . '/alias.yaml');
    }

    #[Test]
    #[Group('fail-closed')]
    public function detectsMergeKey(): void
    {
        $this->writeFixture('merge.yaml', <<<'YAML'
            base:
              host: localhost
            production:
              <<: *base
              port: 443
            YAML);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('merge keys');

        $this->loader->load($this->fixtureDir . '/merge.yaml');
    }

    #[Test]
    #[Group('fail-closed')]
    public function detectsTypeTag(): void
    {
        $this->writeFixture('tag.yaml', <<<'YAML'
            port: !!int "8080"
            YAML);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('type tags');

        $this->loader->load($this->fixtureDir . '/tag.yaml');
    }

    #[Test]
    public function detectsTabIndentation(): void
    {
        $this->writeFixture('tabs.yaml', "database:\n\thost: localhost\n");

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Tab indentation');

        $this->loader->load($this->fixtureDir . '/tabs.yaml');
    }

    // ── Valid Edge Cases ─────────────────────────────────────────────────

    #[Test]
    public function emptyFileReturnsEmptyArray(): void
    {
        $this->writeFixture('empty.yaml', '');
        self::assertSame([], $this->loader->load($this->fixtureDir . '/empty.yaml'));
    }

    #[Test]
    public function commentOnlyFileReturnsEmptyArray(): void
    {
        $this->writeFixture('comments.yaml', "# This is a comment\n# Another comment\n");
        self::assertSame([], $this->loader->load($this->fixtureDir . '/comments.yaml'));
    }

    #[Test]
    public function documentMarkersAreSkipped(): void
    {
        $this->writeFixture('markers.yaml', "---\nkey: value\n...\n");
        self::assertSame(['key' => 'value'], $this->loader->load($this->fixtureDir . '/markers.yaml'));
    }

    #[Test]
    public function utf8BomIsStripped(): void
    {
        $this->writeFixture('bom.yaml', "\xEF\xBB\xBFkey: value\n");
        self::assertSame(['key' => 'value'], $this->loader->load($this->fixtureDir . '/bom.yaml'));
    }

    #[Test]
    public function deepNesting(): void
    {
        $yaml = <<<'YAML'
            level1:
              level2:
                level3:
                  level4:
                    value: deep
            YAML;

        $this->writeFixture('deep.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/deep.yaml');

        self::assertSame('deep', self::at($result, 'level1', 'level2', 'level3', 'level4', 'value'));
    }

    #[Test]
    public function mixedScalarTypes(): void
    {
        $yaml = <<<'YAML'
            string: hello
            int: 42
            float: 3.14
            bool_true: true
            bool_false: false
            null_tilde: ~
            null_word: null
            hex: 0xff
            YAML;

        $this->writeFixture('scalars.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/scalars.yaml');

        self::assertSame('hello', $result['string']);
        self::assertSame(42, $result['int']);
        self::assertSame(3.14, $result['float']);
        self::assertTrue($result['bool_true']);
        self::assertFalse($result['bool_false']);
        self::assertNull($result['null_tilde']);
        self::assertNull($result['null_word']);
        self::assertSame(255, $result['hex']);
    }

    #[Test]
    public function quotedStringsPreservedAsStrings(): void
    {
        $yaml = <<<'YAML'
            quoted_true: "true"
            quoted_int: "42"
            quoted_null: "null"
            single_quoted: 'hello world'
            YAML;

        $this->writeFixture('quoted.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/quoted.yaml');

        self::assertSame('true', $result['quoted_true']);
        self::assertSame('42', $result['quoted_int']);
        self::assertSame('null', $result['quoted_null']);
        self::assertSame('hello world', $result['single_quoted']);
    }

    #[Test]
    public function flowSequence(): void
    {
        $yaml = "items: [a, b, c, 1, true]\n";
        $this->writeFixture('flow_seq.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/flow_seq.yaml');

        self::assertSame(['a', 'b', 'c', 1, true], $result['items']);
    }

    #[Test]
    public function flowMapping(): void
    {
        $yaml = "config: {host: localhost, port: 3306}\n";
        $this->writeFixture('flow_map.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/flow_map.yaml');

        self::assertSame(['host' => 'localhost', 'port' => 3306], $result['config']);
    }

    #[Test]
    public function blockSequence(): void
    {
        $yaml = <<<'YAML'
            middleware:
              - auth
              - cors
              - logging
            YAML;

        $this->writeFixture('block_seq.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/block_seq.yaml');

        self::assertSame(['auth', 'cors', 'logging'], $result['middleware']);
    }

    #[Test]
    public function literalBlockScalar(): void
    {
        $yaml = "description: |\n  Line one\n  Line two\n  Line three\n";
        $this->writeFixture('literal.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/literal.yaml');

        // Clip chomping (YAML 1.2, section 8.1.1.2): one final line break.
        self::assertSame("Line one\nLine two\nLine three\n", $result['description']);
    }

    #[Test]
    public function foldedBlockScalar(): void
    {
        $yaml = "description: >\n  This is a long\n  description that\n  wraps.\n";
        $this->writeFixture('folded.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/folded.yaml');

        self::assertSame("This is a long description that wraps.\n", $result['description']);
    }

    #[Test]
    public function inlineCommentStripping(): void
    {
        $yaml = "key: value # this is a comment\nother: 42 # another\n";
        $this->writeFixture('inline_comments.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/inline_comments.yaml');

        self::assertSame('value', $result['key']);
        self::assertSame(42, $result['other']);
    }

    #[Test]
    public function quotedStringWithHash(): void
    {
        $yaml = "color: \"#ff0000\"\n";
        $this->writeFixture('hash_in_string.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/hash_in_string.yaml');

        self::assertSame('#ff0000', $result['color']);
    }

    #[Test]
    public function colonInQuotedValue(): void
    {
        $yaml = "url: \"https://example.com:8080\"\n";
        $this->writeFixture('colon_quoted.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/colon_quoted.yaml');

        self::assertSame('https://example.com:8080', $result['url']);
    }

    #[Test]
    public function nestedSequenceOfMappings(): void
    {
        $yaml = <<<'YAML'
            servers:
              -
                host: server1
                port: 80
              -
                host: server2
                port: 443
            YAML;

        $this->writeFixture('seq_of_maps.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/seq_of_maps.yaml');

        self::assertCount(2, (array) $result['servers']);
        self::assertSame('server1', self::at($result, 'servers', 0, 'host'));
        self::assertSame(443, self::at($result, 'servers', 1, 'port'));
    }

    #[Test]
    public function specialFloatValues(): void
    {
        $yaml = <<<'YAML'
            pos_inf: .inf
            neg_inf: -.inf
            not_a_number: .nan
            YAML;

        $this->writeFixture('special_floats.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/special_floats.yaml');

        self::assertSame(INF, $result['pos_inf']);
        self::assertSame(-INF, $result['neg_inf']);
        self::assertNan($result['not_a_number']);
    }

    #[Test]
    public function binaryAndOctalIntegers(): void
    {
        // Regression: intval(.., 0) does not recognize 0b/0o prefixes and
        // silently returns 0. These must convert to their real values.
        $yaml = <<<'YAML'
            binary: 0b1010
            octal: 0o17
            neg_binary: -0b101
            hex: 0xff
            leading_zero: 0755
            YAML;

        $this->writeFixture('radix_ints.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/radix_ints.yaml');

        self::assertSame(10, $result['binary']);
        self::assertSame(15, $result['octal']);
        self::assertSame(-5, $result['neg_binary']);
        self::assertSame(255, $result['hex']);
        // YAML 1.2: a leading zero is decimal, not octal.
        self::assertSame(755, $result['leading_zero']);
    }

    #[Test]
    public function emptyFlowCollections(): void
    {
        $yaml = "empty_list: []\nempty_map: {}\n";
        $this->writeFixture('empty_flow.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/empty_flow.yaml');

        self::assertSame([], $result['empty_list']);
        self::assertSame([], $result['empty_map']);
    }

    #[Test]
    public function nestedFlowCollections(): void
    {
        $yaml = "matrix: [[1, 2], [3, 4]]\n";
        $this->writeFixture('nested_flow.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/nested_flow.yaml');

        self::assertSame([[1, 2], [3, 4]], $result['matrix']);
    }

    #[Test]
    public function asteriskInQuotedStringDoesNotTriggerAliasDetection(): void
    {
        $yaml = "pattern: \"*.log\"\n";
        $this->writeFixture('glob_pattern.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/glob_pattern.yaml');

        self::assertSame('*.log', $result['pattern']);
    }

    #[Test]
    public function envVarPlaceholderSurvivesParsing(): void
    {
        $yaml = <<<'YAML'
            database:
              host: "${DB_HOST:localhost}"
              port: "${DB_PORT:5432}"
            YAML;

        $this->writeFixture('env_placeholders.yaml', $yaml);
        $result = $this->loader->load($this->fixtureDir . '/env_placeholders.yaml');

        self::assertSame('${DB_HOST:localhost}', self::at($result, 'database', 'host'));
        self::assertSame('${DB_PORT:5432}', self::at($result, 'database', 'port'));
    }

    // ── Utility ──────────────────────────────────────────────────────────

    // ── Structure Regressions (V4.2 deep review) ─────────────────────────

    #[Test]
    public function sequenceOfMappingsWithInlineFirstKey(): void
    {
        $result = $this->parseYaml("servers:\n  - host: a\n    port: 1\n  - host: b\n    port: 2\n");

        self::assertSame([['host' => 'a', 'port' => 1], ['host' => 'b', 'port' => 2]], $result['servers']);
    }

    #[Test]
    public function sequenceAtParentKeyIndentation(): void
    {
        $result = $this->parseYaml("middleware:\n- auth\n- cors\nnext: 1\n");

        self::assertSame(['middleware' => ['auth', 'cors'], 'next' => 1], $result);
    }

    #[Test]
    public function nestedSequenceInsideMappingItem(): void
    {
        $result = $this->parseYaml("jobs:\n  - name: build\n    steps:\n      - checkout\n      - test\n");

        self::assertSame([['name' => 'build', 'steps' => ['checkout', 'test']]], $result['jobs']);
    }

    #[Test]
    public function sequenceOfSequencesOnDashLine(): void
    {
        $result = $this->parseYaml("m:\n  - - 1\n    - 2\n  - - 3\n");

        self::assertSame([[1, 2], [3]], $result['m']);
    }

    #[Test]
    public function topLevelSequence(): void
    {
        self::assertSame(['a', ['b' => 1, 'c' => 2]], $this->parseYaml("- a\n- b: 1\n  c: 2\n"));
    }

    #[Test]
    public function indentedCommentIsNotAKey(): void
    {
        self::assertSame(['a' => ['b' => 1]], $this->parseYaml("a:\n  # note: not a key\n  b: 1\n"));
    }

    // ── Block Scalar Regressions ─────────────────────────────────────────

    #[Test]
    public function literalBlockKeepsBlankLinesAndHashContent(): void
    {
        $result = $this->parseYaml("script: |\n  #!/bin/bash\n\n  echo hi\nnext: x\n");

        self::assertSame("#!/bin/bash\n\necho hi\n", $result['script']);
        self::assertSame('x', $result['next']);
    }

    #[Test]
    public function stripChompingIndicators(): void
    {
        $result = $this->parseYaml("a: |-\n  keep\n  this\nb: >-\n  one\n  two\n");

        self::assertSame("keep\nthis", $result['a']);
        self::assertSame('one two', $result['b']);
    }

    #[Test]
    public function keepChompingIndicator(): void
    {
        self::assertSame("x\n\n", $this->parseYaml("a: |+\n  x\n\nb: 1\n")['a']);
    }

    #[Test]
    public function explicitIndentationIndicator(): void
    {
        self::assertSame("  indented\nbase\n", $this->parseYaml("a: |2\n    indented\n  base\n")['a']);
    }

    #[Test]
    public function foldedBlockKeepsParagraphs(): void
    {
        self::assertSame("p1 l1 p1 l2\np2\n", $this->parseYaml("a: >\n  p1 l1\n  p1 l2\n\n  p2\n")['a']);
    }

    // ── Scalar and Flow Regressions ──────────────────────────────────────

    #[Test]
    public function escapedBackslashBeforeClosingQuote(): void
    {
        $result = $this->parseYaml("paths: [\"C:\\\\\", \"D:\\\\\"]\np: \"C:\\\\\" # win\n");

        self::assertSame(['C:\\', 'D:\\'], $result['paths']);
        self::assertSame('C:\\', $result['p']);
    }

    #[Test]
    public function doubleQuotedUnicodeEscapes(): void
    {
        self::assertSame('café A 🔐', $this->parseYaml('a: "caf\\u00e9 \\x41 \\U0001F510"' . "\n")['a']);
    }

    #[Test]
    public function apostropheInPlainScalarDoesNotHideComment(): void
    {
        self::assertSame("it's fine", $this->parseYaml("msg: it's fine # c\n")['msg']);
    }

    #[Test]
    public function multiLineFlowCollection(): void
    {
        self::assertSame([80, 443], $this->parseYaml("ports: [\n  80,\n  443, # https\n]\n")['ports']);
    }

    #[Test]
    public function multiLinePlainScalarIsFolded(): void
    {
        $result = $this->parseYaml("desc: this is a long\n  description text\nnext: 1\n");

        self::assertSame('this is a long description text', $result['desc']);
    }

    // ── Failing Loudly ───────────────────────────────────────────────────

    #[Test]
    public function orphanIndentationIsRejected(): void
    {
        $this->expectException(ParseErrorException::class);
        $this->expectExceptionCode(2820);

        $this->parseYaml("a: 1\n  b: 2\n");
    }

    #[Test]
    public function multiLineQuotedScalarIsUnsupported(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(2822);

        $this->parseYaml("a: \"first\n  second\"\n");
    }

    #[Test]
    public function unsupportedFeatureKeepsItsErrorCode(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(2822);

        $this->parseYaml("defaults: &d\n  t: 1\n");
    }

    /**
     * @return array<array-key, mixed>
     */
    private function parseYaml(string $yaml): array
    {
        $this->writeFixture('case.yaml', $yaml);

        return $this->loader->load($this->fixtureDir . '/case.yaml');
    }

    private function writeFixture(string $filename, string $content): void
    {
        if (!is_dir($this->fixtureDir)) {
            mkdir($this->fixtureDir, 0755, true);
        }

        file_put_contents($this->fixtureDir . '/' . $filename, $content);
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

    #[Test]
    public function aLongFlowCollectionIsReadLineByLine(): void
    {
        $lines = 3_000;
        $yaml = "items: [\n" . implode("\n", array_map(static fn(int $id): string => "  {id: {$id}, name: \"n, {$id}\"},", range(1, $lines))) . "\n]\n";
        $this->writeFixture('long.yaml', $yaml);
        $started = hrtime(true);

        $items = new YamlLoader()->load($this->fixtureDir . '/long.yaml')['items'] ?? null;

        // Scanning the joined text again for each line took minutes
        self::assertLessThan(10.0, (hrtime(true) - $started) / 1e9);
        self::assertIsArray($items);
        self::assertCount($lines, $items);
        self::assertSame(['id' => $lines, 'name' => "n, {$lines}"], $items[$lines - 1]);
    }

    #[Test]
    public function aMergeKeySplitOverTwoLinesOfAFlowCollectionIsRefused(): void
    {
        $this->writeFixture('merge.yaml', "a: {b: 1, <<\n  : c}");

        $this->expectException(UnsupportedYamlFeatureException::class);
        $this->expectExceptionMessage('line 2');

        new YamlLoader()->load($this->fixtureDir . '/merge.yaml');
    }
}
