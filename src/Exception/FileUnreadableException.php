<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: FileUnreadableException ───────────────────────────────
// A configuration file the process cannot read (2812).
// ─────────────────────────────────────────────────────────────────────

/**
 * A configuration file the process cannot read.
 *
 * Family Configuration; code 2812 (ConfigCode::FileUnreadable).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: a file without read permission for the PHP user throws atPath()
 * when it is loaded.
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\FileUnreadableException::atPath('/app/config/app.php');
 * } catch (\KaririCode\Configurator\Exception\FileUnreadableException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class FileUnreadableException extends ConfigurationBase implements ConfigurationException
{
    /** The configuration file; empty when the failure knows none. */
    public private(set) string $path = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::FileUnreadable, message: $message, previous: $previous);
    }

    public static function atPath(string $path): self
    {
        $failure = new self(
            message: 'Configuration file is not readable: ' . self::quote($path) . '.',
        );
        $failure->path = $path;

        return $failure;
    }
}
