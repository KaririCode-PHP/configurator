<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Loader;

use KaririCode\Configurator\Exception\ParseErrorException;
use KaririCode\Configurator\Exception\FileUnreadableException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Contract\Loader;

/**
 * Loads INI files with PHP's own parser (`parse_ini_string`,
 * INI_SCANNER_TYPED): booleans, numbers and null come typed, sections
 * become nested arrays, and dotted keys expand into the same nesting, so
 * `[database] host = x` and `database.host = x` both give `['database'
 * => ['host' => 'x']]`.
 *
 * A `${NAME}` in a value is kept as it is written, whatever its quotes,
 * for the interpolation to read: PHP's parser would replace it itself,
 * with an empty string when the variable is undefined. PHP still replaces
 * one in a section name, in the brackets of a key or in an expression
 * (`${A} | 4`), and the unquoted name of a constant.
 *
 * Native parsing executes nothing and needs no grammar of its own. INI
 * has no array syntax beyond repeated keys; nested lists need PHP, JSON,
 * YAML or TOML.
 *
 * Preconditions: the file is UTF-8 text; any parser warning fails the
 * load.
 *
 * Thread-safety: stateless; one instance serves every caller.
 *
 * Side effects: load() reads the file and installs an error handler for
 * the duration of the parse.
 *
 * Example:
 *
 *     $data = new IniLoader()->load('/app/config/app.ini');
 *
 * ```php
 * $file = tempnam(sys_get_temp_dir(), 'kc-config-');
 * assert(is_string($file));
 * try {
 *     file_put_contents($file, 'port = 8080');
 *     assert((new \KaririCode\Configurator\Core\Loader\IniLoader())->load($file) === ['port' => 8080]);
 *     assert((new \KaririCode\Configurator\Core\Loader\IniLoader())->supports('ini'));
 * } finally {
 *     unlink($file);
 * }
 * ```
 *
 * References: ADR-008, ADR-011. ARFA 1.3 P4: one format per loader.
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class IniLoader implements Loader
{
    /** Bytes that never occur in UTF-8 and have no meaning in INI. */
    private const string MARK_OPEN = "\xFF";
    private const string MARK_CLOSE = "\xFE";

    /** A closed `${...}`, defaults nested, on one line and without a double quote. */
    private const string REFERENCE = '(\$\{(?:[^}$"\r\n]|\$(?!\{)|(?-1))*+\})';

    /** A quoted span of a value; in double quotes a backslash takes the next character with it, and the end of the file closes the span. */
    private const string QUOTED = '"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"?+|\'[^\']*+\'';

    /** Outside double quotes a "$" that opens no reference takes the next character with it. */
    private const string DOLLAR = '\$(?:\\\\.|[^{\\\\])';

    /** The value of an entry, after its "="; a section header is not an entry. */
    private const string VALUE = '/(*ANYCRLF)^[ \t]*+(?!\[)[^\r\n=;"]*+=\K(?:' . self::REFERENCE . '|' . self::QUOTED . '|' . self::DOLLAR . '|[^"\';\r\n])*+/ms';

    /** The spans of a value that are not plain text. */
    private const string SPAN = '/' . self::REFERENCE . '|' . self::QUOTED . '|' . self::DOLLAR . '/s';

    /** A reference between double quotes; an escaped "\${" is text. */
    private const string QUOTED_REFERENCE = '/\\\\.(*SKIP)(*F)|' . self::REFERENCE . '/s';

    #[\Override]
    public function load(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw FileNotFoundException::atPath($path);
        }

        $content = file_get_contents($path);

        if ($content === false) {
            throw FileUnreadableException::atPath($path);
        }

        $shielded = str_contains($content, '${')
            ? self::replace(pattern: self::VALUE, callback: static fn(array $match): string => self::shieldValue($match[0], $path), subject: $content, path: $path)
            : $content;

        // Capture the parse warning as the failure's reason instead of
        // suppressing it with the @ operator; PHP reports every syntax
        // error as a warning and returns false.
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        $parsed = parse_ini_string(ini_string: $shielded, process_sections: true, scanner_mode: INI_SCANNER_TYPED);
        restore_error_handler();

        if ($parsed === false) {
            throw ParseErrorException::iniUnparseable($path, self::lineOf($warning));
        }

        return $this->expandDottedKeys($parsed, $path);
    }

    #[\Override]
    public function supports(string $extension): bool
    {
        return $extension === 'ini';
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * Encodes the references of a value, so PHP's scanner neither replaces
     * them nor gives a meaning to what they hold; decodeReferences() writes
     * them back after the parse. Single quotes are text to PHP already, and an
     * expression keeps its references, because PHP computes it from their
     * values.
     *
     * @throws ParseErrorException When PCRE gives up on the value
     */
    private static function shieldValue(string $value, string $path): string
    {
        $plain = self::replace(pattern: self::SPAN, callback: static fn(): string => '', subject: $value, path: $path);

        if (strpbrk($plain, '|&^~!()') !== false) {
            return $value;
        }

        return self::replace(
            pattern: self::SPAN,
            callback: static fn(array $match): string => match (true) {
                str_starts_with($match[0], '${') => self::encodeReference($match[0]),
                str_starts_with($match[0], '"') => self::replace(
                    pattern: self::QUOTED_REFERENCE,
                    callback: static fn(array $reference): string => self::encodeReference($reference[0]),
                    subject: $match[0],
                    path: $path,
                ),
                default => $match[0],
            },
            subject: $value,
            path: $path,
        );
    }

    private static function encodeReference(string $reference): string
    {
        return self::MARK_OPEN . bin2hex($reference) . self::MARK_CLOSE;
    }

    private static function decodeReferences(string $value, string $path): string
    {
        return str_contains($value, self::MARK_OPEN)
            ? self::replace(
                pattern: '/' . self::MARK_OPEN . '((?:[0-9a-f]{2})++)' . self::MARK_CLOSE . '/',
                callback: static fn(array $match): string => (string) hex2bin($match[1]),
                subject: $value,
                path: $path,
            )
            : $value;
    }

    /**
     * @param non-empty-string                          $pattern
     * @param \Closure(array<array-key, string>): string $callback
     *
     * @throws ParseErrorException When PCRE gives up on the text
     */
    private static function replace(string $pattern, \Closure $callback, string $subject, string $path): string
    {
        return preg_replace_callback(pattern: $pattern, callback: $callback, subject: $subject) ?? throw ParseErrorException::iniUnparseable($path, 0);
    }

    /**
     * Expands dotted keys into nested arrays, recursing into sections, and
     * writes the references of the values back.
     *
     * Each entry becomes a one-path tree; the trees are then replaced
     * recursively in file order, so "a.b" and "a.c" coexist under "a"
     * and a later scalar overwrites an earlier one.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function expandDottedKeys(array $data, string $path): array
    {
        $trees = [];

        /** @var mixed $value INI values are untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077). */
        foreach ($data as $key => $value) {
            $segments = is_string($key) ? explode('.', self::decodeReferences($key, $path)) : [$key];
            $trees[] = $this->nest($segments, match (true) {
                is_array($value) => $this->expandDottedKeys($value, $path),
                is_string($value) => self::decodeReferences($value, $path),
                default => $value,
            });
        }

        return array_replace_recursive([], ...$trees);
    }

    /**
     * Wraps a value in one nested array per path segment.
     *
     * @param non-empty-list<array-key> $path
     *
     * @return array<array-key, mixed>
     */
    private function nest(array $path, mixed $value): array
    {
        $tree = [array_pop($path) => $value];

        foreach (array_reverse($path) as $segment) {
            $tree = [$segment => $tree];
        }

        return $tree;
    }

    /**
     * The line PHP's INI scanner names in its warning ("… on line 3"), or 0;
     * the rest of the warning stays out of the exception, since it can quote
     * the file (E-047).
     */
    private static function lineOf(?string $warning): int
    {
        return $warning !== null && preg_match(pattern: '/\bon line (\d+)/', subject: $warning, matches: $match) === 1 ? (int) $match[1] : 0;
    }
}
