# ADR-002: Zero-Dependency YAML Parser

## Status

Accepted — V4.2.0 (decided in the 4.0 line; amended by the 4.2 deep
review and by ADR-011)

## Date

2026-11-28 — recorded in this layout; the 4.x tarballs did not date the
decision.

## Context

The 2.x line of the configurator depended on `symfony/yaml`, a
transitive chain of four packages, against the ecosystem's preference
for components without runtime dependencies.

Configuration files use a small subset of YAML 1.2: mappings, nested
structures, sequences, comments, quoted strings, block scalars (| and >)
and scalar type resolution. Anchors, aliases, tags and complex keys are
unused in practice.

### Prior Art

- symfony/yaml and the PECL yaml extension (libyaml): complete parsers,
  as a dependency or an extension.
- PyYAML, used as the reference of the differential tests below.

## Decision

A built-in parser for the configuration subset: block mappings and
sequences, flow collections, single- and double-quoted strings, block
scalars with chomping and indentation indicators, the core schema's
scalar types (null, bool, int, float, inf, nan), inline comments, the
UTF-8 BOM and document markers. Features outside the subset fail loudly
instead of being misread.

## Consequences

### Positive

- No runtime dependency, and no third-party parser in the attack
  surface.

### Negative

- Anchors and aliases are not supported; files that need them use the
  PHP format.
- The package maintains a parser of its own.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep symfony/yaml | four packages in every application's tree for a subset the configurator can parse itself |
| The yaml extension | not installed by default; an extension cannot be required by a library that wants to install everywhere |
| Drop YAML | the format most configuration directories already use |

## Amendment (4.2 deep review)

Differential testing against PyYAML showed that the first, single-pass
design silently corrupted common patterns: `- key: value` items became
strings, sequences written at the parent key's indentation produced
numeric keys, `|-` and `>-` lost their content, and block scalars lost
blank lines. Blank lines and comments were dropped before block scalars
were recognised, and quote scanning treated any `\` before a quote as an
escape.

The parser now runs in two phases. The lexical phase consumes block
scalars and multi-line flow collections from the raw text and rewrites
them as single lines before comments and blank lines go; structural
scans work on a copy with quoted spans masked. The structural phase
builds mappings and sequences from indentation, and a line it cannot
place fails instead of being skipped. The loader matches PyYAML on the
42-document differential corpus; `|` and `>` keep one final line break
(clip chomping); blank lines inside multi-line plain scalars still fold
into a space (a documented limitation).

## Amendment (ADR-011)

Syntax errors are LoaderException CFG_2820 and unsupported features
CFG_2822 (they were 1102 and 1007). Messages describe the broken line,
by the key it declares or the kind of line, instead of repeating it, so
a value on a broken line does not reach a log.

## Amendment (7.1.0)

The parser still read some YAML as something else: an integer beyond 64
bits became the largest one, and an anchor, an alias or a tag inside a
flow collection, on a key or on a nested item became text, and so did a
tag with one `!` anywhere. They fail now. Where no name follows the `&`,
`*` or `!`, as in `*.log` or a cron line, the value stays text, as in
earlier versions, although other YAML parsers refuse it.

## Amendment — 7.1.0 (2026-12-28): an exception to the promise

What the parser read as something else loaded in 7.0.1, and fails since
7.1.0 (CFG_2820, CFG_2822). KaririCode Specification 4.11.0 §32.3 does not
allow a minor version to narrow what it accepts. It is therefore an
exception of this package, to correct a wrong result, and the README names
it under *Compatibility*. It does not wait for 8.0, because until then an
application could start with a value that its file does not hold. A value
that is meant as text goes in quotes.

## Amendment — 7.2.0 (2027-01-01): one document, and each key once

The parser kept the last of two equal keys, and read the content behind a
`---` as part of the document before it. A second `security:` block could
turn off what the first one turned on, and nothing said so. YAML 1.2
requires the keys of a mapping to be unique, and the TOML loader refuses a
repeated one already. Both fail now: a repeated key with CFG_2820, a second
document with CFG_2822, because a configuration is one tree. Markers around
a single document stay accepted.

It is an exception to the promise of KaririCode Specification §32.3 for the
reason given for 7.1.0, and the README names it under *Compatibility*.

In a flow sequence, `[home: /]` is a pair, as in YAML 1.2. `+12` and `1e3`
stay text: a change of their type would reach applications that hold
telephone numbers and hashes, and the typed reads convert them.

## References

- YAML 1.2.2; PyYAML (differential reference).
- ADR-008, ADR-011; SPEC-CONFIGURATOR §9.1.
