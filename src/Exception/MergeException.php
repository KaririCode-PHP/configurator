<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: MergeException ────────────────────────────────────────
// Two configuration arrays that cannot be merged (2860).
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets a custom MergeStrategy reject a merge, typically a scalar in the base
 * that meets an array in the source at the same path.
 *
 * The built-in RecursiveMerge and ReplaceMerge never throw it: they
 * resolve every conflict in favour of the source.
 * Family Configuration; code 2860 (ConfigCode::MergeConflict).
 *
 * Preconditions: the path and the two types are typed data: `$path`,
 * `$baseType` and `$sourceType`.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `throw MergeException::conflict('database.options', 'string',
 * 'array');`
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\MergeException::conflict('database.options', 'string', 'array');
 * } catch (\KaririCode\Configurator\Exception\MergeException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class MergeException extends ConfigurationBase implements ConfigurationException
{
    /** The path where the two arrays disagree. */
    public private(set) string $path = '';

    /** The type the base holds at the path. */
    public private(set) string $baseType = '';

    /** The type the source holds at the path. */
    public private(set) string $sourceType = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::MergeConflict, message: $message, previous: $previous);
    }

    public static function conflict(string $path, string $baseType, string $sourceType): self
    {
        $conflict = new self(
            'Merge conflict at ' . self::quote($path) . ": cannot merge {$baseType} with {$sourceType}.",
        );
        $conflict->path = $path;
        $conflict->baseType = $baseType;
        $conflict->sourceType = $sourceType;

        return $conflict;
    }
}
