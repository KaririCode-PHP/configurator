<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: UnsupportedTomlFeatureException ───────────────────────
// A TOML feature outside the subset the loader reads (2823).
// ─────────────────────────────────────────────────────────────────────

/**
 * A TOML feature outside the subset the TOML loader reads.
 *
 * Each named constructor is one feature; the message names it, the
 * line, and the PHP format that supports it.
 * Family Configuration; code 2823 (ConfigCode::UnsupportedTomlFeature).
 *
 * Preconditions: the named constructors take the line of the feature,
 * 1-based.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: a TOML file with `[[servers]]` throws arrayOfTables(1).
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\UnsupportedTomlFeatureException::arrayOfTables(3);
 * } catch (\KaririCode\Configurator\Exception\UnsupportedTomlFeatureException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; TOML 1.0.0; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class UnsupportedTomlFeatureException extends ConfigurationBase implements ConfigurationException
{
    private const string TOML_ADVICE = 'Use PHP format for advanced TOML features, or remove the unsupported syntax.';

    /** The line of the file that breaks the rule; 0 when the parser does not know it. */
    public private(set) int $lineNumber = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::UnsupportedTomlFeature, message: $message, previous: $previous);
    }

    public static function arrayOfTables(int $line): self
    {
        $failure = new self(
            message: "Unsupported TOML feature at line {$line}: TOML arrays of tables ([[table]]) are not supported. " . self::TOML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function multiLineString(int $line): self
    {
        $failure = new self(
            message: "Unsupported TOML feature at line {$line}: TOML multi-line strings (\"\"\" or ''') are not supported. " . self::TOML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function dateTime(int $line): self
    {
        $failure = new self(
            message: "Unsupported TOML feature at line {$line}: TOML date/time values are not supported — quote them as strings. " . self::TOML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }
}
