<?php

declare(strict_types=1);

namespace KaririCode\Configurator;

use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Exception\ParseErrorException;
use KaririCode\Configurator\Exception\FileNotFoundException;
use KaririCode\Configurator\Exception\UnsupportedFormatException;
use KaririCode\Configurator\Exception\TypeMismatchException;
use KaririCode\Configurator\Exception\ImmutableViolationException;
use KaririCode\Configurator\Contract\ConfigValidator;
use KaririCode\Configurator\Contract\Configurator;
use KaririCode\Configurator\Contract\Loader;
use KaririCode\Configurator\Contract\MergeStrategy;
use KaririCode\Configurator\Core\Loader\IniLoader;
use KaririCode\Configurator\Core\Loader\JsonLoader;
use KaririCode\Configurator\Core\Loader\PhpLoader;
use KaririCode\Configurator\Core\Loader\TomlLoader;
use KaririCode\Configurator\Core\Loader\YamlLoader;
use KaririCode\Configurator\Core\MergeStrategy\RecursiveMerge;
use KaririCode\Configurator\Core\Processor\ValueProcessorChain;
use KaririCode\Configurator\Core\SnapshotCopier;
use KaririCode\Configurator\Exception\InvalidSnapshotException;

/**
 * Holds the configuration of an application: it loads PHP, JSON, YAML,
 * INI and TOML files through pluggable loaders, merges them with a
 * strategy, runs the value processors (interpolation, casts, decryption)
 * and the schema check when sealed, and answers typed dot-notation reads
 * from then on.
 *
 * Two phases: while loading, load(), merge() and registerLoader() build
 * the tree; seal() runs the processors and the validator and freezes it,
 * after which any change raises ImmutableViolationException (CFG_2801). The computed
 * properties `$count`, `$isEmpty` and `$keys` are PHP 8.4 get hooks over
 * the top level.
 *
 * Preconditions: load() and merge() run before seal(); a typed read of a
 * path that holds another type raises TypeMismatchException (CFG_2800), while
 * get() never throws and returns the default for a missing path or a
 * stored null.
 *
 * Thread-safety: mutable while loading; once sealed, safe to share
 * between fibers and requests.
 *
 * Side effects: load() reads the file it is given (PhpLoader includes
 * it); seal() runs the processors, which may read the environment or
 * files (TypeCastProcessor `file:`).
 *
 * Example:
 *
 *     $config = new Configuration();
 *     $config->load('/app/config/app.yaml')->merge(['app' => ['debug' => false]])->seal();
 *     $port = $config->getInt('server.port', 8080);
 *
 * ```php
 * $config = (new \KaririCode\Configurator\Configuration())->merge(['http' => ['port' => 8080]])->seal();
 * assert($config->getInt('http.port') === 8080);
 * ```
 *
 * References: ADR-001, ADR-003, ADR-005; SPEC-CONFIGURATOR §5, §8. ARFA
 * 1.3 P1: an immutable value once sealed.
 *
 * @see ConfigurationBuilder For fluent construction
 * @since 4.2.0
 *
 * @api
 */
final class Configuration implements Configurator
{
    // ── State ────────────────────────────────────────────────────────────

    /** @var array<array-key, mixed> */
    private array $data = [];

    /** @var array<string, Loader> Extension → loader given to registerLoader() */
    private array $loaders = [];

    private const int MUTABLE = 0;
    private const int BUSY = 1;
    private const int SEALED = 2;

    private int $state = self::MUTABLE;

    private bool $copyHandlesOnRead = false;

    // ── Computed Properties (PHP 8.4 Property Hooks) ─────────────────────

    public int $count {
        get => count($this->data);
    }

    public bool $isEmpty {
        get => $this->data === [];
    }

    /** @var list<array-key> Top-level keys; numeric keys are int in PHP arrays */
    public array $keys {
        get => array_keys($this->data);
    }

    // ── Constructor ──────────────────────────────────────────────────────

    public function __construct(
        private readonly MergeStrategy $mergeStrategy = new RecursiveMerge(),
        private readonly ?ConfigValidator $validator = null,
        private readonly ?ValueProcessorChain $processorChain = null,
    ) {}

    // ── Loading ──────────────────────────────────────────────────────────

