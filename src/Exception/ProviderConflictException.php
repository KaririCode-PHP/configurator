<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ProviderConflictException ─────────────────────────────
// Two declarations of one configuration path by config providers (2861).
// ─────────────────────────────────────────────────────────────────────

/**
 * Refuses a config provider that would overwrite what another declaration
 * owns: a namespace equal to, inside or around one already registered, or a
 * defaults() key inside another key of the same provider.
 *
 * Without it the last declaration won silently, schema types included.
 * Family Configuration; code 2861 (ConfigCode::ProviderConflict).
 *
 * Preconditions: the namespace and the two paths are typed data:
 * `$namespace`, `$path` and `$other`.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: `throw ProviderConflictException::namespaceTaken('cache.redis',
 * 'cache');`
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\ProviderConflictException::namespaceTaken('cache', 'filesystem');
 * } catch (\KaririCode\Configurator\Exception\ProviderConflictException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; SPEC-CONFIGURATOR §7.
 *
 * @api
 */
final class ProviderConflictException extends ConfigurationBase implements ConfigurationException
{
    /** The namespace of the provider refused. */
    public private(set) string $namespace = '';

    /** The path refused, relative to the configuration root. */
    public private(set) string $path = '';

    /** The path already declared that the refused one overlaps. */
    public private(set) string $other = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: ConfigCode::ProviderConflict, message: $message);
    }

    public static function namespaceTaken(string $namespace, string $takenBy): self
    {
        $conflict = new self(
            'Config provider namespace ' . self::quote($namespace) . ' overlaps ' . self::quote($takenBy) . ', already registered.',
        );
        $conflict->namespace = $namespace;
        $conflict->path = $namespace;
        $conflict->other = $takenBy;

        return $conflict;
    }

    public static function defaultOverlaps(string $namespace, string $path, string $other): self
    {
        $conflict = new self(
            'Config provider ' . self::quote($namespace) . ' declares the default ' . self::quote($path)
            . ' inside or around ' . self::quote($other) . '.',
        );
        $conflict->namespace = $namespace;
        $conflict->path = "{$namespace}.{$path}";
        $conflict->other = "{$namespace}.{$other}";

        return $conflict;
    }
}
