<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ParseErrorException ───────────────────────────────────
// Content that breaks the syntax of its format (2820).
// ─────────────────────────────────────────────────────────────────────

/**
 * Configuration content that breaks a rule of its format's syntax.
 *
 * Each named constructor is one rule of the YAML, TOML, JSON or INI
 * subset the loaders read; unparseable() reports a broken rule with the
 * file that holds it, and chains the rule's own failure as the previous
 * exception. Messages name the rule, the line and valid keys, never
 * configuration values.
 * Family Configuration; code 2820 (ConfigCode::ParseError).
 *
 * Preconditions: a parser throws a rule's failure without the file; the
 * loader wraps it with unparseable() or atLine().
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: a TOML file with `[server` throws
 * unparseable('/app/config/app.toml', malformedTableHeader()).
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\ParseErrorException::malformedTableHeader();
 * } catch (\KaririCode\Configurator\Exception\ParseErrorException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-013, ADR-014; YAML 1.2.2; TOML 1.0.0;
 * Specification 4.8.1 §8.4, E-047.
 *
 * @api
 */
final class ParseErrorException extends ConfigurationBase implements ConfigurationException
{
    /** What made the content unparseable, without the file; empty for the other failures. */
    public readonly string $reason;

    /** The configuration file; empty when the failure knows none. */
    public private(set) string $path = '';

    /** The line of the file that breaks the rule; 0 when the parser does not know it. */
    public private(set) int $lineNumber = 0;

    /** The key or table the rule names, when it names one that is valid. */
    public private(set) ?string $key = null;

