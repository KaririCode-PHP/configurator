<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Loader;

use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Core\Loader\YamlLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Small documents for each construct of the supported YAML 1.2 subset,
 * with the result YAML 1.2 (PyYAML on the differential corpus) gives,
 * and the failures the loader reports for what the subset excludes.
 */
final class YamlCorpusTest extends TestCase
{
    private string $path;

    #[\Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/kariricode-yaml-corpus-' . bin2hex(random_bytes(4)) . '.yaml';
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>}>
     */
    public static function documents(): iterable
    {
        yield 'CRLF line endings' => ["a: 1\r\nb: two\r\n", ['a' => 1, 'b' => 'two']];
        yield 'CR line endings' => ["a: 1\rb: two\r", ['a' => 1, 'b' => 'two']];
        yield 'byte order mark' => ["\xEF\xBB\xBFa: 1\n", ['a' => 1]];
        yield 'markers with trailing spaces' => ["--- \na: 1\n... \n", ['a' => 1]];
        yield 'directive' => ["%YAML 1.2\n---\na: 1\n", ['a' => 1]];
        yield 'keep chomping at the end of the file' => ["text: |+\n  line\n", ['text' => "line\n"]];
        yield 'keep chomping before a key' => ["text: |+\n  line\n\n\nnext: 1\n", ['text' => "line\n\n\n", 'next' => 1]];
        yield 'strip chomping, folded' => ["text: >-\n  one\n  two\n", ['text' => 'one two']];
        yield 'folding keeps more-indented lines' => ["text: >\n  one\n    indented\n  two\n\n  three\n", ['text' => "one\n  indented\ntwo\nthree\n"]];
        yield 'indentation indicator' => ["text: |2\n    two spaces kept\n  base\n", ['text' => "  two spaces kept\nbase\n"]];
        yield 'indicators in either order' => ["a: |-2\n   x\nb: |2-\n   y\n", ['a' => ' x', 'b' => ' y']];
        yield 'empty block scalar' => ["text: |\nnext: 1\n", ['text' => '', 'next' => 1]];
        yield 'multi-line flow sequence with comments' => ["list: [a, # first\n  b,\n  # comment line\n  c]\n", ['list' => ['a', 'b', 'c']]];
        yield 'flow mapping' => ["map: {a: 1, 'b': \"two\", c}\n", ['map' => ['a' => 1, 'b' => 'two', 'c' => null]]];
        yield 'nested flow collections' => ["x: [[1, 2], {k: [3]}]\n", ['x' => [[1, 2], ['k' => [3]]]]];
        yield 'quoted and spaced keys' => ["\"quoted key\": 1\n'single': 2\nspaced : 3\n", ['quoted key' => 1, 'single' => 2, 'spaced' => 3]];
        yield 'quoted key with a colon' => ["\"a:b\": 1\n", ['a:b' => 1]];
        yield 'empty quoted strings' => ["a: \"\"\nb: ''\n", ['a' => '', 'b' => '']];
        yield 'escaped single quote' => ["a: 'it''s'\n", ['a' => "it's"]];
        yield 'double-quoted escapes' => ["a: \"tab\\tnl\\nq\\\"bs\\\\x\\x41u\\u00e9U\\U0001F600\"\n", ['a' => "tab\tnl\nq\"bs\\xAu\u{e9}U\u{1F600}"]];
        yield 'integers in every radix' => [
            "a: 0b101\nb: 0B11\nc: 0o17\nd: 0O7\ne: 0x1F\nf: -0x1f\ng: -0b11\nh: -0o7\ni: 042\nj: -17\n",
            ['a' => 5, 'b' => 3, 'c' => 15, 'd' => 7, 'e' => 31, 'f' => -31, 'g' => -3, 'h' => -7, 'i' => 42, 'j' => -17],
        ];
        yield 'floats' => ["k: .5\nl: 1.\nm: 1.5e3\nn: -2.5E-2\n", ['k' => 0.5, 'l' => 1.0, 'm' => 1500.0, 'n' => -0.025]];
        yield 'plain scalars that only look like numbers' => [
            "a: x0b101\nb: abc123\nc: v1.5\nd: 0x\ne: 1_000\nf: 0b2\ng: 7up\n",
            ['a' => 'x0b101', 'b' => 'abc123', 'c' => 'v1.5', 'd' => '0x', 'e' => '1_000', 'f' => '0b2', 'g' => '7up'],
        ];
        yield 'numbers with a plus sign, or an exponent without a dot, are text' => [
            "a: +5511999990000\nb: +1.5\nc: 12e4567\nd: 1e3\n",
            ['a' => '+5511999990000', 'b' => '+1.5', 'c' => '12e4567', 'd' => '1e3'],
        ];
        yield 'booleans and nulls' => [
            "a: True\nb: NO\nc: on\nd: Off\ne: yes\nf: null\ng: Null\nh: ~\ni:\n",
            ['a' => true, 'b' => false, 'c' => true, 'd' => false, 'e' => true, 'f' => null, 'g' => null, 'h' => null, 'i' => null],
        ];
        yield 'sequence of sequences' => ["x:\n  - - a\n    - b\n  - - c\n", ['x' => [['a', 'b'], ['c']]]];
        yield 'sequence at the parent key indentation' => ["x:\n- a\n- b\ny: 1\n", ['x' => ['a', 'b'], 'y' => 1]];
        yield 'sequence of mappings' => ["x:\n  - name: a\n    port: 1\n  - name: b\n", ['x' => [['name' => 'a', 'port' => 1], ['name' => 'b']]]];
        yield 'empty items' => ["x:\n  -\n    k: v\n  - ~\n", ['x' => [['k' => 'v'], null]]];
        yield 'top-level sequence' => ["- a\n- b\n", ['a', 'b']];
        yield 'multi-line plain scalar' => ["text: first\n  second\n  third\nnext: 1\n", ['text' => 'first second third', 'next' => 1]];
        yield 'hash signs that are not comments' => ["a: \"#not comment\" # comment\nb: 'x#y'\nc: x#y\n", ['a' => '#not comment', 'b' => 'x#y', 'c' => 'x#y']];
        yield 'colons inside a plain scalar' => ["url: http://example.com:8080/path\n", ['url' => 'http://example.com:8080/path']];
        yield 'asterisks that are not aliases' => ["a: \"*x\"\nb: 'x *y'\nc: x*y\n", ['a' => '*x', 'b' => 'x *y', 'c' => 'x*y']];
        yield 'comments everywhere' => ["# head\na: 1 # tail\n  # indented comment\nb: 2\n", ['a' => 1, 'b' => 2]];
        yield 'key with trailing spaces' => ["parent:   \n  child: 1\n", ['parent' => ['child' => 1]]];
        yield 'CRLF line endings in a block scalar' => ["a: |\r\n  x\r\n  y\r\n", ['a' => "x\ny\n"]];
        yield 'folded scalar with blank and more-indented lines' => [
            "a: >\n  one\n  two\n\n  three\n\n\n  four\n    indented\n  five\nb: end\n",
            ['a' => "one two\nthree\n\nfour\n  indented\nfive\n", 'b' => 'end'],
        ];
        yield 'block scalar as a sequence item' => ["items:\n  - |\n    one\n    two\n  - plain\n", ['items' => ["one\ntwo\n", 'plain']]];
        yield 'keys with brackets, braces and a hash' => ["a[0]: 1\nb{c}: 2\nd#e: 3\n", ['a[0]' => 1, 'b{c}' => 2, 'd#e' => 3]];
        yield 'text that resembles an anchor, a merge key or an alias' => [
            "a: '- &x'\nb: '<<: y'\nc: b - *c\n",
            ['a' => '- &x', 'b' => '<<: y', 'c' => 'b - *c'],
        ];
        yield 'indicators that start no name, or no node' => [
            "a: */5 * * * *\nb: [*.log, '*x', \"&y\", x&y]\nc: Hello, *world\nd: b [*x]\ne: Hi !you\nf: !\n",
            ['a' => '*/5 * * * *', 'b' => ['*.log', '*x', '&y', 'x&y'], 'c' => 'Hello, *world', 'd' => 'b [*x]', 'e' => 'Hi !you', 'f' => '!'],
        ];
        yield 'indicators inside a folded plain scalar, a comment and a block scalar' => [
            "a: foo\n  *bar\n  !baz\nb: [foo\n  *bar, # , *x\n  1]\nc: |\n  *x\n  [&y]\n",
            ['a' => 'foo *bar !baz', 'b' => ['foo *bar', 1], 'c' => "*x\n[&y]\n"],
        ];
        yield 'the largest and the smallest integer in every radix' => [
            'a: 9223372036854775807' . "\nb: -9223372036854775808\nc: 0x7FFFFFFFFFFFFFFF\nd: -0x8000000000000000\n"
                . "e: 0o777777777777777777777\nf: -0o1000000000000000000000\n"
                . 'g: 0b' . str_repeat('1', 63) . "\nh: -0b1" . str_repeat('0', 63) . "\ni: 000000000000000000000000000000017\n",
            [
                'a' => PHP_INT_MAX, 'b' => PHP_INT_MIN, 'c' => PHP_INT_MAX, 'd' => PHP_INT_MIN, 'e' => PHP_INT_MAX,
                'f' => PHP_INT_MIN, 'g' => PHP_INT_MAX, 'h' => PHP_INT_MIN, 'i' => 17,
            ],
        ];
        yield 'multi-line flow sequence with a blank line and a folded item' => ["list: [a,\n\n  b\n  c]\n", ['list' => ['a', 'b c']]];
        yield 'multi-line flow mapping' => ["map: {a: 1,\n  b: 2}\n", ['map' => ['a' => 1, 'b' => 2]]];
        yield 'flow collections without spaces, JSON-style keys and a key without a value first' => [
            "x: [a,b]\ny: {\"k\":1}\nz: {c, d: 1}\n",
            ['x' => ['a', 'b'], 'y' => ['k' => 1], 'z' => ['c' => null, 'd' => 1]],
        ];
        yield 'pairs without braces in a flow sequence' => [
            "a: [home: /, 'k': [x], \"j\":1, b: , c:d, http://h]\n",
            ['a' => [['home' => '/'], ['k' => ['x']], ['j' => 1], ['b' => null], 'c:d', 'http://h']],
        ];
        yield 'the same key at several levels' => ["a: {a: 1}\nb:\n  - a: 2\n  - a: 3\n", ['a' => ['a' => 1], 'b' => [['a' => 2], ['a' => 3]]]];
        yield 'markers and comments around one document' => [
            "# head\n%YAML 1.2\n---\na: |\n  ---\n  ...\nb: 1\n...\n# tail\n\n---\n",
            ['a' => "---\n...\n", 'b' => 1],
        ];
        yield 'quote characters and radix prefixes inside plain scalars' => [
            "a: x\"\nb: y'\nc: x0o7\nd: x0x1F\n",
            ['a' => 'x"', 'b' => "y'", 'c' => 'x0o7', 'd' => 'x0x1F'],
        ];
        yield 'escaped quotes and hashes inside quoted scalars' => [
            "a: \"say \\\"hi\\\" # not a comment\"\nb: 'it''s # here'\n",
            ['a' => 'say "hi" # not a comment', 'b' => "it's # here"],
        ];
        // YAML 1.2 separates a comment with spaces or tabs; PyYAML, a YAML 1.1 parser, rejects the tab.
        yield 'comments after a tab and without a space after the hash' => ["a: 1\t# note\nb: 2 #note\n", ['a' => 1, 'b' => 2]];
        yield 'backslashes in a block scalar' => ["a: |\n  C:\\dir\\new\n", ['a' => "C:\\dir\\new\n"]];
        yield 'blank lines after a block scalar' => ["a: |\n  x\n\n\nb: 1\n", ['a' => "x\n", 'b' => 1]];
        yield 'blank lines that keep the spaces past the block indentation' => [
            "a: |\n  x\n   \n  y\nb: >\n  x\n   \n  y\nc: |-\n  x\n    \n",
            ['a' => "x\n \ny\n", 'b' => "x\n \ny\n", 'c' => "x\n  "],
        ];
        yield 'block scalar of blank lines only' => ["a: |\n   \nb: 1\n", ['a' => '', 'b' => 1]];
        yield 'leading blank line as deep as the block' => ["a: |\n  \n  x\n", ['a' => "\nx\n"]];
        yield 'explicit indentation with a deeper leading blank line' => ["a: |2\n     \n  x\n", ['a' => "   \nx\n"]];
        yield 'folded scalar with a leading blank line' => ["a: >\n\n  x\n", ['a' => "\nx\n"]];
        yield 'folded scalar with a blank line after a more-indented one' => ["a: >\n  x\n    more\n\n  y\n", ['a' => "x\n  more\n\ny\n"]];
        yield 'folded scalar with a line one space deeper' => ["a: >\n  a\n   b\n  c\n", ['a' => "a\n b\nc\n"]];
    }

    /**
     * @param array<array-key, mixed> $expected
     */
    #[DataProvider('documents')]
    #[Test]
    public function parsesTheSupportedSubset(string $yaml, array $expected): void
    {
        self::assertSame($expected, $this->load($yaml));
    }

    #[Test]
    public function specialFloats(): void
    {
        $data = $this->load("a: .inf\nb: +.inf\nc: -.inf\nd: .INF\ne: .nan\n");

        self::assertSame([INF, INF, -INF, INF], [$data['a'], $data['b'], $data['c'], $data['d']]);
        self::assertIsFloat($data['e']);
        self::assertNan($data['e']);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function failures(): iterable
    {
        yield 'anchor on line 3' => ["a: 1\nb: 2\nc: &x 3\n", 2822, 'at line 3: YAML anchors (&name) are not supported'];
        yield 'anchor ending a key line' => ["a: &anchor\n  b: 1\n", 2822, 'at line 1: YAML anchors'];
        yield 'anchor on an item' => ["x:\n  - &a 1\n", 2822, 'at line 2: YAML anchors'];
        yield 'alias on line 2' => ["a: 1\nb: *x\n", 2822, 'at line 2: YAML aliases (*name) are not supported'];
        yield 'alias as an item' => ["x:\n  - *a\n", 2822, 'at line 2: YAML aliases'];
        yield 'merge key' => ["<<: *base\n", 2822, 'at line 1: YAML merge keys (<<:) are not supported'];
        yield 'merge key with a space' => ["<< : *base\n", 2822, 'YAML merge keys'];
        yield 'type tag' => ["a: 1\nb: !!str 2\n", 2822, 'at line 2: YAML type tags (!!type, !name) are not supported'];
        yield 'local tag' => ["a: 1\nb: !secret db\n", 2822, 'at line 2: YAML type tags'];
        yield 'verbatim tag' => ["a: !<tag:x> b\n", 2822, 'at line 1: YAML type tags'];
        yield 'tag on an item' => ["- !t x\n", 2822, 'at line 1: YAML type tags'];
        yield 'tag on a key' => ["!t k: v\n", 2822, 'at line 1: YAML type tags'];
        yield 'anchor on a key' => ["&a k: v\n", 2822, 'at line 1: YAML anchors'];
        yield 'anchor on a nested item' => ["- - &a x\n", 2822, 'at line 1: YAML anchors'];
        yield 'alias as a key' => ["*x : v\n", 2822, 'at line 1: YAML aliases'];
        yield 'alias before a comment with quotes' => ["a: *x # \"q\"\n", 2822, 'at line 1: YAML aliases'];
        yield 'alias after a quoted key' => ["'k': *x\n", 2822, 'at line 1: YAML aliases'];
        yield 'alias in a flow sequence' => ["a: 1\nb: [1, *x]\n", 2822, 'at line 2: YAML aliases'];
        yield 'anchor in a flow sequence' => ["a: [&y z]\n", 2822, 'at line 1: YAML anchors'];
        yield 'tag in a flow sequence' => ["a: [ !t z]\n", 2822, 'at line 1: YAML type tags'];
        yield 'alias in a JSON-style mapping' => ["a: {\"k\":*x}\n", 2822, 'at line 1: YAML aliases'];
        yield 'merge key in a flow mapping' => ["a: {<<: {b: 1}}\n", 2822, 'at line 1: YAML merge keys'];
        yield 'alias on a later line of a flow sequence' => ["a: [\n  1,\n  *x]\n", 2822, 'at line 3: YAML aliases'];
        yield 'alias on a later line of a flow mapping' => ["a: {\n  k: *x\n}\n", 2822, 'at line 2: YAML aliases'];
        yield 'type tag on a later line of a flow sequence' => ["a: [\n  !!int 1]\n", 2822, 'at line 2: YAML type tags'];
        yield 'integer beyond 64 bits' => ["a: 9223372036854775808\n", 2820, 'integer does not fit in 64 bits'];
        yield 'negative integer beyond 64 bits' => ["a: -9223372036854775809\n", 2820, 'integer does not fit in 64 bits'];
        yield 'hexadecimal integer beyond 64 bits' => ["a: 0xFFFFFFFFFFFFFFFF\n", 2820, 'integer does not fit in 64 bits'];
        yield 'negative hexadecimal integer beyond 64 bits' => ["a: -0x8000000000000001\n", 2820, 'integer does not fit in 64 bits'];
        yield 'octal integer beyond 64 bits' => ["a: 0o1000000000000000000000\n", 2820, 'integer does not fit in 64 bits'];
        yield 'binary integer beyond 64 bits' => ['a: [0b1' . str_repeat('0', 63) . "]\n", 2820, 'integer does not fit in 64 bits'];
        yield 'tab indentation' => ["a:\n\tb: 1\n", 2822, 'at line 2: Tab indentation is not allowed'];
        yield 'quoted scalar across lines' => ["a: 1\nb: \"open\n  more\"\n", 2822, 'at line 2: quoted scalars spanning several lines'];
        yield 'unterminated flow collection' => ["a: 1\nb: [x,\n  y\n", 2820, 'unterminated flow collection starting on line 2'];
        yield 'bad indentation' => ["a:\n    b: 1\n  c: 2\n", 2820, 'bad indentation at the key "c"'];
        yield 'unknown escape' => ["a: \"\\q\"\n", 2820, 'invalid escape sequence.'];
        yield 'short hexadecimal escape' => ["a: \"\\x4\"\n", 2820, 'invalid escape sequence: expected 2 hexadecimal digits'];
        yield 'short unicode escape' => ["a: \"\\u12G4\"\n", 2820, 'invalid escape sequence: expected 4 hexadecimal digits'];
        yield 'surrogate escape' => ["a: \"\\uD800\"\n", 2820, 'invalid Unicode scalar value'];
        yield 'text after a flow collection' => ["a: [1, 2] x\n", 2820, 'unexpected text after a flow collection'];
        yield 'flow mapping closed by a square bracket' => ["a: {x: 1]\n", 2820, 'mismatched closing bracket in a flow collection'];
        yield 'flow sequence closed by a brace' => ["a: [1, 2}\n", 2820, 'mismatched closing bracket in a flow collection'];
        yield 'crossed nested flow collections' => ["a: [1, {b: 2]}\n", 2820, 'mismatched closing bracket in a flow collection'];
        yield 'mismatch across lines' => ["a: [1,\n  2}\n", 2820, 'mismatched closing bracket in a flow collection'];
        yield 'continuation after a flow collection' => ["a: [1]\n  b\n", 2820, 'cannot follow a flow collection or a quoted scalar'];
        yield 'continuation after a single-quoted scalar' => ["a: 'x'\n  b\n", 2820, 'cannot follow a flow collection or a quoted scalar'];
        yield 'colon inside a comment' => ["a #b: 1\n", 2820, "expected 'key: value' at indentation 0"];
        yield 'leading blank line indented past the block' => ["a: |\n   \n  x\n", 2820, 'a blank line before the first line of a block scalar is indented past it'];
        yield 'line between the key and the block indentation' => ["a: |\n    x\n  y\n", 2820, 'a continuation line cannot follow a flow collection or a quoted scalar'];
        yield 'key inside a plain scalar' => ["a: first\n  b: c\n", 2820, 'a key or a sequence item cannot continue a multi-line plain scalar'];
        yield 'key where an item belongs' => ["x:\n  - a\n  b: 1\n", 2820, "expected a sequence item '- ' at indentation 2"];
        yield 'item where a key belongs' => ["a: 1\n- b\n", 2820, "expected 'key: value' at indentation 0."];
        yield 'repeated key' => ["a: 1\nb: 2\na: 3\n", 2820, 'duplicate key "a"'];
        yield 'repeated key whose first value is null' => ["a:\nb: 2\na: 3\n", 2820, 'duplicate key "a"'];
        yield 'repeated key in two notations' => ["1: a\n\"1\": b\n", 2820, 'duplicate key "1"'];
        yield 'repeated key in an item' => ["x:\n  - b: 1\n    b: 2\n", 2820, 'duplicate key "b"'];
        yield 'repeated key in a flow mapping' => ["x: {b: 1, 'b': 2}\n", 2820, 'duplicate key "b"'];
        yield 'repeated key without a value in a flow mapping' => ["x: {b: 1, b}\n", 2820, 'duplicate key "b"'];
        yield 'second document' => ["a: 1\n---\nb: 2\n", 2822, 'at line 3: a file holds one document'];
        yield 'content after the end of the document' => ["a: 1\n...\nb: 2\n", 2822, 'at line 3: a file holds one document'];
        yield 'second document after comments' => ["--- \na: 1\n--- \n\n# note\nb: 2\n", 2822, 'at line 6: a file holds one document'];
    }

    #[DataProvider('failures')]
    #[Group('fail-closed')]
    #[Test]
    public function rejectsWhatTheSubsetExcludes(string $yaml, int $code, string $message): void
    {
        try {
            $this->load($yaml);
            self::fail('the document must be rejected');
        } catch (ConfigurationException $exception) {
            self::assertSame($code, $exception->getCode());
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }

    #[Test]
    public function aDirectoryIsNotAConfigurationFile(): void
    {
        $this->expectException(FileNotFoundException::class);
        $this->expectExceptionCode(2811);

        new YamlLoader()->load(sys_get_temp_dir());
    }

    /** @return array<array-key, mixed> */
    private function load(string $yaml): array
    {
        file_put_contents($this->path, $yaml);

        return new YamlLoader()->load($this->path);
    }
}
