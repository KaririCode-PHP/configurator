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

        // Capture the parse warning as the failure's reason instead of
        // suppressing it with the @ operator; PHP reports every syntax
        // error as a warning and returns false.
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        $parsed = parse_ini_string(ini_string: $content, process_sections: true, scanner_mode: INI_SCANNER_TYPED);
        restore_error_handler();

        if ($parsed === false) {
            throw ParseErrorException::iniUnparseable($path, self::lineOf($warning));
        }

        return $this->expandDottedKeys($parsed);
    }

    #[\Override]
    public function supports(string $extension): bool
    {
        return $extension === 'ini';
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * Expands dotted keys into nested arrays, recursing into sections.
     *
     * Each entry becomes a one-path tree; the trees are then replaced
     * recursively in file order, so "a.b" and "a.c" coexist under "a"
     * and a later scalar overwrites an earlier one.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function expandDottedKeys(array $data): array
    {
        $trees = [];

        /** @var mixed $value INI values are untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077). */
        foreach ($data as $key => $value) {
            $path = is_string($key) ? explode('.', $key) : [$key];
            $trees[] = $this->nest($path, is_array($value) ? $this->expandDottedKeys($value) : $value);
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
