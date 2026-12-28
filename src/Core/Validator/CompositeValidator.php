<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Validator;

use KaririCode\Configurator\Exception\TypeConstraintException;
use KaririCode\Configurator\Exception\RequiredMissingException;
use KaririCode\Configurator\Exception\SchemaViolationsException;
use KaririCode\Configurator\Contract\ConfigValidator;

/**
 * Runs several validators over the same configuration and reports the
 * violations of all of them in one SchemaViolationsException, so the schemas
 * that config providers declare still apply when the application brings
 * a validator of its own.
 *
 * Preconditions: each validator reports its failures as
 * SchemaViolationsException, RequiredMissingException or
 * TypeConstraintException; any other exception stops the run and
 * propagates as thrown.
 *
 * Thread-safety: immutable; as safe as the validators it holds.
 *
 * Side effects: those of its validators.
 *
 * Example:
 *
 *     $validator = new CompositeValidator(new SchemaValidator($providerSchema), new TlsPolicyValidator());
 *     $validator->validate($data); // one exception with the violations of both
 *
 * ```php
 * $validator = new \KaririCode\Configurator\Core\Validator\CompositeValidator(new \KaririCode\Configurator\Core\Validator\SchemaValidator(['port' => 'int']));
 * $validator->validate(['port' => 8080]);
 * ```
 *
 * References: SPEC-CONFIGURATOR §4, §7, ADR-011. ARFA 1.3 P5: every
 * violation reported in one pass.
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class CompositeValidator implements ConfigValidator
{
    /** @var array<array-key, ConfigValidator> In the order they run */
    private array $validators;

    public function __construct(ConfigValidator ...$validators)
    {
        $this->validators = $validators;
    }

    #[\Override]
    public function validate(#[\SensitiveParameter] array $data): void
    {
        $reports = [];

        foreach ($this->validators as $validator) {
            try {
                $validator->validate($data);
            } catch (SchemaViolationsException|RequiredMissingException|TypeConstraintException $exception) {
                $reports[] = $exception->violations;
            }
        }

        // One spread after the loop: spreading into the list on each failure would copy it every time (KC-PERF-007).
        $violations = array_merge(...$reports);

        if ($violations !== []) {
            throw SchemaViolationsException::collected($violations);
        }
    }
}
