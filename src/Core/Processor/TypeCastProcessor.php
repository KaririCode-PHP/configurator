<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Processor;

use KaririCode\Configurator\Exception\TypeCastFailedException;
use KaririCode\Contract\Configuration\ValueProcessor;

/**
 * Applies the type prefixes of configuration strings, after the Symfony
 * env var processors: `int:`, `float:`, `bool:`, `json:`, `csv:`,
 * `base64:`, `file:` (reads the file, trimmed), `trim:`, `lower:` and
 * `upper:`; registerCaster() adds a prefix of its own.
 *
 * Preconditions: a prefix runs only on a string that starts with it; a
 * payload that does not convert raises TypeCastFailedException (CFG_2831)
 * without repeating the payload. After EnvironmentProcessor, a prefix in
 * the value of a variable runs too, `file:` included, so the variables come
 * from a trusted source.
 *
 * Thread-safety: mutable through registerCaster(); register every caster
 * before the processor is shared.
 *
 * Side effects: `file:` reads the file it names; the other casters have
 * none.
 *
 * Example:
 *
 *     $processor = new TypeCastProcessor();
 *     $port = $processor->process('int:8080'); // 8080
 *
 * ```php
 * $processor = new \KaririCode\Configurator\Core\Processor\TypeCastProcessor();
 * assert($processor->process('int:8080') === 8080);
 * ```
 *
 * References: ADR-005, ADR-011; Symfony DependencyInjection env var
 * processors.
 *
 * @since 4.2.0
 *
 * @api
 */
final class TypeCastProcessor implements ValueProcessor
{
    /** @var array<string, \Closure(string): mixed> */
    private array $casters;

    public function __construct()
    {
        $this->casters = $this->defaultCasters();
    }

    #[\Override]
    public function supports(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $colonPos = strpos($value, ':');

        if ($colonPos === false || $colonPos === 0) {
            return false;
        }

        $prefix = substr(string: $value, offset: 0, length: $colonPos);

        return isset($this->casters[$prefix]);
    }

    #[\Override]
    public function process(#[\SensitiveParameter] mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        $colonPos = strpos($value, ':');

        if ($colonPos === false) {
            return $value;
        }

        $prefix = substr(string: $value, offset: 0, length: $colonPos);
        $payload = substr($value, $colonPos + 1);

        $caster = $this->casters[$prefix] ?? null;

        if ($caster === null) {
            return $value;
        }

        return $caster($payload);
    }

    /**
     * Registers a custom type caster for a given prefix.
     *
     * @param \Closure(string): mixed $caster Transform function
     */
    public function registerCaster(string $prefix, \Closure $caster): self
    {
        $this->casters[$prefix] = $caster;

        return $this;
    }

    // ── Built-in Casters ─────────────────────────────────────────────────

    /** @return array<string, \Closure(string): mixed> */
    private function defaultCasters(): array
    {
        return [
            'int' => static function (#[\SensitiveParameter] string $v): int {
                $integer = filter_var(value: $v, filter: FILTER_VALIDATE_INT);

                return $integer === false
                    ? throw TypeCastFailedException::notAnInteger()
                    : $integer;
            },

            'float' => static function (#[\SensitiveParameter] string $v): float {
                $float = filter_var(value: $v, filter: FILTER_VALIDATE_FLOAT);

                return $float === false
                    ? throw TypeCastFailedException::notAFloat()
                    : $float;
            },

            'bool' => static fn(#[\SensitiveParameter] string $v): bool => match (strtolower($v)) {
                'true', '1', 'yes', 'on' => true,
                'false', '0', 'no', 'off', '' => false,
                default => throw TypeCastFailedException::notABoolean(),
            },

            'json' => static function (#[\SensitiveParameter] string $v): mixed {
                /** @var mixed $decoded JSON may hold any type. */
                $decoded = json_decode(json: $v, associative: true, depth: 512);

                // Not JSON_THROW_ON_ERROR: the trace of that exception holds the arguments of json_decode(), the value included.
                return json_last_error() === JSON_ERROR_NONE
                    ? $decoded
                    : throw TypeCastFailedException::notJson(new \JsonException(json_last_error_msg(), json_last_error()));
            },

            'csv' => static fn(#[\SensitiveParameter] string $v): array => $v === ''
                ? []
                : array_map('trim', explode(',', $v)),

            'base64' => static function (#[\SensitiveParameter] string $v): string {
                $decoded = base64_decode($v, true);

                if ($decoded === false) {
                    throw TypeCastFailedException::notBase64();
                }

                return $decoded;
            },

            'file' => self::readFile(...),

            'trim' => static fn(#[\SensitiveParameter] string $v): string => trim($v),

            'lower' => static fn(#[\SensitiveParameter] string $v): string => strtolower($v),

            'upper' => static fn(#[\SensitiveParameter] string $v): string => strtoupper($v),
        ];
    }

    private static function readFile(#[\SensitiveParameter] string $value): string
    {
        if (!is_file($value) || !is_readable($value)) {
            throw TypeCastFailedException::fileUnreadable();
        }

        $content = file_get_contents($value);

        return $content !== false
            ? trim($content)
            : throw TypeCastFailedException::fileUnreadable();
    }
}
