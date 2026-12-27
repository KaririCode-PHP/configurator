<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: FileNotFoundException ─────────────────────────────────
// A configuration file that does not exist (2811).
// ─────────────────────────────────────────────────────────────────────

/**
 * A configuration file that does not exist.
 *
 * Family Configuration; code 2811 (ConfigCode::FileNotFound).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `new PhpLoader()->load('/app/config/missing.php')` throws
 * atPath().
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\FileNotFoundException::atPath('/app/config/app.php');
 * } catch (\KaririCode\Configurator\Exception\FileNotFoundException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class FileNotFoundException extends ConfigurationBase implements ConfigurationException
{
    /** The configuration file; empty when the failure knows none. */
    public private(set) string $path = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::FileNotFound, message: $message, previous: $previous);
    }

    public static function atPath(string $path): self
    {
        $failure = new self(
            message: 'Configuration file not found: ' . self::quote($path) . '.',
        );
        $failure->path = $path;

        return $failure;
    }
}
