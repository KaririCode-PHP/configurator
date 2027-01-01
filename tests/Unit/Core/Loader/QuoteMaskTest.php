<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Loader;

use KaririCode\Configurator\Core\Loader\QuoteMask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(QuoteMask::class)]
final class QuoteMaskTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function texts(): iterable
    {
        yield 'nothing quoted' => ['[a, b]', '[a, b]', false];
        yield 'a quoted comma' => ['["a, b", c]', '[~~~~~~, c]', false];
        yield 'an apostrophe in plain text' => ["[it's, b]", "[it's, b]", false];
        yield 'a quote behind a quoted scalar' => ['"a""b', '~~~"b', false];
        yield 'a doubled single quote' => ["['it''s']", '[~~~~~~~]', false];
        yield 'an escaped double quote' => ['["a\"b"]', '[~~~~~~]', false];
        yield 'a backslash in single quotes' => ["['a\\', b]", '[~~~~, b]', false];
        yield 'a value behind a colon' => ['{a: "}"}', '{a: ~~~}', false];
        yield 'a colon that separates nothing' => ['{a:b"c"}', '{a:b"c"}', false];
        yield 'a value right behind the colon' => ['{"a":"b"}', '{~~~:~~~}', false];
        yield 'a sequence item and a complex key' => ['- "a" ? \'b\'', '- ~~~ ? ~~~', false];
        yield 'no end' => ['[a, "b, c', '[a, ~~~~~', true];
        yield 'an end that is escaped' => ['["a\"', '[~~~~', true];
        yield 'an empty scalar' => ['["", \'\']', '[~~, ~~]', false];
        yield 'blanks before the quote' => ["[ \t 'a']", "[ \t ~~~]", false];
        yield 'nothing' => ['', '', false];
    }

    #[Test]
    #[DataProvider('texts')]
    public function quotedSpansAreHidden(string $text, string $expected, bool $open): void
    {
        $mask = new QuoteMask();

        self::assertSame(str_replace('~', QuoteMask::MASK, $expected), $mask->mask($text));
        self::assertSame($open, $mask->isOpen());
    }

    #[Test]
    public function textInPartsIsMaskedLikeTheWholeText(): void
    {
        $words = ['a', '"b, c"', "'d]'", '"e', 'f"', "it's", '[', ']', '{', '}', ',', 'g:', '-', '?', '\\', "''", '"\\"', "'h", 'i:"j"'];
        mt_srand(4_711);

        for ($case = 0; $case < 2_000; ++$case) {
            $parts = [];

            for ($part = mt_rand(1, 6); $part > 0; --$part) {
                $line = implode(mt_rand(0, 1) === 1 ? ' ' : '', array_map(static fn(): string => $words[mt_rand(0, \count($words) - 1)], range(1, mt_rand(1, 5))));
                $parts[] = ($parts === [] ? '' : ' ') . $line;
            }

            $whole = new QuoteMask();
            $inParts = new QuoteMask();
            $text = implode('', $parts);

            self::assertSame($whole->mask($text), implode('', array_map($inParts->mask(...), $parts)), $text);
            self::assertSame($whole->isOpen(), $inParts->isOpen(), $text);
        }
    }
}
