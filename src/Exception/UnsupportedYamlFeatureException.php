<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: UnsupportedYamlFeatureException ───────────────────────
// A YAML feature outside the subset the loader reads (2822).
// ─────────────────────────────────────────────────────────────────────

/**
 * A YAML feature outside the subset the YAML loader reads.
 *
 * Each named constructor is one feature; the message names it, the
 * line, and the PHP format that supports it.
 * Family Configuration; code 2822 (ConfigCode::UnsupportedYamlFeature).
 *
 * Preconditions: the named constructors take the line of the feature,
 * 1-based.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example: a YAML file with `base: &defaults` throws anchor(1).
 *
 * ```php
 * try {
 *     throw \KaririCode\Configurator\Exception\UnsupportedYamlFeatureException::anchor(3);
 * } catch (\KaririCode\Configurator\Exception\UnsupportedYamlFeatureException $error) {
 *     assert($error instanceof \KaririCode\Configurator\Exception\ConfigurationException);
 *     assert($error->getMessage() !== '');
 * }
 * ```
 *
 * References: ADR-011, ADR-014; YAML 1.2.2; Specification 4.8.1 §8.4.
 *
 * @api
 */
final class UnsupportedYamlFeatureException extends ConfigurationBase implements ConfigurationException
{
    private const string YAML_ADVICE = 'Use PHP format for advanced YAML features, or remove the unsupported syntax.';

    /** The line of the file that breaks the rule; 0 when the parser does not know it. */
    public private(set) int $lineNumber = 0;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: ConfigCode::UnsupportedYamlFeature, message: $message, previous: $previous);
    }

    public static function anchor(int $line): self
    {
        $failure = new self(
            message: "Unsupported YAML feature at line {$line}: YAML anchors (&name) are not supported. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function mergeKey(int $line): self
    {
        $failure = new self(
            message: "Unsupported YAML feature at line {$line}: YAML merge keys (<<:) are not supported. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function alias(int $line): self
    {
        $failure = new self(
            message: "Unsupported YAML feature at line {$line}: YAML aliases (*name) are not supported. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function typeTag(int $line): self
    {
        $failure = new self(
            message: "Unsupported YAML feature at line {$line}: YAML type tags (!!type, !name) are not supported. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function tabIndentation(int $line): self
    {
        $failure = new self(
            message: "Unsupported YAML feature at line {$line}: Tab indentation is not allowed — use spaces only. " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function severalDocuments(int $line): self
    {
        $failure = new self(
            message: "Unsupported YAML feature at line {$line}: a file holds one document — put the content behind the marker (--- or ...) in a file of its own.",
        );
        $failure->lineNumber = $line;

        return $failure;
    }

    public static function multiLineQuotedScalar(int $line): self
    {
        $failure = new self(
            message: "Unsupported YAML feature at line {$line}: quoted scalars spanning several lines are not supported — use a block scalar (| or >). " . self::YAML_ADVICE,
        );
        $failure->lineNumber = $line;

        return $failure;
    }
}
