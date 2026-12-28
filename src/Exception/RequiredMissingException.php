<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: RequiredMissingException ──────────────────────────────
// A required key a custom validator found missing (2851).
// ─────────────────────────────────────────────────────────────────────

/**
 * A required key that a custom ConfigValidator found missing.
 *
 * The built-in SchemaValidator reports every violation at once through
 * SchemaViolationsException.
 * Family Configuration; code 2851 (ConfigCode::RequiredMissing).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: a custom validator throws atPath('database.host').
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\RequiredMissingException::atPath('host');
 * } catch (\KaririCode\Configurator\Exception\RequiredMissingException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class RequiredMissingException extends ConfigurationBase implements ConfigurationException
{
    /** @var list<string> One message per violation, in schema order. */
    public readonly array $violations;

    /** @param list<string> $violations */
    private function __construct(string $message, array $violations)
    {
        parent::__construct(ConfigCode::RequiredMissing, $message);
        $this->violations = $violations;
    }

    /**
     * For custom ConfigValidator implementations. The built-in
     * SchemaValidator reports every violation at once through
     * schemaViolations().
     */
    public static function atPath(string $path): self
    {
        return new self(
            message: 'Required configuration key missing: ' . self::quote($path) . '.',
            violations: ["Missing required key: {$path}"],
        );
    }
}
