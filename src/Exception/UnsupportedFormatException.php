<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: UnsupportedFormatException ────────────────────────────
// A file whose extension no loader reads (2810).
// ─────────────────────────────────────────────────────────────────────

/**
 * A configuration file whose extension no registered loader reads.
 *
 * Family Configuration; code 2810 (ConfigCode::UnsupportedFormat).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `withFile('/app/config/app.xml')` throws noLoaderFor('xml') when
 * the configuration is built.
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\UnsupportedFormatException::noLoaderFor('xml');
 * } catch (\KaririCode\Configurator\Exception\UnsupportedFormatException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class UnsupportedFormatException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::UnsupportedFormat, message: $message, previous: $previous);
    }

    public static function noLoaderFor(string $extension): self
    {
        return new self(message: 'No loader registered for extension: ' . self::quote($extension) . '.');
    }
}
