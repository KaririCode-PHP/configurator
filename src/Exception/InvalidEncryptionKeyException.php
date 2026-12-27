<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidEncryptionKeyException ─────────────────────────
// An encryption key that is not 256 bits (2840).
// ─────────────────────────────────────────────────────────────────────

/**
 * An encryption key that is not 32 raw bytes or 64 hexadecimal characters.
 *
 * The message never repeats the key.
 * Family Configuration; code 2840 (ConfigCode::InvalidEncryptionKey).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `new EncryptionProcessor('short')` throws wrongLength().
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\InvalidEncryptionKeyException::wrongLength();
 * } catch (\KaririCode\Configurator\Exception\InvalidEncryptionKeyException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4, E-047.
 *
 * @api
 */
final class InvalidEncryptionKeyException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::InvalidEncryptionKey, message: $message, previous: $previous);
    }

    public static function wrongLength(): self
    {
        return new self('Encryption key must be 32 bytes (256 bits). Provide raw 32 bytes or 64 hex characters.');
    }
}
