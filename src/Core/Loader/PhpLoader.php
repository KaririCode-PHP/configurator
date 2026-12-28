<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Loader;

use KaririCode\Configurator\Exception\InvalidReturnTypeException;
use KaririCode\Configurator\Exception\FileUnreadableException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Contract\Loader;

/**
 * Loads PHP files that return an array, the fastest format once OPcache
 * holds the compiled file, and the only one that may compute values
 * (getenv(), conditionals). The values are plain data: a closure in the
 * array is refused when the configuration is sealed (CFG_2802).
 *
 * The path is resolved to its real path (symlinks and `..` followed) and
 * the file runs in a static closure, so it cannot reach the loader.
 * Which files may load is the caller's decision: the loader confines
 * nothing.
 *
 * Preconditions: the file is trusted code; it returns an array.
 *
 * Thread-safety: stateless; one instance serves every caller.
 *
 * Side effects: load() executes the file, with whatever side effects its
 * code has.
 *
 * Example:
 *
 *     $data = new PhpLoader()->load('/app/config/app.php');
 *
 * ```php
 * $file = tempnam(sys_get_temp_dir(), 'kc-config-');
 * assert(is_string($file));
 * try {
 *     file_put_contents($file, '<?php return ["port" => 8080];');
 *     assert((new \KaririCode\Configurator\Core\Loader\PhpLoader())->load($file) === ['port' => 8080]);
 *     assert((new \KaririCode\Configurator\Core\Loader\PhpLoader())->supports('php'));
 * } finally {
 *     unlink($file);
 * }
 * ```
 *
 * References: ADR-011; OWASP ASVS 5.0 V15 (the configuration is code the
 * deployment trusts). ARFA 1.3 P4: one format per loader.
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class PhpLoader implements Loader
{
    #[\Override]
    public function load(string $path): array
    {
        $realPath = $this->validatePath($path);

        // Isolated scope — prevents the included file from accessing $this
        $result = (static function (string $file): mixed {
            /** @psalm-suppress UnresolvableInclude Psalm cannot resolve an include whose path is a runtime value; including the caller's file is this loader's purpose (E-077). */
            return require $file;
        })($realPath);

        if (!is_array($result)) {
            throw InvalidReturnTypeException::notAnArray($path, get_debug_type($result));
        }

        return $result;
    }

    #[\Override]
    public function supports(string $extension): bool
    {
        return $extension === 'php';
    }

    private function validatePath(string $path): string
    {
        $realPath = realpath($path);

        if ($realPath === false) {
            throw FileNotFoundException::atPath($path);
        }

        if (!is_readable($realPath)) {
            throw FileUnreadableException::atPath($path);
        }

        return $realPath;
    }
}