    private function __construct(string $message, string $reason = '', ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::ParseError, message: $message, previous: $previous);
        $this->reason = $reason;
    }

    /** A syntax rule a parser found broken, reported with the file that holds it. */
    public static function unparseable(string $path, self $syntax): self
    {
        $failure = new self(
            message: 'Failed to parse ' . self::quote($path) . ": {$syntax->reason}.",
            reason: $syntax->reason,
            previous: $syntax,
        );
        $failure->path = $path;
        $failure->lineNumber = $syntax->lineNumber;
        $failure->key = $syntax->key;

        return $failure;
    }

    public static function jsonUnparseable(string $path, \JsonException $previous): self
    {
        $failure = new self(
            message: 'Failed to parse ' . self::quote($path) . ': not valid JSON.',
            reason: 'not valid JSON',
            previous: $previous,
        );
        $failure->path = $path;

        return $failure;
    }

    /** $line is 0 when PHP's INI scanner reported none. */
    public static function iniUnparseable(string $path, int $line): self
    {
        $reason = $line > 0 ? "not valid INI syntax on line {$line}" : 'not valid INI syntax';

        $failure = new self(
            message: 'Failed to parse ' . self::quote($path) . ": {$reason}.",
            reason: $reason,
        );
        $failure->path = $path;
        $failure->lineNumber = $line;

        return $failure;
    }

    /** The rule a TOML line broke, with the line the parser was reading. */
    public static function atLine(self $syntax, int $line): self
    {
        $reason = "{$syntax->reason} on line {$line}";

        $failure = new self(message: $reason, reason: $reason, previous: $syntax);
        $failure->lineNumber = $line;
        $failure->key = $syntax->key;

        return $failure;
    }

    public static function expectedKeyValue(): self
    {
        return new self(message: "expected 'key = value'", reason: "expected 'key = value'");
    }

    public static function unterminatedArray(): self
    {
        return new self(message: 'unterminated array', reason: 'unterminated array');
    }

    public static function malformedTableHeader(): self
    {
        return new self(message: 'malformed table header', reason: 'malformed table header');
    }

    public static function unterminatedQuotedKey(): self
    {
        return new self(message: 'unterminated quoted key', reason: 'unterminated quoted key');
    }

    public static function invalidKey(): self
    {
        return new self(message: 'invalid key', reason: 'invalid key');
    }

    public static function missingValue(): self
    {
        return new self(message: 'missing value', reason: 'missing value');
    }

    public static function invalidString(): self
    {
        $rule = 'invalid string (unterminated, or text after the closing quote)';

        return new self(message: $rule, reason: $rule);
    }

    public static function unquotedString(): self
    {
        $rule = 'invalid value (strings must be quoted)';

        return new self(message: $rule, reason: $rule);
    }

    public static function integerOverflow(): self
    {
        return new self(message: 'integer does not fit in 64 bits', reason: 'integer does not fit in 64 bits');
    }

    public static function unescapedControlCharacter(): self
    {
        $rule = 'control characters must be escaped in strings';

        return new self(message: $rule, reason: $rule);
    }

    public static function invalidEscape(): self
    {
        return new self(message: 'invalid escape sequence', reason: 'invalid escape sequence');
    }

    /** $digits is 2 for \x, 4 for \u and 8 for \U. */
    public static function shortUnicodeEscape(int $digits): self
    {
        $rule = "invalid escape sequence: expected {$digits} hexadecimal digits";

        return new self(message: $rule, reason: $rule);
    }

    public static function invalidCodePoint(): self
    {
        return new self(message: 'invalid Unicode scalar value', reason: 'invalid Unicode scalar value');
    }

    public static function multiLineInlineTable(): self
    {
        $rule = 'inline tables must be on a single line';

        return new self(message: $rule, reason: $rule);
    }

    public static function expectedInlineKeyValue(): self
    {
        $rule = "expected 'key = value' in an inline table";

        return new self(message: $rule, reason: $rule);
    }

    public static function emptyItem(): self
    {
        return new self(message: "unexpected ',' (empty item)", reason: "unexpected ',' (empty item)");
    }

    public static function mismatchedBracket(): self
    {
        return new self(message: 'mismatched closing bracket', reason: 'mismatched closing bracket');
    }

    public static function textAfterBracket(): self
    {
        $rule = 'unexpected text after a closing bracket';

        return new self(message: $rule, reason: $rule);
    }

    public static function unbalancedBrackets(): self
    {
        return new self(message: 'unbalanced brackets', reason: 'unbalanced brackets');
    }

    public static function tableRedefined(string $table): self
    {
        $rule = 'table ' . self::quote($table) . ' is already defined';

        $failure = new self(message: $rule, reason: $rule);
        $failure->key = $table;

        return $failure;
    }

    public static function keyNotATable(string $key): self
    {
        $rule = 'key ' . self::quote($key) . ' is not a table';

        $failure = new self(message: $rule, reason: $rule);
        $failure->key = $key;

        return $failure;
    }

    public static function duplicateKey(string $key): self
    {
        $rule = 'duplicate key ' . self::quote($key);

        $failure = new self(message: $rule, reason: $rule);
        $failure->key = $key;

        return $failure;
    }

    public static function overIndentedBlankLine(): self
    {
        $rule = 'a blank line before the first line of a block scalar is indented past it';

        return new self(message: $rule, reason: $rule);
    }

    public static function unterminatedFlowCollection(int $startLine): self
    {
        $rule = "unterminated flow collection starting on line {$startLine}";

        $failure = new self(message: $rule, reason: $rule);
        $failure->lineNumber = $startLine;

        return $failure;
    }

    /** $key names the key on the line, when the line holds one. */
    public static function badIndentation(?string $key): self
    {
        $rule = $key === null ? 'bad indentation' : 'bad indentation at the key ' . self::quote($key);

        $failure = new self(message: $rule, reason: $rule);
        $failure->key = $key;

        return $failure;
    }

    public static function expectedMappingEntry(int $indentation): self
    {
        $rule = "expected 'key: value' at indentation {$indentation}";

        return new self(message: $rule, reason: $rule);
    }

    public static function expectedSequenceItem(int $indentation): self
    {
        $rule = "expected a sequence item '- ' at indentation {$indentation}";

        return new self(message: $rule, reason: $rule);
    }

    public static function continuationAfterFlowOrQuoted(): self
    {
        $rule = 'a continuation line cannot follow a flow collection or a quoted scalar';

        return new self(message: $rule, reason: $rule);
    }

    public static function keyInPlainScalar(): self
    {
        $rule = 'a key or a sequence item cannot continue a multi-line plain scalar';

        return new self(message: $rule, reason: $rule);
    }

    public static function mismatchedFlowBracket(): self
    {
        $rule = 'mismatched closing bracket in a flow collection';

        return new self(message: $rule, reason: $rule);
    }

    public static function textAfterFlowCollection(): self
    {
        $rule = 'unexpected text after a flow collection';

        return new self(message: $rule, reason: $rule);
    }

    public static function unbalancedFlowCollection(): self
    {
        return new self(message: 'unbalanced flow collection', reason: 'unbalanced flow collection');
    }
}
