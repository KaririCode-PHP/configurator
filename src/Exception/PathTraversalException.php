<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: PathTraversalException ────────────────────────────────
// A path that leaves the base directory of a loader (2813).
// ─────────────────────────────────────────────────────────────────────

/**
 * A path that leaves the base directory a custom loader confines itself to.
 *
 * None of the built-in loaders confines paths; a custom Loader that
 * does throws outsideBaseDirectory().
 * Family Configuration; code 2813 (ConfigCode::PathTraversal).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: a loader confined to /app/config given '../secrets.php' throws
 * outsideBaseDirectory('../secrets.php').
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\PathTraversalException::outsideBaseDirectory('../settings.php');
 * } catch (\KaririCode\Configurator\Exception\PathTraversalException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class PathTraversalException extends ConfigurationBase implements ConfigurationException
{
    /** The configuration file; empty when the failure knows none. */
    public private(set) string $path = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::PathTraversal, message: $message, previous: $previous);
    }

    /**
     * For custom Loader implementations that confine paths to a base
     * directory. None of the built-in loaders performs that check.
     */
    public static function outsideBaseDirectory(string $path): self
    {
        $failure = new self(
            message: 'Path traversal detected: ' . self::quote($path) . '.',
        );
        $failure->path = $path;

        return $failure;
    }
}
