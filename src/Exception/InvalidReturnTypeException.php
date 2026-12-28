<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidReturnTypeException ────────────────────────────
// A configuration file that holds no array (2821).
// ─────────────────────────────────────────────────────────────────────

/**
 * A configuration file whose content is not an array.
 *
 * The message names the type found, never the content.
 * Family Configuration; code 2821 (ConfigCode::InvalidReturnType).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: a PHP file that returns `'production'` throws
 * notAnArray('/app/config/app.php', 'string').
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\InvalidReturnTypeException::notAnArray('/app/config/app.php', 'string');
 * } catch (\KaririCode\Configurator\Exception\InvalidReturnTypeException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4, E-047.
 *
 * @api
 */
final class InvalidReturnTypeException extends ConfigurationBase implements ConfigurationException
{
    /** The configuration file; empty when the failure knows none. */
    public private(set) string $path = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::InvalidReturnType, message: $message, previous: $previous);
    }

    public static function notAnArray(string $path, string $actual): self
    {
        $failure = new self(
            message: 'Configuration file ' . self::quote($path) . " must hold an array, got {$actual}.",
        );
        $failure->path = $path;

        return $failure;
    }
}
