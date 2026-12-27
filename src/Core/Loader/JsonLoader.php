<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Loader;

use KaririCode\Configurator\Exception\ParseErrorException;
use KaririCode\Configurator\Exception\InvalidReturnTypeException;
use KaririCode\Configurator\Exception\FileUnreadableException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Contract\Loader;

/**
 * Loads JSON files (RFC 8259) with `json_decode` in strict mode: objects
 * become associative arrays, and a document whose top level is not an
 * object or an array is rejected.
 *
 * Preconditions: the file is UTF-8 text.
 *
 * Thread-safety: stateless; one instance serves every caller.
 *
 * Side effects: load() reads the file.
 *
 * Example:
 *
 *     $data = new JsonLoader()->load('/app/config/services.json');
 *
 * ```php
 * $file = tempnam(sys_get_temp_dir(), 'kc-config-');
 * assert(is_string($file));
 * try {
 *     file_put_contents($file, '{"port":8080}');
 *     assert((new \KaririCode\Configurator\Core\Loader\JsonLoader())->load($file) === ['port' => 8080]);
 *     assert((new \KaririCode\Configurator\Core\Loader\JsonLoader())->supports('json'));
 * } finally {
 *     unlink($file);
 * }
 * ```
 *
 * References: RFC 8259, ADR-011. ARFA 1.3 P4: one format per loader.
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class JsonLoader implements Loader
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

        try {
            $data = json_decode(json: $content, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw ParseErrorException::jsonUnparseable($path, $exception);
        }

        if (!is_array($data)) {
            throw InvalidReturnTypeException::notAnArray($path, get_debug_type($data));
        }

        return $data;
    }

    #[\Override]
    public function supports(string $extension): bool
    {
        return $extension === 'json';
    }
}
