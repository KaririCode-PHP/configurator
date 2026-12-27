<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ImmutableViolationException ───────────────────────────
// A write to a configuration that loading sealed (2801).
// ─────────────────────────────────────────────────────────────────────

/**
 * A write to a configuration after loading sealed it.
 *
 * Family Configuration; code 2801 (ConfigCode::ImmutableViolation).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `$config->set('app.debug', true)` on a built Configuration throws
 * afterLoading().
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\ImmutableViolationException::afterLoading();
 * } catch (\KaririCode\Configurator\Exception\ImmutableViolationException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class ImmutableViolationException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::ImmutableViolation, message: $message, previous: $previous);
    }

    public static function afterLoading(): self
    {
        return new self('Configuration is immutable after loading completes.');
    }
}
