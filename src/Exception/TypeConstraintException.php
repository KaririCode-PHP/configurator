<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: TypeConstraintException ───────────────────────────────
// A type constraint a custom validator found broken (2852).
// ─────────────────────────────────────────────────────────────────────

/**
 * A type constraint that a custom ConfigValidator found broken.
 *
 * The built-in SchemaValidator reports every violation at once through
 * SchemaViolationsException.
 * Family Configuration; code 2852 (ConfigCode::TypeConstraint).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: a custom validator throws atPath('server.port', 'int', 'string').
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\TypeConstraintException::atPath('http.port', 'int', 'string');
 * } catch (\KaririCode\Configurator\Exception\TypeConstraintException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4, E-047.
 *
 * @api
 */
final class TypeConstraintException extends ConfigurationBase implements ConfigurationException
{
    /** @var list<string> One message per violation, in schema order. */
    public readonly array $violations;

    /** @param list<string> $violations */
    private function __construct(string $message, array $violations)
    {
        parent::__construct(ConfigCode::TypeConstraint, $message);
        $this->violations = $violations;
    }

    /**
     * For custom ConfigValidator implementations. The built-in
     * SchemaValidator reports every violation at once through
     * schemaViolations().
     */
    public static function atPath(string $path, string $expected, string $actual): self
    {
        return new self(
            message: 'Type constraint failed at ' . self::quote($path) . ": expected {$expected}, got {$actual}.",
            violations: ["Type constraint: {$path} expected {$expected}, got {$actual}"],
        );
    }
}
