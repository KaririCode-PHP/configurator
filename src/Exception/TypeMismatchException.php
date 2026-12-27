<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: TypeMismatchException ─────────────────────────────────
// A typed read that found a value of another type (2800).
// ─────────────────────────────────────────────────────────────────────

/**
 * A typed accessor found a value it cannot return as the type asked for.
 *
 * The message and `$actual` name the type of the value, never the value.
 * Family Configuration; code 2800 (ConfigCode::TypeMismatch).
 *
 * Preconditions: atPath() takes the dotted path, the type asked for and the
 * type found.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `$config->getInt('server.port')` on a string throws
 * atPath('server.port', 'int', 'string').
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\TypeMismatchException::atPath('http.port', 'int', 'string');
 * } catch (\KaririCode\Configurator\Exception\TypeMismatchException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4, E-047.
 *
 * @api
 */
final class TypeMismatchException extends ConfigurationBase implements ConfigurationException
{
    /** The configuration path a typed read asked for (2800). */
    public private(set) string $path = '';

    /** The type the read expected (2800). */
    public private(set) string $expected = '';

    /** The type the value has, never the value (2800). */
    public private(set) string $actual = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::TypeMismatch, message: $message, previous: $previous);
    }

    /**
     * A typed accessor found a value it cannot return as $expected;
     * $actual describes the value's type, not the value.
     */
    public static function atPath(string $path, string $expected, string $actual): self
    {
        $mismatch = new self('Type mismatch at ' . self::quote($path) . ": expected {$expected}, got {$actual}.");
        $mismatch->path = $path;
        $mismatch->expected = $expected;
        $mismatch->actual = $actual;

        return $mismatch;
    }
}
