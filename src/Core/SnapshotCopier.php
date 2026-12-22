<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core;

use DateTimeImmutable;
use KaririCode\Configurator\Exception\InvalidSnapshotException;
use ReflectionReference;
use stdClass;
use UnitEnum;

/**
 * Copies one configuration graph as a tree, without invoking user code.
 *
 * Active identities detect back edges, not repeated references in sibling
 * branches. A new copier is used for each boundary crossing. Enum cases
 * can be shared; plain records and date values are detached on reads.
 *
 * Preconditions: use a fresh copier for each boundary crossing.
 * Thread-safety: one instance belongs to one synchronous traversal.
 * Side effects: only the instance records active identities and copy needs.
 * Example: `$snapshot = new SnapshotCopier()->copy($candidate);`
 * References: SPEC-CONFIGURATOR §5; PHP ReflectionReference.
 *
 * @internal
 */
final class SnapshotCopier
{
    private const int MAX_DEPTH = 64;

    private const int MAX_NODES = 100_000;

    private int $remaining = self::MAX_NODES;

    /** Arrays rebuilt and records copied so far: what a subtree left unchanged can be shared, and its reads stay cheap. */
    private int $replacements = 0;

    /** @var array<int|string, true> Array reference IDs and object IDs occupy separate key types. */
    private array $active = [];

    public private(set) bool $hasMutableHandles = false;

    /**
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    public function copy(#[\SensitiveParameter] array $values): array
    {
        $this->remaining = self::MAX_NODES;

        return $this->copyArray($values, 0);
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    private function copyArray(#[\SensitiveParameter] array $values, int $depth): array
    {
        $this->guardDepth($depth);
        $patch = [];

        /** @var mixed $value Configuration leaves may have any input type. */
        foreach ($values as $key => $value) {
            if (--$this->remaining < 0) {
                throw InvalidSnapshotException::budgetExceeded();
            }

            $ref = ReflectionReference::fromArrayElement($values, $key);
            if ($ref !== null || is_array($value) || is_object($value)) {
                $before = $this->replacements;
                $copy = $this->copyTracked(value: $value, ref: $ref, depth: $depth);
                if ($ref !== null || $this->replacements !== $before) {
                    $patch[$key] = $copy;
                }
            } else {
                $this->copyValue($value, $depth + 1);
            }
        }

        if ($patch === []) {
            return $values;
        }

        ++$this->replacements;

        return array_replace($values, $patch);
    }

    /**
     * Copies one element; a referenced array is tracked while it is copied, so a cycle through it is refused.
     *
     * @return array<array-key, mixed>|string|int|float|bool|stdClass|DateTimeImmutable|UnitEnum|null
     */
    private function copyTracked(#[\SensitiveParameter] mixed $value, ?ReflectionReference $ref, int $depth): mixed
    {
        $id = $ref !== null && is_array($value) ? 'r:' . $ref->getId() : null;
        if ($id !== null) {
            $this->enter($id);
        }
        $candidate = $this->copyValue($value, $depth + 1);
        if ($id !== null) {
            unset($this->active[$id]);
        }

        return $candidate;
    }

    /** @return array<array-key, mixed>|string|int|float|bool|stdClass|DateTimeImmutable|UnitEnum|null */
    private function copyValue(#[\SensitiveParameter] mixed $value, int $depth): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        return match (true) {
            is_array($value) => $this->copyArray($value, $depth),
            $value instanceof stdClass && $value::class === stdClass::class => $this->copyRecord($value, $depth),
            $value instanceof UnitEnum => $value,
            $value instanceof DateTimeImmutable && $value::class === DateTimeImmutable::class => $this->copyDate($value),
            default => throw InvalidSnapshotException::unsupportedValue(),
        };
    }

    private function copyRecord(#[\SensitiveParameter] stdClass $value, int $depth): stdClass
    {
        $id = spl_object_id($value);
        $this->enter($id);
        $this->hasMutableHandles = true;
        ++$this->replacements;
        /** @var stdClass $copy Casting a PHP array to object yields stdClass. */
        $copy = (object) $this->copyArray((array) $value, $depth);
        unset($this->active[$id]);

        return $copy;
    }

    private function copyDate(#[\SensitiveParameter] DateTimeImmutable $value): DateTimeImmutable
    {
        if (get_object_vars($value) !== []) {
            throw InvalidSnapshotException::unsupportedValue();
        }

        $this->hasMutableHandles = true;
        ++$this->replacements;

        return DateTimeImmutable::createFromInterface($value);
    }

    private function enter(int|string $id): void
    {
        if (isset($this->active[$id])) {
            throw InvalidSnapshotException::circularReference();
        }

        $this->active[$id] = true;
    }

    private function guardDepth(int $depth): void
    {
        if ($depth >= self::MAX_DEPTH) {
            throw InvalidSnapshotException::depthExceeded();
        }
    }
}
