<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Contract;

use KaririCode\Configurator\Exception\TypeConstraintException;
use KaririCode\Configurator\Exception\RequiredMissingException;
use KaririCode\Configurator\Exception\SchemaViolationsException;

/**
 * Checks a configuration tree against the rules it must meet, before the
 * tree is sealed; the built-in SchemaValidator reads the schema format
 * of SPEC-CONFIGURATOR §4.
 *
 * Preconditions: validate() receives the tree after the value processors
 * ran, so interpolated and cast values are what is checked; it returns
 * nothing on success and throws SchemaViolationsException otherwise.
 *
 * Thread-safety: implementations are stateless or immutable.
 *
 * Side effects: none in SchemaValidator; an implementation must add
 * none.
 *
 * Example:
 *
 *     $validator = new SchemaValidator(['app.name' => 'string', 'app.port' => 'int']);
 *     $validator->validate(['app' => ['name' => 'demo', 'port' => 8080]]);
 *
 * ```php
 * function validatePort(\KaririCode\Configurator\Contract\ConfigValidator $validator): void {
 *     $validator->validate(['port' => 8080]);
 * }
 * validatePort(new \KaririCode\Configurator\Core\Validator\SchemaValidator(['port' => 'int']));
 * ```
 *
 * References: SPEC-CONFIGURATOR §4, ADR-011. ARFA 1.3 P5: every
 * violation reported in one pass.
 *
 * @since 4.2.0
 *
 * @api
 */
interface ConfigValidator
{
    /**
     * Validates configuration data against the registered schema.
     *
     * @param array<array-key, mixed> $data Configuration data to validate
     *
     * @throws SchemaViolationsException When one or more validation rules fail (CFG_2850)
     * @throws RequiredMissingException When a custom validator reports one missing key (CFG_2851)
     * @throws TypeConstraintException When a custom validator reports one broken type (CFG_2852)
     */
    public function validate(array $data): void;
}
