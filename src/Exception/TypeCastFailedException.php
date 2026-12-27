<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: TypeCastFailedException ───────────────────────────────
// A value that a cast prefix cannot convert (2831).
// ─────────────────────────────────────────────────────────────────────

/**
 * A configuration value that its cast prefix cannot convert.
 *
 * Each named constructor is one cast; the message names the target
 * type, never the value.
 * Family Configuration; code 2831 (ConfigCode::TypeCastFailed).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `int:eight` throws notAnInteger().
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\TypeCastFailedException::notAnInteger();
 * } catch (\KaririCode\Configurator\Exception\TypeCastFailedException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; Specification 4.8.1 §8.4, E-047.
 *
 * @api
 */
final class TypeCastFailedException extends ConfigurationBase implements ConfigurationException
{
    /** The cast prefix whose payload does not convert (2831). */
    public private(set) string $type = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::TypeCastFailed, message: $message, previous: $previous);
    }

    public static function notAnInteger(): self
    {
        $failed = new self("Type cast to 'int' failed: not a decimal integer within the 64-bit range.");
        $failed->type = 'int';

        return $failed;
    }

    public static function notAFloat(): self
    {
        $failed = new self("Type cast to 'float' failed: not a decimal number.");
        $failed->type = 'float';

        return $failed;
    }

    public static function notABoolean(): self
    {
        $failed = new self("Type cast to 'bool' failed: not one of true, false, 1, 0, yes, no, on, off.");
        $failed->type = 'bool';

        return $failed;
    }

    public static function notJson(\JsonException $previous): self
    {
        $failed = new self(message: "Type cast to 'json' failed: not valid JSON.", previous: $previous);
        $failed->type = 'json';

        return $failed;
    }

    public static function notBase64(): self
    {
        $failed = new self("Type cast to 'base64' failed: invalid encoding.");
        $failed->type = 'base64';

        return $failed;
    }

    /** The file the payload names is not readable; the path is the payload, so the message never names it (E-047). */
    public static function fileUnreadable(): self
    {
        $failed = new self("Type cast to 'file' failed: the file is not readable.");
        $failed->type = 'file';

        return $failed;
    }
}
