<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: EncryptionFailedException ─────────────────────────────
// A value OpenSSL could not encrypt (2842).
// ─────────────────────────────────────────────────────────────────────

/**
 * A configuration value that OpenSSL could not encrypt.
 *
 * Family Configuration; code 2842 (ConfigCode::EncryptionFailed).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `$processor->encrypt($value)` throws refusedByOpenSsl() when
 * openssl_encrypt() returns false.
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\EncryptionFailedException::refusedByOpenSsl();
 * } catch (\KaririCode\Configurator\Exception\EncryptionFailedException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class EncryptionFailedException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::EncryptionFailed, message: $message, previous: $previous);
    }

    public static function refusedByOpenSsl(): self
    {
        return new self('Configuration value encryption failed: OpenSSL could not encrypt the value.');
    }
}
