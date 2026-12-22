# Snapshot isolation: local benchmark

This experiment compares the unisolated PR head `7d02ae0` with the first
working snapshot implementation `591c443`. Later commits refine analysis annotations, tests
and documentation; measure the current candidate again when evaluating overhead. The baseline does not provide equivalent isolation,
so this measures its incremental cost, not an interchangeable alternative.

PHP 8.4.28 CLI on one shared Linux environment, OPcache/JIT off. Each
process creates 1,024 branches, performs 20 warm-up seals and then 500
timed seals. It subsequently measures one million mixed scalar reads
(three getInt calls to one get) and checks the result. Nine independent
process pairs per profile, alternating baseline/candidate order. Table
entries are medians across processes; the memory measures cover only the
seal and report PHP's live and peak allocation deltas, not resident memory.

| Tree | Seal, before → after | Mixed read, before → after | Retained / peak extra, after |
|---|---:|---:|---:|
| Arrays and scalars | 0.14 µs → 578 µs | 254 ns → 249 ns | 752 / 792 KiB |
| With plain records | 0.14 µs → 672 µs | 232 ns → 233 ns | 792 / 833 KiB |

Baseline retained and peak deltas were zero: it reused the input by
reference/copy-on-write. There is a measurable load-time and memory cost;
the small mixed-read differences should not be interpreted as a speedup
or as proof of parity. Reads of whole subtrees with record handles make
defensive copies and are not measured by this lane. This does not replace
the repository's DevKit instruction-count gate.

To reproduce, create a baseline worktree and install the same committed
Composer lock into both worktrees. From the candidate, run the following
two commands nine times per profile, reversing their order on alternate
rounds. Replace `plain` with `records` for the second profile.

```sh
php tools/quality/lane-snapshot.php /path/to/baseline plain
php tools/quality/lane-snapshot.php "$PWD" plain
```

## Sharing what needs no isolation (2026-12-22)

The copier above rebuilt every array that held another array. Since 7.0.0
it rebuilds only the levels above a reference or a record. The same script
compared `4982dce` with that change: PHP 8.4.28 CLI, OPcache and JIT off,
nine process pairs per profile in alternating order, medians.

| Tree | Seal | Mixed read | Read of a record or subtree | Retained by the seal | Peak extra |
|---|---:|---:|---:|---:|---:|
| Arrays and scalars | 695 µs → 595 µs | 231 ns → 227 ns | 238 ns → 226 ns | 376 KiB → 0 | 456 KiB → 112 B |
| With plain records | 885 µs → 946 µs | 233 ns → 235 ns | 963 ns → 1,028 ns | 416 KiB → 416 KiB | 497 KiB → 497 KiB |

A tree with a record in every branch pays 7% more for the bookkeeping and
gains nothing; a configuration of arrays and scalars, the usual one, stops
paying for a second tree. The times of the two tables come from different
runs and are not comparable with each other (Specification §13.4).
