<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Validator;

use KaririCode\Configurator\Exception\SchemaViolationsException;
use KaririCode\Configurator\Core\Validator\SchemaValidator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SchemaValidatorTest extends TestCase
{
    #[Test]
    public function passesValidData(): void
    {
        $validator = new SchemaValidator([
            'app.name' => 'string',
            'app.debug' => 'bool',
            'app.port' => 'int',
        ]);

        // Should not throw
        $validator->validate([
            'app' => ['name' => 'TestApp', 'debug' => true, 'port' => 8080],
        ]);

        $this->addToAssertionCount(1);
    }

    #[Test]
    #[Group('fail-closed')]
    public function failsOnMissingRequiredKey(): void
    {
        $validator = new SchemaValidator([
            'app.name' => 'string',
            'app.secret' => 'string',
        ]);

        $this->expectException(SchemaViolationsException::class);
        $this->expectExceptionCode(2850);

        $validator->validate([
            'app' => ['name' => 'TestApp'],
        ]);
    }

    #[Test]
    public function passesOptionalMissingKey(): void
    {
        $validator = new SchemaValidator([
            'app.name' => 'string',
            'app.description' => '?string',
        ]);

        $validator->validate([
            'app' => ['name' => 'TestApp'],
        ]);

        $this->addToAssertionCount(1);
    }

    #[Test]
    #[Group('fail-closed')]
    public function failsOnTypeMismatch(): void
    {
        $validator = new SchemaValidator([
            'app.port' => 'int',
        ]);

        $this->expectException(SchemaViolationsException::class);

        $validator->validate([
            'app' => ['port' => 'not-an-integer'],
        ]);
    }

    #[Test]
    public function validatesMultipleTypes(): void
    {
        $validator = new SchemaValidator([
            'name' => 'string',
            'count' => 'int',
            'rate' => 'float',
            'enabled' => 'bool',
            'items' => 'array',
        ]);

        $validator->validate([
            'name' => 'Test',
            'count' => 42,
            'rate' => 1.5,
            'enabled' => true,
            'items' => ['a', 'b'],
        ]);

        $this->addToAssertionCount(1);
    }

    #[Test]
    #[Group('fail-closed')]
    public function collectsMultipleViolations(): void
    {
        $validator = new SchemaValidator([
            'name' => 'string',
            'port' => 'int',
            'secret' => 'string',
        ]);

        try {
            $validator->validate([
                'name' => 123,
                'port' => 'text',
                // secret is missing
            ]);
            self::fail('Expected SchemaViolationsException');
        } catch (SchemaViolationsException $e) {
            $violations = $e->violations;
            self::assertCount(3, $violations);
        }
    }

    #[Test]
    public function supportsNumericType(): void
    {
        $validator = new SchemaValidator([
            'value' => 'numeric',
        ]);

        $validator->validate(['value' => '42.5']);
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function supportsScalarType(): void
    {
        $validator = new SchemaValidator([
            'a' => 'scalar',
            'b' => 'scalar',
            'c' => 'scalar',
        ]);

        $validator->validate(['a' => 'string', 'b' => 42, 'c' => true]);
        $this->addToAssertionCount(1);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aNullableTypeIsCheckedWithoutItsMarker(): void
    {
        try {
            new SchemaValidator(['app.port' => '?int'])->validate(['app' => ['port' => 'abc']]);
            self::fail('the type is wrong');
        } catch (SchemaViolationsException $exception) {
            self::assertSame(["Type mismatch at 'app.port': expected int, got string."], $exception->violations);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function everyViolationIsReportedAfterAnAbsentOptionalKey(): void
    {
        try {
            new SchemaValidator(['app.missing' => '?string', 'app.port' => 'int'])->validate(['app' => ['port' => 'abc']]);
            self::fail('the type is wrong');
        } catch (SchemaViolationsException $exception) {
            self::assertSame(["Type mismatch at 'app.port': expected int, got string."], $exception->violations);
        }
    }

    #[Test]
    public function aPresentNullKeySatisfiesARequiredEntry(): void
    {
        new SchemaValidator(['app.name' => 'string'])->validate(['app' => ['name' => null]]);

        $this->expectException(SchemaViolationsException::class);

        new SchemaValidator(['app.name.first' => 'string'])->validate(['app' => ['name' => 'scalar']]);
    }

    #[Test]
    public function typeAliasesAndClassNames(): void
    {
        new SchemaValidator([
            'a.int' => 'integer',
            'a.float' => 'double',
            'a.bool' => 'boolean',
            'a.clock' => \DateTimeInterface::class,
        ])->validate(['a' => ['int' => 1, 'float' => 1.5, 'bool' => true, 'clock' => new \DateTimeImmutable()]]);

        try {
            new SchemaValidator(['a.clock' => \DateTimeInterface::class])->validate(['a' => ['clock' => 'yesterday']]);
            self::fail('a string is not a DateTimeInterface');
        } catch (SchemaViolationsException $exception) {
            self::assertSame(["Type mismatch at 'a.clock': expected DateTimeInterface, got string."], $exception->violations);
        }
    }

    #[Test]
    public function aCompositeReportsEveryViolationOfEveryValidator(): void
    {
        $validator = new \KaririCode\Configurator\Core\Validator\CompositeValidator(
            new SchemaValidator(['a' => 'string', 'b' => 'string']),
            new SchemaValidator(['c' => 'int']),
        );

        try {
            $validator->validate([]);
            self::fail('three keys are missing');
        } catch (SchemaViolationsException $exception) {
            self::assertSame(["Missing required key: 'a'.", "Missing required key: 'b'.", "Missing required key: 'c'."], $exception->violations);
        }

        $validator->validate(['a' => 'x', 'b' => 'y', 'c' => 1]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCompositeAccumulatesTypedFailuresAndContinuesValidation(): void
    {
        $required = self::createStub(\KaririCode\Configurator\Contract\ConfigValidator::class);
        $requiredFailure = \KaririCode\Configurator\Exception\RequiredMissingException::atPath('host');
        $required->method('validate')->willThrowException($requiredFailure);
        $typed = self::createStub(\KaririCode\Configurator\Contract\ConfigValidator::class);
        $typeFailure = \KaririCode\Configurator\Exception\TypeConstraintException::atPath('port', 'int', 'string');
        $typed->method('validate')->willThrowException($typeFailure);
        $validator = new \KaririCode\Configurator\Core\Validator\CompositeValidator(
            $required,
            $typed,
            new SchemaValidator(['credentials' => 'array']),
        );

        try {
            $validator->validate([]);
            self::fail('the composite must reject all three violations');
        } catch (SchemaViolationsException $exception) {
            self::assertSame(
                [...$requiredFailure->violations, ...$typeFailure->violations, "Missing required key: 'credentials'."],
                $exception->violations,
            );
        }
    }
}
