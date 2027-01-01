<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Loader;

/**
 * Hides the quoted spans of YAML text, so structural scans ignore quoted
 * content. The text may arrive in parts: a long flow collection is read
 * line by line, and each line is scanned once.
 *
 * A quote opens a scalar only where YAML allows one to start: at the
 * beginning, after a flow indicator, or after ": ", "- ", "? ". An
 * apostrophe inside plain text (it's) is literal.
 *
 * Preconditions: one instance per text; a part begins with a space or a tab
 * when another one came before it, because the last character of a part is
 * read as if a space followed.
 *
 * Thread-safety: mutable while one text is read; never shared.
 *
 * Side effects: none outside the instance.
 *
 * Example:
 *
 *     $mask = new QuoteMask();
 *     $mask->mask('["a, b"');   // '[', six MASK bytes: the comma is hidden
 *     $mask->mask(' , "c]" ]'); // ' , ', four MASK bytes, ' ]'
 *
 * References: YAML 1.2 §7.3 (Flow Scalar Styles), ADR-003.
 *
 * @internal Scanner state of YamlLoader.
 * @since 7.2.0
 */
final class QuoteMask
{
    /** Replaces each byte of a quoted span, delimiters included, so positions stay. */
    public const string MASK = "\x00";

    private const string BLANK = " \t";

    /** The quote that the text so far leaves open, or '' */
    private string $open = '';

    /** Whether a quote that comes next opens a scalar */
    private bool $mayOpen = true;

    /** Whether the last part ended between a backslash and the character it escapes */
    private bool $escaped = false;

    /** The next part of the text, with MASK in place of what is quoted. */
    public function mask(string $part): string
    {
        $masked = '';
        $length = strlen($part);
        $position = 0;

        while ($position < $length) {
            if ($this->open !== '') {
                $end = $this->endOfSpan($part, $position);
                $masked .= str_repeat(self::MASK, $end - $position);
                $position = $end;

                continue;
            }

            $plain = strcspn(string: $part, characters: '"\'', offset: $position);
            $masked .= $this->plain(part: $part, position: $position, length: $plain);
            $position += $plain;

            if ($position < $length) {
                $masked .= $this->quote($part[$position]);
                ++$position;
            }
        }

        return $masked;
    }

    /** Whether a quoted scalar has no end in the text so far. */
    public function isOpen(): bool
    {
        return $this->open !== '';
    }

    /** Text without a quote; its last character decides what a quote behind it means. */
    private function plain(string $part, int $position, int $length): string
    {
        $text = substr(string: $part, offset: $position, length: $length);
        $last = strlen(rtrim($text, self::BLANK)) - 1;

        if ($last >= 0) {
            $this->mayOpen = self::opensBefore($text[$last], $part[$position + $last + 1] ?? ' ');
        }

        return $text;
    }

    private function quote(string $quote): string
    {
        if ($this->mayOpen) {
            $this->open = $quote;
        }

        $masked = $this->mayOpen ? self::MASK : $quote;
        $this->mayOpen = false;

        return $masked;
    }

    /** The offset behind the open span, or the length of the part when the span goes on. */
    private function endOfSpan(string $part, int $position): int
    {
        $length = strlen($part);

        if ($this->escaped) {
            $this->escaped = false;
            ++$position;
        }

        while (($position += strcspn(string: $part, characters: $this->open === '"' ? '"\\' : "'", offset: $position)) < $length) {
            $isPair = $part[$position] === '\\' || ($this->open === "'" && ($part[$position + 1] ?? '') === "'");

            if (!$isPair) {
                $this->open = '';

                return $position + 1;
            }

            $position += 2;
        }

        $this->escaped = $position > $length;

        return $length;
    }

    private static function opensBefore(string $char, string $next): bool
    {
        return in_array(needle: $char, haystack: ['[', '{', ','], strict: true)
            || (
                in_array(needle: $char, haystack: [':', '-', '?'], strict: true)
                && in_array(needle: $next, haystack: [' ', "\t", '"', "'"], strict: true)
            );
    }
}
