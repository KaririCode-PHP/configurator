<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: UndefinedVariableException ────────────────────────────
// An environment variable with neither a value nor a default (2830).
// ─────────────────────────────────────────────────────────────────────

/**
 * An environment variable that a value interpolates, with neither a value nor
 * a default.
 *
 * The message names the variable and shows the `${NAME:default}` form;
 * it never shows a configuration value.
 * Family Configuration; code 2830 (ConfigCode::UndefinedVariable).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `${DB_HOST}` without DB_HOST in the environment throws
 * withoutDefault('DB_HOST').
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\UndefinedVariableException::withoutDefault('PORT');
 * } catch (\KaririCode\Configurator\Exception\UndefinedVariableException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class UndefinedVariableException extends ConfigurationBase implements ConfigurationException
{
    /** The environment variable with no value (2830). */
    public private(set) string $variable = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::UndefinedVariable, message: $message, previous: $previous);
    }

    public static function withoutDefault(string $name): self
    {
        $undefined = new self(
            'Undefined environment variable: ' . self::quote($name) . '. Provide a default value with ${'
            . $name . ':default} or define the variable in your environment.',
        );
        $undefined->variable = $name;

        return $undefined;
    }
}
