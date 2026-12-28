<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: DecryptionFailedException ─────────────────────────────
// An encrypted value that cannot be decrypted (2841).
// ─────────────────────────────────────────────────────────────────────

/**
 * An encrypted configuration value that AES-256-GCM cannot decrypt.
 *
 * Each named constructor is one reason; none tells a wrong key from
 * tampered data, and the message never repeats the value.
 * Family Configuration; code 2841 (ConfigCode::DecryptionFailed).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `enc:not-base64!` throws notBase64().
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\DecryptionFailedException::notBase64();
 * } catch (\KaririCode\Configurator\Exception\DecryptionFailedException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; NIST SP 800-38D; Specification 4.8.1 §8.4,
 * E-047.
 *
 * @api
 */
final class DecryptionFailedException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::DecryptionFailed, message: $message, previous: $previous);
    }

    public static function notBase64(): self
    {
        return new self('Configuration value decryption failed: invalid base64 encoding.');
    }

    public static function tooShort(): self
    {
        return new self('Configuration value decryption failed: ciphertext too short.');
    }

    public static function rejected(): self
    {
        return new self('Configuration value decryption failed: invalid key, corrupted data, or tampered ciphertext.');
    }
}