    /**
     * Loads a configuration file, merging its contents into the
     * accumulated state. Must be called before seal().
     *
     * @throws ImmutableViolationException When configuration is already sealed
     * @throws UnsupportedFormatException When no loader supports the file extension
     * @throws ConfigurationException When the loader cannot load the file (FileNotFoundException, ParseErrorException…)
     */
    public function load(string $path): self
    {
        $this->guardMutable();

        $this->state = self::BUSY;
        try {
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $loader = $this->resolveLoader($extension);

            $loaded = $loader->load($path);
            $this->data = $this->mergeCandidate($loaded);
        } finally {
            $this->state = self::MUTABLE;
        }

        return $this;
    }

    /**
     * Merges an associative array directly into the configuration.
     *
     * Useful for programmatic overrides (e.g. environment variables,
     * CLI arguments) applied after file loading.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws ImmutableViolationException When the configuration is sealed (CFG_2801)
     */
    public function merge(#[\SensitiveParameter] array $data): self
    {
        $this->guardMutable();

        $this->state = self::BUSY;
        try {
            $this->data = $this->mergeCandidate($data);
        } finally {
            $this->state = self::MUTABLE;
        }

        return $this;
    }

    /**
     * Seals the configuration, making it immutable.
     *
     * Processing order: value processors → validation → seal.
     * Value processors run before validation so that interpolated
     * and type-cast values are validated against the schema.
     * A failed snapshot or validation leaves the raw configuration unpublished.
     *
     * @throws InvalidSnapshotException When the tree contains unsupported values, cycles or excessive nesting
     * @throws ConfigurationException When a value processor cannot convert a value (UndefinedVariableException, TypeCastFailedException…) or the validator refuses the result (SchemaViolationsException)
     */
    public function seal(): self
    {
        if ($this->state === self::SEALED) {
            return $this;
        }
        $this->guardMutable();
        $this->state = self::BUSY;

        try {
            $copier = new SnapshotCopier();
            $candidate = $copier->copy($this->data);
            if ($this->processorChain !== null && !$this->processorChain->isEmpty()) {
                $copier = new SnapshotCopier();
                $candidate = $copier->copy($this->processorChain->processArray($candidate));
            }

            if ($this->validator !== null) {
                $this->validator->validate($copier->hasMutableHandles ? new SnapshotCopier()->copy($candidate) : $candidate);
            }

            $this->data = $candidate;
            $this->copyHandlesOnRead = $copier->hasMutableHandles;
            $this->state = self::SEALED;
        } finally {
            if ($this->state === self::BUSY) {
                $this->state = self::MUTABLE;
            }
        }

        return $this;
    }

    // ── Typed Accessors (Configurator contract) ──────────────────────────

    #[\Override]
    public function get(string $path, mixed $default = null): mixed
    {
        /** @var mixed $value Configuration leaves are untyped. */
        $value = $this->resolve($path);

        if ($this->copyHandlesOnRead) {
            return match (true) {
                is_object($value) => new SnapshotCopier()->copy([$value])[0],
                is_array($value) => new SnapshotCopier()->copy($value),
                default => $value ?? $default,
            };
        }

        return $value ?? $default;
    }

    #[\Override]
    public function getString(string $path, string $default = ''): string
    {
        /** @var mixed $value configuration leaves are untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077). */
        $value = $this->resolve($path);

        if ($value === null) {
            return $default;
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        throw TypeMismatchException::atPath(path: $path, expected: 'string', actual: get_debug_type($value));
    }

    #[\Override]
    public function getInt(string $path, int $default = 0): int
    {
        /** @var mixed $value configuration leaves are untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077). */
        $value = $this->resolve($path);

        return match (true) {
            $value === null => $default,
            is_int($value) => $value,
            is_float($value) => self::wholeNumber($value),
            is_string($value) && is_numeric($value) => filter_var(value: $value, filter: FILTER_VALIDATE_INT, options: FILTER_NULL_ON_FAILURE)
                ?? self::wholeNumber((float) $value),
            default => null,
        } ?? throw TypeMismatchException::atPath(path: $path, expected: 'int', actual: get_debug_type($value));
    }

    #[\Override]
    public function getFloat(string $path, float $default = 0.0): float
    {
        /** @var mixed $value configuration leaves are untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077). */
        $value = $this->resolve($path);

        return match (true) {
            $value === null => $default,
            is_numeric($value) => (float) $value,
            default => throw TypeMismatchException::atPath(path: $path, expected: 'float', actual: get_debug_type($value)),
        };
    }

    #[\Override]
    public function getBool(string $path, bool $default = false): bool
    {
        /** @var mixed $value configuration leaves are untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077). */
        $value = $this->resolve($path);

        if ($value === null) {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return match (strtolower($value)) {
                'true', '1', 'yes', 'on' => true,
                'false', '0', 'no', 'off', '' => false,
                default => throw TypeMismatchException::atPath(path: $path, expected: 'bool', actual: 'a string outside true, false, 1, 0, yes, no, on, off'),
            };
        }

        if (is_int($value)) {
            return $value !== 0;
        }

        throw TypeMismatchException::atPath(path: $path, expected: 'bool', actual: get_debug_type($value));
    }

    /**
     * @param array<array-key, mixed> $default
     *
     * @return array<array-key, mixed>
     */
    #[\Override]
    public function getArray(string $path, array $default = []): array
    {
        /** @var mixed $value configuration leaves are untyped; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077). */
        $value = $this->resolve($path);

        if ($value === null) {
            return $default;
        }

        if (is_array($value)) {
            return $this->copyHandlesOnRead ? new SnapshotCopier()->copy($value) : $value;
        }

        throw TypeMismatchException::atPath(path: $path, expected: 'array', actual: get_debug_type($value));
    }

    #[\Override]
    public function has(string $path): bool
    {
        return $this->resolve($path) !== null;
    }

    #[\Override]
    public function all(): array
    {
        return $this->copyHandlesOnRead ? new SnapshotCopier()->copy($this->data) : $this->data;
    }

    // ── Loader Registration ──────────────────────────────────────────────

    /**
     * Registers a custom loader for a specific file extension.
     *
     * A sealed configuration takes the loader but never uses it: it loads
     * no more files, and neither does a clone, which stays sealed.
     */
    public function registerLoader(Loader $loader, string ...$extensions): self
    {
        if ($this->state === self::BUSY) {
            throw ImmutableViolationException::afterLoading();
        }

        foreach ($extensions as $ext) {
            $this->loaders[strtolower($ext)] = $loader;
        }

        return $this;
    }

    /**
     * What var_dump() and print_r() show: which sections exist, never their
     * values. Configuration holds credentials, and a dump cannot tell them
     * from the rest.
     *
     * @return array{sealed: bool, keys: list<array-key>}
     */
    public function __debugInfo(): array
    {
        return ['sealed' => $this->state === self::SEALED, 'keys' => $this->keys];
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * Resolves a dot-notation path to a value within the data tree.
     *
     * Algorithm: iteratively descends the nested array using each
     * segment as a key. Returns null when any segment is missing.
     *
     * Complexity: O(d) where d = dot-depth of the path.
     */
    private function resolve(string $path): mixed
    {
        $segments = explode('.', $path);
        $current = $this->data;

        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }

            /** @var mixed $current the tree is untyped below its root; Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077). */
            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * Isolates custom strategy execution from the previously published tree.
     *
     * @param array<array-key, mixed> $incoming
     * @return array<array-key, mixed>
     */
    private function mergeCandidate(#[\SensitiveParameter] array $incoming): array
    {
        // RecursiveMerge is final and never writes to its arguments, so the default path needs no snapshot.
        if ($this->mergeStrategy instanceof RecursiveMerge) {
            return $this->mergeStrategy->merge($this->data, $incoming);
        }

        $base = new SnapshotCopier()->copy($this->data);
        $candidate = $this->mergeStrategy->merge($base, new SnapshotCopier()->copy($incoming));

        return new SnapshotCopier()->copy($candidate);
    }

    /**
     * The registered loader of an extension, or else that of this package. A
     * format has its loader only when a file of it is read: an application
     * with PHP files does not load the parsers of YAML and TOML (ADR-013).
     */
    private function resolveLoader(string $extension): Loader
    {
        return $this->loaders[$extension] ?? match ($extension) {
            'php' => new PhpLoader(),
            'json' => new JsonLoader(),
            'yaml', 'yml' => new YamlLoader(),
            'ini' => new IniLoader(),
            'toml' => new TomlLoader(),
            default => throw UnsupportedFormatException::noLoaderFor($extension),
        };
    }

    private function guardMutable(): void
    {
        if ($this->state !== self::MUTABLE) {
            throw ImmutableViolationException::afterLoading();
        }
    }

    /** The integer a number holds, or null when it has a fraction or is out of range. */
    private static function wholeNumber(float $number): ?int
    {
        return floor($number) === $number && $number >= -(2 ** 63) && $number < 2 ** 63 ? (int) $number : null;
    }
}
