<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: ProcessorException ────────────────────────────────────
// A value processor that cannot produce its value (2830–2849).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a value the processor chain cannot resolve when the
 * configuration is sealed: `${VAR}` without a value or a default in
 * strict mode, a cast prefix whose payload does not convert, or an
 * `ENC(...)` value that does not decrypt with the configured key, and an
 * encryption key of the wrong size. Messages name variables, cast types
 * and causes; never a value, a payload or a key.
 *
 * Preconditions: built only through its named constructors, one per rule;
 * none takes a text (Specification 4.8.1 §8.4; ADR-013). What a handler
 * reads is typed data: `$variable` and `$type`. typeCastFailed(),
 * decryptionFailed() and encryptionFailed(), which take a text, are
 * deprecated until 6.0.0.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $config = ConfigurationBuilder::create()->withEnvInterpolation()->withFile($path)->build();
 *     } catch (ProcessorException $e) {
 *         $undefined = $e->errorCode === ConfigCode::UndefinedVariable;
 *     }
 *
 * References: ADR-004, ADR-005, ADR-011, ADR-013; Spec V4.3.3 §8.4 (Configuration
 * family), §8.3 (fail closed). ARFA 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class ProcessorException extends ConfigurationBase implements ConfigurationException
{
    /** The environment variable with no value (2830). */
    public private(set) ?string $variable = null;

    /** The cast prefix whose payload does not convert (2831). */
    public private(set) ?string $type = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function undefinedVariable(string $name): self
    {
        $undefined = new self(
            ConfigCode::UndefinedVariable,
            'Undefined environment variable: ' . self::quote($name) . '. Provide a default value with ${'
            . $name . ':default} or define the variable in your environment.',
        );
        $undefined->variable = $name;

        return $undefined;
    }

    public static function castNotAnInteger(): self
    {
        $failed = new self(ConfigCode::TypeCastFailed, "Type cast to 'int' failed: not a decimal integer within the 64-bit range.");
        $failed->type = 'int';

        return $failed;
    }

    public static function castNotAFloat(): self
    {
        $failed = new self(ConfigCode::TypeCastFailed, "Type cast to 'float' failed: not a decimal number.");
        $failed->type = 'float';

        return $failed;
    }

    public static function castNotABoolean(): self
    {
        $failed = new self(ConfigCode::TypeCastFailed, "Type cast to 'bool' failed: not one of true, false, 1, 0, yes, no, on, off.");
        $failed->type = 'bool';

        return $failed;
    }

    public static function castNotJson(\JsonException $previous): self
    {
        $failed = new self(errorCode: ConfigCode::TypeCastFailed, message: "Type cast to 'json' failed: not valid JSON.", previous: $previous);
        $failed->type = 'json';

        return $failed;
    }

    public static function castNotBase64(): self
    {
        $failed = new self(ConfigCode::TypeCastFailed, "Type cast to 'base64' failed: invalid encoding.");
        $failed->type = 'base64';

        return $failed;
    }

    /** The file the payload names is not readable; the path is the payload, so the message never names it (E-047). */
    public static function castFileUnreadable(): self
    {
        $failed = new self(ConfigCode::TypeCastFailed, "Type cast to 'file' failed: the file is not readable.");
        $failed->type = 'file';

        return $failed;
    }

    public static function invalidEncryptionKey(): self
    {
        return new self(ConfigCode::InvalidEncryptionKey, 'Encryption key must be 32 bytes (256 bits). Provide raw 32 bytes or 64 hex characters.');
    }

    public static function ciphertextNotBase64(): self
    {
        return new self(ConfigCode::DecryptionFailed, 'Configuration value decryption failed: invalid base64 encoding.');
    }

    public static function ciphertextTooShort(): self
    {
        return new self(ConfigCode::DecryptionFailed, 'Configuration value decryption failed: ciphertext too short.');
    }

    public static function ciphertextRejected(): self
    {
        return new self(ConfigCode::DecryptionFailed, 'Configuration value decryption failed: invalid key, corrupted data, or tampered ciphertext.');
    }

    public static function encryptionRefused(): self
    {
        return new self(ConfigCode::EncryptionFailed, 'Configuration value encryption failed: OpenSSL could not encrypt the value.');
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the cast… named constructor of the rule, which states it (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function typeCastFailed(string $type, string $reason): self
    {
        $failed = new self(ConfigCode::TypeCastFailed, "Type cast to '{$type}' failed: {$reason}.");
        $failed->type = $type;

        return $failed;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use ciphertextNotBase64(), ciphertextTooShort() or ciphertextRejected() (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function decryptionFailed(string $reason): self
    {
        return new self(ConfigCode::DecryptionFailed, "Configuration value decryption failed: {$reason}.");
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use encryptionRefused() (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function encryptionFailed(string $reason): self
    {
        return new self(ConfigCode::EncryptionFailed, "Configuration value encryption failed: {$reason}.");
    }
}
