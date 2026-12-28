<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

/**
 * The input or processed tree cannot be isolated as a configuration snapshot
 * (CFG_2802). Messages do not include keys, values or reference identifiers.
 *
 * Preconditions: construct through the named factory for the rejected shape.
 * Thread-safety: immutable after construction.
 * Side effects: none.
 * Example: `throw InvalidSnapshotException::circularReference();`
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\InvalidSnapshotException::circularReference();
 * } catch (\KaririCode\Configurator\Exception\InvalidSnapshotException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 * References: SPEC-CONFIGURATOR §5, ADR-014.
 *
 * @api
 */
final class InvalidSnapshotException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: ConfigCode::InvalidSnapshot, message: $message);
    }

    public static function unsupportedValue(): self
    {
        return new self('Configuration snapshot contains an unsupported value.');
    }

    public static function circularReference(): self
    {
        return new self('Configuration snapshot contains a circular reference.');
    }

    public static function depthExceeded(): self
    {
        return new self('Configuration snapshot exceeds its maximum container depth.');
    }
    public static function budgetExceeded(): self
    {
        return new self('Configuration snapshot exceeds its maximum node budget.');
    }
}
