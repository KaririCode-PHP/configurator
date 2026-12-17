<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: MergeException ────────────────────────────────────────
// Two configuration arrays that cannot be merged (2860–2869).
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets a custom MergeStrategy reject a merge, typically a scalar in the
 * base that meets an array in the source at the same path. The built-in
 * RecursiveMerge and ReplaceMerge never throw it: they resolve every
 * conflict in favour of the source.
 *
 * Preconditions: built only through its named constructor. The path and
 * the two types are typed data: `$path`, `$baseType` and `$sourceType`
 * (Specification 4.8.1 §8.4; ADR-013).
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw MergeException::conflict('database.options', 'string', 'array');
 *
 * References: ADR-001, ADR-011, ADR-013; Spec V4.3.3 §8.4 (Configuration family).
 * ARFA 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class MergeException extends ConfigurationBase implements ConfigurationException
{
    /** The path where the two arrays disagree. */
    public private(set) ?string $path = null;

    /** The type the base holds at the path. */
    public private(set) ?string $baseType = null;

    /** The type the source holds at the path. */
    public private(set) ?string $sourceType = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function conflict(string $path, string $baseType, string $sourceType): self
    {
        $conflict = new self(
            ConfigCode::MergeConflict,
            'Merge conflict at ' . self::quote($path) . ": cannot merge {$baseType} with {$sourceType}.",
        );
        $conflict->path = $path;
        $conflict->baseType = $baseType;
        $conflict->sourceType = $sourceType;

        return $conflict;
    }
}
