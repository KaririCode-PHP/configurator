<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Processor;

use KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver;
use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Core\Processor\EnvironmentProcessor;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EnvironmentProcessorTest extends TestCase
{
    private InMemoryEnvironmentResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new InMemoryEnvironmentResolver([
            'DB_HOST' => 'db.prod.example.com',
            'DB_PORT' => '5432',
            'DB_PASSWORD' => 's3cr3t',
            'APP_ENV' => 'production',
            'EMPTY_VAR' => '',
        ]);
    }

    // ── supports() ───────────────────────────────────────────────────────

    #[Test]
    public function supportsStringWithDollarBrace(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertTrue($processor->supports('${DB_HOST}'));
        self::assertTrue($processor->supports('host: ${DB_HOST}'));
    }

    #[Test]
    public function doesNotSupportNonStrings(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertFalse($processor->supports(42));
        self::assertFalse($processor->supports(true));
        self::assertFalse($processor->supports(null));
        self::assertFalse($processor->supports([]));
    }

    #[Test]
    public function doesNotSupportStringWithoutPlaceholder(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertFalse($processor->supports('localhost'));
        self::assertFalse($processor->supports('$DB_HOST'));
        self::assertFalse($processor->supports('{DB_HOST}'));
    }

    // ── Simple interpolation ─────────────────────────────────────────────

    #[Test]
    public function resolvesSingleVariable(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('db.prod.example.com', $processor->process('${DB_HOST}'));
    }

    #[Test]
    public function resolvesMultipleVariablesInString(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame(
            'pgsql://db.prod.example.com:5432',
            $processor->process('pgsql://${DB_HOST}:${DB_PORT}'),
        );
    }

    #[Test]
    public function preservesTextAroundVariable(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame(
            'host=db.prod.example.com;port=5432',
            $processor->process('host=${DB_HOST};port=${DB_PORT}'),
        );
    }

    // ── Default values ───────────────────────────────────────────────────

    #[Test]
    public function usesDefaultWhenVariableUndefined(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('localhost', $processor->process('${UNDEFINED_VAR:localhost}'));
    }

    #[Test]
    public function bashStyleDefaultWithDash(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('fallback', $processor->process('${UNDEFINED_VAR:-fallback}'));
    }

    #[Test]
    public function definedVariableIgnoresDefault(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('db.prod.example.com', $processor->process('${DB_HOST:localhost}'));
    }

    #[Test]
    public function emptyDefaultIsValid(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('', $processor->process('${MISSING:}'));
    }

    // ── Strict mode ──────────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function strictModeThrowsOnUndefinedVariable(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: true);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('UNDEFINED_VAR');

        $processor->process('${UNDEFINED_VAR}');
    }

    #[Test]
    public function strictModeAllowsDefaultValues(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: true);

        self::assertSame('fallback', $processor->process('${UNDEFINED_VAR:fallback}'));
    }

    #[Test]
    public function nonStrictReturnsEmptyForUndefined(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('', $processor->process('${UNDEFINED_VAR}'));
    }

    // ── Nested defaults ──────────────────────────────────────────────────

    #[Test]
    public function nestedDefaultFallback(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        // ${MISSING:${ALSO_MISSING:final_default}}
        self::assertSame(
            'final_default',
            $processor->process('${MISSING:${ALSO_MISSING:final_default}}'),
        );
    }

    #[Test]
    public function nestedDefaultResolvesFirstAvailable(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        // ${MISSING:${DB_HOST}} → resolves MISSING fails, then DB_HOST resolves
        self::assertSame(
            'db.prod.example.com',
            $processor->process('${MISSING:${DB_HOST}}'),
        );
    }

    #[Test]
    public function tripleNestedDefault(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        // ${A:${B:${C:deep}}} → all undefined → "deep"
        self::assertSame(
            'deep',
            $processor->process('${A:${B:${C:deep}}}'),
        );
    }

    #[Test]
    public function tripleNestedResolvesMiddle(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        // ${MISSING:${DB_HOST:${C:deep}}} → DB_HOST resolves
        self::assertSame(
            'db.prod.example.com',
            $processor->process('${MISSING:${DB_HOST:${C:deep}}}'),
        );
    }

    #[Test]
    public function nestedWithTextAround(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame(
            'host=fallback;port=5432',
            $processor->process('host=${MISSING:fallback};port=${DB_PORT}'),
        );
    }

    #[Test]
    public function nestedDefaultWithSurroundingText(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame(
            'prefix_final_default_suffix',
            $processor->process('prefix_${A:${B:final_default}}_suffix'),
        );
    }

    // ── Edge cases ───────────────────────────────────────────────────────

    #[Test]
    public function emptyVariableReturnsEmptyString(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('', $processor->process('${EMPTY_VAR}'));
    }

    #[Test]
    public function nonStringInputPassesThrough(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame(42, $processor->process(42));
    }

    #[Test]
    public function defaultsToSystemEnvironment(): void
    {
        // Constructor without resolver should create SystemEnvironmentResolver
        $processor = new EnvironmentProcessor(strict: false);

        // Should not throw — uses system resolver
        $result = $processor->process('${VERY_UNLIKELY_VAR_NAME_12345}');
        self::assertSame('', $result);
    }

    #[Test]
    public function adjacentPlaceholders(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame(
            'db.prod.example.com5432',
            $processor->process('${DB_HOST}${DB_PORT}'),
        );
    }

    #[Test]
    public function unbalancedBraceOutputsLiteral(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        // Unbalanced — no closing brace → literal output
        self::assertSame('${UNCLOSED', $processor->process('${UNCLOSED'));
    }

    #[Test]
    public function dollarSignWithoutBraceIsLiteral(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('price is $5', $processor->process('price is $5'));
    }

    #[Test]
    public function emptyPlaceholderNonStrict(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        // ${} — empty name, resolver returns null
        self::assertSame('', $processor->process('${}'));
    }

    #[Test]
    public function resolvedValueContainingColon(): void
    {
        $resolver = new InMemoryEnvironmentResolver([
            'DSN' => 'pgsql:host=localhost:5432',
        ]);
        $processor = new EnvironmentProcessor($resolver);

        self::assertSame(
            'pgsql:host=localhost:5432',
            $processor->process('${DSN}'),
        );
    }

    // ── Boundaries ───────────────────────────────────────────────────────

    #[Test]
    public function aDollarOrAnOpenReferenceAtTheEndStaysLiteral(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('costs 5$', $processor->process('costs 5$'));
        self::assertSame('tail ${', $processor->process('tail ${'));
        self::assertSame('open ${DB_HOST', $processor->process('open ${DB_HOST'));
    }

    #[Test]
    public function anEmptyNestedReferenceInADefaultResolvesLeniently(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('[]', $processor->process('[${UNDEFINED_A:${}}]'));
        self::assertSame('db.prod.example.com:5432', $processor->process('${DB_HOST}:${DB_PORT}'));
    }

    #[Test]
    public function aReferenceAfterAnUnclosedOneStillResolves(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('${A db.prod.example.com', $processor->process('${A ${DB_HOST}'));
        self::assertSame('${${5432${', $processor->process('${${${DB_PORT}${'));
    }

    #[Test]
    public function aBraceThatClosesNothingIsText(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('}a}5432}b', $processor->process('}a}${DB_PORT}}b'));
    }

    #[Test]
    public function textAfterANestedReferenceBelongsToTheDefault(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('[5432/x]5432', $processor->process('[${UNDEFINED_A:${UNDEFINED_B:${DB_PORT}}/x}]${DB_PORT}'));
    }

    #[Test]
    public function aValueThatHoldsAReferenceIsNotInterpolatedAgain(): void
    {
        $processor = new EnvironmentProcessor(new InMemoryEnvironmentResolver(['TEMPLATE' => '${SECRET}', 'SECRET' => 's3cr3t']));

        self::assertSame('<${SECRET}>', $processor->process('<${TEMPLATE}>'));
    }

    #[Test]
    public function theNameEndsAtTheFirstColon(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('a:b', $processor->process('${UNDEFINED_A:a:b}'));
        self::assertSame('-x', $processor->process('${UNDEFINED_A:--x}'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function strictModeIsTheDefault(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(2830);

        new EnvironmentProcessor($this->resolver)->process('${UNDEFINED_A}');
    }
}
