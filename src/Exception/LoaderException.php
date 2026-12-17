<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: LoaderException ───────────────────────────────────────
// A file the configuration cannot load or parse (2810–2829).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a configuration file that cannot be used: an extension no
 * loader handles, a file that is missing or unreadable, content that
 * breaks its format or uses a feature outside the supported subset, or
 * a PHP or JSON file that does not hold an array. Messages name the file
 * and the line; they state the rule that broke without repeating the
 * content, so a secret on a broken line does not reach a log (E-047).
 *
 * Preconditions: built only through its named constructors, one per rule;
 * none takes a text (Specification 4.8.1 §8.4; ADR-013). The parsers raise
 * the rule, which knows no file; the TOML parser adds the line through
 * atLine(), and the loader that read the file reports it through
 * unparseable(), with the same `$reason`. What a handler reads is typed
 * data: `$reason`, `$path`, `$lineNumber` and `$key`. invalidSyntax(),
 * parseError(), unsupportedYamlFeature() and unsupportedTomlFeature(),
 * which take a text, are deprecated until 6.0.0.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $data = new TomlLoader()->load('/app/config/app.toml');
 *     } catch (LoaderException $e) {
 *         $why = $e->reason; // "unterminated array on line 4", without the file
 *     }
 *
 * References: ADR-002, ADR-008, ADR-011, ADR-013; Spec V4.3.3 §8.4
 * (Configuration family). ARFA 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class LoaderException extends ConfigurationBase implements ConfigurationException
{
    private const string YAML_ADVICE = 'Use PHP format for advanced YAML features, or remove the unsupported syntax.';

    private const string TOML_ADVICE = 'Use PHP format for advanced TOML features, or remove the unsupported syntax.';

    /** What made the content unparseable, without the file; empty for the other failures. */
    public readonly string $reason;

    /** The configuration file; empty when the failure knows none. */
    public private(set) string $path = '';

    /** The line of the file that breaks the rule; 0 when the parser does not know it. */
    public private(set) int $lineNumber = 0;

    /** The key or table the rule names, when it names one that is valid. */
    public private(set) ?string $key = null;

    private function __construct(ConfigCode $code, string $message, string $reason = '', ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
        $this->reason = $reason;
    }

    // ── The file ─────────────────────────────────────────────────────────

    public static function unsupportedFormat(string $extension): self
    {
        return new self(code: ConfigCode::UnsupportedFormat, message: 'No loader registered for extension: ' . self::quote($extension) . '.');
    }

    public static function fileNotFound(string $path): self
    {
        $failure = new self(
            code: ConfigCode::FileNotFound,
            message: 'Configuration file not found: ' . self::quote($path) . '.',
        );
        $failure->path = $path;

        return $failure;
    }

    public static function fileUnreadable(string $path): self
    {
        $failure = new self(
            code: ConfigCode::FileUnreadable,
            message: 'Configuration file is not readable: ' . self::quote($path) . '.',
        );
        $failure->path = $path;

        return $failure;
    }

    /**
     * For custom Loader implementations that confine paths to a base
     * directory. None of the built-in loaders performs that check.
     */
    public static function pathTraversal(string $path): self
    {
        $failure = new self(
            code: ConfigCode::PathTraversal,
            message: 'Path traversal detected: ' . self::quote($path) . '.',
        );
        $failure->path = $path;

        return $failure;
    }

    public static function invalidReturnType(string $path, string $actual): self
    {
        $failure = new self(
            code: ConfigCode::InvalidReturnType,
            message: 'Configuration file ' . self::quote($path) . " must hold an array, got {$actual}.",
        );
        $failure->path = $path;

        return $failure;
    }

    /** A syntax rule a parser found broken, reported with the file that holds it. */
    public static function unparseable(string $path, self $syntax): self
    {
        $failure = new self(
            code: ConfigCode::ParseError,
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
            code: ConfigCode::ParseError,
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
            code: ConfigCode::ParseError,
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

        $failure = new self(code: ConfigCode::ParseError, message: $reason, reason: $reason, previous: $syntax);
        $failure->lineNumber = $line;
        $failure->key = $syntax->key;

        return $failure;
    }

    // ── Features outside the supported subset (2822, 2823) ───────────────

    public static function yamlAnchor(int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedYamlFeature,
            message: "Unsupported YAML feature at line {$line}: YAML anchors (&name) are not supported. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function yamlMergeKey(int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedYamlFeature,
            message: "Unsupported YAML feature at line {$line}: YAML merge keys (<<:) are not supported. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function yamlAlias(int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedYamlFeature,
            message: "Unsupported YAML feature at line {$line}: YAML aliases (*name) are not supported. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function yamlTypeTag(int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedYamlFeature,
            message: "Unsupported YAML feature at line {$line}: YAML type tags (!!type) are not supported. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function yamlTabIndentation(int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedYamlFeature,
            message: "Unsupported YAML feature at line {$line}: Tab indentation is not allowed — use spaces only. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function yamlMultiLineQuotedScalar(int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedYamlFeature,
            message: "Unsupported YAML feature at line {$line}: quoted scalars spanning several lines are not supported — use a block scalar (| or >). " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function tomlArrayOfTables(int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedTomlFeature,
            message: "Unsupported TOML feature at line {$line}: TOML arrays of tables ([[table]]) are not supported. " . self::TOML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function tomlMultiLineString(int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedTomlFeature,
            message: "Unsupported TOML feature at line {$line}: TOML multi-line strings (\"\"\" or ''') are not supported. " . self::TOML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function tomlDateTime(int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedTomlFeature,
            message: "Unsupported TOML feature at line {$line}: TOML date/time values are not supported — quote them as strings. " . self::TOML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    // ── Syntax rules, raised by the parsers without the file (2820) ──────

    public static function expectedKeyValue(): self
    {
        return new self(code: ConfigCode::ParseError, message: "expected 'key = value'", reason: "expected 'key = value'");
    }

    public static function unterminatedArray(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'unterminated array', reason: 'unterminated array');
    }

    public static function malformedTableHeader(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'malformed table header', reason: 'malformed table header');
    }

    public static function unterminatedQuotedKey(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'unterminated quoted key', reason: 'unterminated quoted key');
    }

    public static function invalidKey(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'invalid key', reason: 'invalid key');
    }

    public static function missingValue(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'missing value', reason: 'missing value');
    }

    public static function invalidString(): self
    {
        $rule = 'invalid string (unterminated, or text after the closing quote)';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function unquotedString(): self
    {
        $rule = 'invalid value (strings must be quoted)';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function integerOverflow(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'integer does not fit in 64 bits', reason: 'integer does not fit in 64 bits');
    }

    public static function unescapedControlCharacter(): self
    {
        $rule = 'control characters must be escaped in strings';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function invalidEscape(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'invalid escape sequence', reason: 'invalid escape sequence');
    }

    /** $digits is 2 for \x, 4 for \u and 8 for \U. */
    public static function shortUnicodeEscape(int $digits): self
    {
        $rule = "invalid escape sequence: expected {$digits} hexadecimal digits";

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function invalidCodePoint(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'invalid Unicode scalar value', reason: 'invalid Unicode scalar value');
    }

    public static function multiLineInlineTable(): self
    {
        $rule = 'inline tables must be on a single line';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function expectedInlineKeyValue(): self
    {
        $rule = "expected 'key = value' in an inline table";

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function emptyItem(): self
    {
        return new self(code: ConfigCode::ParseError, message: "unexpected ',' (empty item)", reason: "unexpected ',' (empty item)");
    }

    public static function mismatchedBracket(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'mismatched closing bracket', reason: 'mismatched closing bracket');
    }

    public static function textAfterBracket(): self
    {
        $rule = 'unexpected text after a closing bracket';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function unbalancedBrackets(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'unbalanced brackets', reason: 'unbalanced brackets');
    }

    public static function tableRedefined(string $table): self
    {
        $rule = 'table ' . self::quote($table) . ' is already defined';

        $failure = new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
        $failure->key = $table;

        return $failure;
    }

    public static function keyNotATable(string $key): self
    {
        $rule = 'key ' . self::quote($key) . ' is not a table';

        $failure = new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
        $failure->key = $key;

        return $failure;
    }

    public static function duplicateKey(string $key): self
    {
        $rule = 'duplicate key ' . self::quote($key);

        $failure = new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
        $failure->key = $key;

        return $failure;
    }

    public static function overIndentedBlankLine(): self
    {
        $rule = 'a blank line before the first line of a block scalar is indented past it';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function unterminatedFlowCollection(int $startLine): self
    {
        $rule = "unterminated flow collection starting on line {$startLine}";

        $failure = new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
        $failure->lineNumber = $startLine;

        return $failure;
    }

    /** $key names the key on the line, when the line holds one. */
    public static function badIndentation(?string $key): self
    {
        $rule = $key === null ? 'bad indentation' : 'bad indentation at the key ' . self::quote($key);

        $failure = new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
        $failure->key = $key;

        return $failure;
    }

    public static function expectedMappingEntry(int $indentation): self
    {
        $rule = "expected 'key: value' at indentation {$indentation}";

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function expectedSequenceItem(int $indentation): self
    {
        $rule = "expected a sequence item '- ' at indentation {$indentation}";

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function continuationAfterFlowOrQuoted(): self
    {
        $rule = 'a continuation line cannot follow a flow collection or a quoted scalar';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function keyInPlainScalar(): self
    {
        $rule = 'a key or a sequence item cannot continue a multi-line plain scalar';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function mismatchedFlowBracket(): self
    {
        $rule = 'mismatched closing bracket in a flow collection';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function textAfterFlowCollection(): self
    {
        $rule = 'unexpected text after a flow collection';

        return new self(code: ConfigCode::ParseError, message: $rule, reason: $rule);
    }

    public static function unbalancedFlowCollection(): self
    {
        return new self(code: ConfigCode::ParseError, message: 'unbalanced flow collection', reason: 'unbalanced flow collection');
    }

    // ── Deprecated: they take a text ─────────────────────────────────────

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, which states it (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function invalidSyntax(string $reason): self
    {
        return new self(code: ConfigCode::ParseError, message: $reason, reason: $reason);
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use unparseable(), jsonUnparseable() or iniUnparseable(), which state the rule (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function parseError(string $path, string $reason, ?\Throwable $previous = null): self
    {
        $failure = new self(
            code: ConfigCode::ParseError,
            message: 'Failed to parse ' . self::quote($path) . ": {$reason}.",
            reason: $reason,
            previous: $previous,
        );
        $failure->path = $path;

        return $failure;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the feature, such as yamlAnchor() (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function unsupportedYamlFeature(string $feature, int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedYamlFeature,
            message: "Unsupported YAML feature at line {$line}: {$feature}. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the feature, such as tomlArrayOfTables() (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function unsupportedTomlFeature(string $feature, int $line): self
    {
        $failure = new self(
            code: ConfigCode::UnsupportedTomlFeature,
            message: "Unsupported TOML feature at line {$line}: {$feature}. " . self::TOML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }
}
