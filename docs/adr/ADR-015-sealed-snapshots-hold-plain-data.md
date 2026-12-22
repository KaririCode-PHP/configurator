# ADR-015: A Sealed Configuration Holds Plain Data

## Status

Accepted — V7.0.0

## Date

2026-12-21

## Context

ADR-003 freezes the configuration object, not the values inside it. Until
6.x, a PHP reference kept by the caller, a `stdClass` returned by `get()` or
an object stored in the tree could still change a sealed configuration, and
a merge strategy that threw halfway could leave its changes behind.

## Decision

1. `seal()` copies the tree before the processors run and again after them,
   validates the copy and only then publishes it. A subtree that holds no
   reference and no record is shared instead of copied: PHP separates an
   array when someone writes to it, so sharing it isolates as well.
2. Only values with a defined copy are accepted: scalars, null, arrays, enum
   cases, plain `stdClass` and plain `DateTimeImmutable`. Anything else fails
   with `InvalidSnapshotException` (CFG_2802).
3. The copy is bounded: 64 nested containers counting the root, 100,000
   values, no cycles.
4. A getter returns a copy of a `stdClass` or `DateTimeImmutable` value.
   Trees without them are returned as they are.
5. A custom `MergeStrategy` works on copies. `RecursiveMerge` is final and
   does not write to its arguments, so it skips them.
6. While a load, a merge or a seal runs, the same configuration refuses
   another change.

## Consequences

- An application that keeps closures, services or `DateTime` in its
  configuration files must keep a class name or a plain value there and
  build the object where the application is composed.
- Sealing costs time once per boot, about 0.6 ms for 1,024 branches, and
  memory only for the levels it detaches: none for a tree of arrays and
  scalars ([benchmark](../ARFA-SNAPSHOT-BENCHMARK.md)).
- Reads of a tree without records stay within 1% of the instructions of
  6.0.1 in the lane `configurator-read`. A copy of the whole tree had cost
  2.0% with OPcache: the copied arrays are counted, and those of a cached
  configuration file are not.

## Alternatives Considered

1. **Clone arbitrary objects** — rejected: `clone` is shallow, runs user code
   and is refused by some classes, so isolation would depend on the class.
2. **Keep accepting them by identity** — rejected: the seal would promise an
   immutability it does not give.

## References

- ADR-003, ADR-011, ADR-014
- SPEC-CONFIGURATOR §5; ARFA 1.3 P1
