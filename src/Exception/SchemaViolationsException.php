<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: SchemaViolationsException ─────────────────────────────
// A configuration that breaks its schema (2850).
// ─────────────────────────────────────────────────────────────────────

/**
 * A configuration that breaks its schema, with every violation the validator
 * found.
 *
 * `$violations` lists them all; the message shows the first five. They
 * name keys and types, never values.
 * Family Configuration; code 2850 (ConfigCode::SchemaViolations).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `withSchema(['app.port' => 'int'])` over a string port throws
 * collected([...]) when the configuration is built.
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\SchemaViolationsException::collected(['http.port must be int']);
 * } catch (\KaririCode\Configurator\Exception\SchemaViolationsException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4, E-047.
 *
 * @api
 */
final class SchemaViolationsException extends ConfigurationBase implements ConfigurationException
{
    /** @var list<string> One message per violation, in schema order. */
    public readonly array $violations;

    /** @param list<string> $violations */
    private function __construct(string $message, array $violations)
    {
        parent::__construct(ConfigCode::SchemaViolations, $message);
        $this->violations = $violations;
    }

    /** @param list<string> $violations */
    public static function collected(array $violations): self
    {
        $summary = implode('; ', array_slice(array: $violations, offset: 0, length: 5));
        $count = count($violations);

        return new self(
            message: "Configuration validation failed ({$count} violation(s)): {$summary}.",
            violations: $violations,
        );
    }
}
