<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Processor;

use KaririCode\Configurator\Exception\UndefinedVariableException;
use KaririCode\Configurator\Core\Environment\SystemEnvironmentResolver;
use KaririCode\Contract\Configuration\ValueProcessor;
use KaririCode\Contract\Environment\EnvironmentResolver;

/**
 * Interpolates environment references in configuration strings:
 * `${VAR}`, `${VAR:default}` and the shell form `${VAR:-default}`,
 * defaults nested (`${DB_HOST:${FALLBACK_HOST:localhost}}`), compatible
 * with Docker Compose and phpdotenv.
 *
 * In strict mode (the default) a reference without a value or a default
 * raises UndefinedVariableException (CFG_2830), so a missing variable stops the
 * boot instead of becoming an empty string. The resolver is any
 * EnvironmentResolver: the process (the default), a .env store, a map
 * for tests, a vault.
 *
 * Preconditions: values are strings; references nest without a depth
 * limit other than the string itself.
 *
 * Thread-safety: immutable; as safe as its resolver.
 *
 * Side effects: each reference asks the resolver.
 *
 * Example:
 *
 *     $processor = new EnvironmentProcessor(new InMemoryEnvironmentResolver(['HOST' => 'db']));
 *     $dsn = $processor->process('pgsql:host=${HOST};port=${PORT:5432}'); // pgsql:host=db;port=5432
 *
 * ```php
 * $processor = new \KaririCode\Configurator\Core\Processor\EnvironmentProcessor(new \KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver(['HOST' => 'db']));
 * assert($processor->process('pgsql:host=${HOST};port=${PORT:5432}') === 'pgsql:host=db;port=5432');
 * ```
 *
 * References: POSIX.1-2017 §2.6.2 (parameter expansion), ADR-004; Spec
 * V4.3.3 §8.3 (fail closed).
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class EnvironmentProcessor implements ValueProcessor
{
    private EnvironmentResolver $resolver;

    public function __construct(
        ?EnvironmentResolver $resolver = null,
        private bool $strict = true,
    ) {
        $this->resolver = $resolver ?? new SystemEnvironmentResolver();
    }

    #[\Override]
    public function supports(mixed $value): bool
    {
        return is_string($value) && str_contains($value, '${');
    }

    #[\Override]
    public function process(#[\SensitiveParameter] mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        return $this->interpolate($value);
    }

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * Replaces each balanced ${...} with its value and leaves the rest as it is.
     *
     * It goes from marker to marker instead of reading every character: where
     * each request boots the application, each request pays for this (ADR-013).
     */
    private function interpolate(#[\SensitiveParameter] string $input): string
    {
        $result = '';
        $copied = 0;
        $open = strpos($input, '${');

        while ($open !== false) {
            $close = $this->closingBrace($input, $open + 2);

            if ($close === null) {
                // Nothing closes it, so it is text; another may open after it.
                $open = strpos(haystack: $input, needle: '${', offset: $open + 2);

                continue;
            }

            $result .= substr(string: $input, offset: $copied, length: $open - $copied);
            $result .= $this->resolveReference(substr(string: $input, offset: $open + 2, length: $close - $open - 2));
            $copied = $close + 1;
            $open = strpos(haystack: $input, needle: '${', offset: $copied);
        }

        return $result . substr($input, $copied);
    }

    /**
     * The position of the '}' that closes the reference whose expression starts
     * at $start, or null when none does. Every '${' on the way opens one more,
     * so a default may hold references: ${A:${B:default}}.
     */
    private function closingBrace(#[\SensitiveParameter] string $input, int $start): ?int
    {
        $depth = 1;
        $from = $start;

        while (($brace = strpos(haystack: $input, needle: '}', offset: $from)) !== false) {
            $depth += substr_count(haystack: $input, needle: '${', offset: $from, length: $brace - $from) - 1;

            if ($depth === 0) {
                return $brace;
            }

            $from = $brace + 1;
        }

        return null;
    }

    private function resolveReference(#[\SensitiveParameter] string $expression): string
    {
        $parsed = $this->parseExpression($expression);
        $name = $parsed['name'];
        $default = $parsed['default'];

        $resolved = $this->resolver->get($name);

        if ($resolved !== null) {
            return $resolved;
        }

        if ($default !== null) {
            // Recursively resolve defaults that contain ${...}
            if (str_contains($default, '${')) {
                return $this->interpolate($default);
            }

            return $default;
        }

        if ($this->strict) {
            throw UndefinedVariableException::withoutDefault($name);
        }

        return '';
    }

    /**
     * Splits a reference at its first colon: the name before it, and the
     * default after it, without the '-' of the shell form. A name holds no
     * colon and no reference; a default may nest references, which
     * resolveReference() interpolates.
     *
     * @return array{name: string, default: string|null}
     */
    private function parseExpression(#[\SensitiveParameter] string $expression): array
    {
        $colon = strpos($expression, ':');

        if ($colon === false) {
            return ['name' => $expression, 'default' => null];
        }

        $default = substr($expression, $colon + 1);

        // Strip optional leading '-' (bash :-default syntax)
        return [
            'name' => substr(string: $expression, offset: 0, length: $colon),
            'default' => str_starts_with($default, '-') ? substr($default, 1) : $default,
        ];
    }
}
