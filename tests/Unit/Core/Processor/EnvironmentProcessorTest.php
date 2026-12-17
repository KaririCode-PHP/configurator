<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Processor;

use KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver;
use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Core\Processor\EnvironmentProcessor;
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

    public function testSupportsStringWithDollarBrace(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertTrue($processor->supports('${DB_HOST}'));
        self::assertTrue($processor->supports('host: ${DB_HOST}'));
    }

    public function testDoesNotSupportNonStrings(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertFalse($processor->supports(42));
        self::assertFalse($processor->supports(true));
        self::assertFalse($processor->supports(null));
        self::assertFalse($processor->supports([]));
    }

    public function testDoesNotSupportStringWithoutPlaceholder(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertFalse($processor->supports('localhost'));
        self::assertFalse($processor->supports('$DB_HOST'));
        self::assertFalse($processor->supports('{DB_HOST}'));
    }

    // ── Simple interpolation ─────────────────────────────────────────────

    public function testResolvesSingleVariable(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('db.prod.example.com', $processor->process('${DB_HOST}'));
    }

    public function testResolvesMultipleVariablesInString(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame(
            'pgsql://db.prod.example.com:5432',
            $processor->process('pgsql://${DB_HOST}:${DB_PORT}'),
        );
    }

    public function testPreservesTextAroundVariable(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame(
            'host=db.prod.example.com;port=5432',
            $processor->process('host=${DB_HOST};port=${DB_PORT}'),
        );
    }

    // ── Default values ───────────────────────────────────────────────────

    public function testUsesDefaultWhenVariableUndefined(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('localhost', $processor->process('${UNDEFINED_VAR:localhost}'));
    }

    public function testBashStyleDefaultWithDash(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('fallback', $processor->process('${UNDEFINED_VAR:-fallback}'));
    }

    public function testDefinedVariableIgnoresDefault(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('db.prod.example.com', $processor->process('${DB_HOST:localhost}'));
    }

    public function testEmptyDefaultIsValid(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('', $processor->process('${MISSING:}'));
    }

    // ── Strict mode ──────────────────────────────────────────────────────

    public function testStrictModeThrowsOnUndefinedVariable(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: true);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('UNDEFINED_VAR');

        $processor->process('${UNDEFINED_VAR}');
    }

    public function testStrictModeAllowsDefaultValues(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: true);

        self::assertSame('fallback', $processor->process('${UNDEFINED_VAR:fallback}'));
    }

    public function testNonStrictReturnsEmptyForUndefined(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('', $processor->process('${UNDEFINED_VAR}'));
    }

    // ── Nested defaults ──────────────────────────────────────────────────

    public function testNestedDefaultFallback(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        // ${MISSING:${ALSO_MISSING:final_default}}
        self::assertSame(
            'final_default',
            $processor->process('${MISSING:${ALSO_MISSING:final_default}}'),
        );
    }

    public function testNestedDefaultResolvesFirstAvailable(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        // ${MISSING:${DB_HOST}} → resolves MISSING fails, then DB_HOST resolves
        self::assertSame(
            'db.prod.example.com',
            $processor->process('${MISSING:${DB_HOST}}'),
        );
    }

    public function testTripleNestedDefault(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        // ${A:${B:${C:deep}}} → all undefined → "deep"
        self::assertSame(
            'deep',
            $processor->process('${A:${B:${C:deep}}}'),
        );
    }

    public function testTripleNestedResolvesMiddle(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        // ${MISSING:${DB_HOST:${C:deep}}} → DB_HOST resolves
        self::assertSame(
            'db.prod.example.com',
            $processor->process('${MISSING:${DB_HOST:${C:deep}}}'),
        );
    }

    public function testNestedWithTextAround(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame(
            'host=fallback;port=5432',
            $processor->process('host=${MISSING:fallback};port=${DB_PORT}'),
        );
    }

    public function testNestedDefaultWithSurroundingText(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame(
            'prefix_final_default_suffix',
            $processor->process('prefix_${A:${B:final_default}}_suffix'),
        );
    }

    // ── Edge cases ───────────────────────────────────────────────────────

    public function testEmptyVariableReturnsEmptyString(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('', $processor->process('${EMPTY_VAR}'));
    }

    public function testNonStringInputPassesThrough(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame(42, $processor->process(42));
    }

    public function testDefaultsToSystemEnvironment(): void
    {
        // Constructor without resolver should create SystemEnvironmentResolver
        $processor = new EnvironmentProcessor(strict: false);

        // Should not throw — uses system resolver
        $result = $processor->process('${VERY_UNLIKELY_VAR_NAME_12345}');
        self::assertSame('', $result);
    }

    public function testAdjacentPlaceholders(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame(
            'db.prod.example.com5432',
            $processor->process('${DB_HOST}${DB_PORT}'),
        );
    }

    public function testUnbalancedBraceOutputsLiteral(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        // Unbalanced — no closing brace → literal output
        self::assertSame('${UNCLOSED', $processor->process('${UNCLOSED'));
    }

    public function testDollarSignWithoutBraceIsLiteral(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('price is $5', $processor->process('price is $5'));
    }

    public function testEmptyPlaceholderNonStrict(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        // ${} — empty name, resolver returns null
        self::assertSame('', $processor->process('${}'));
    }

    public function testResolvedValueContainingColon(): void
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

    public function testADollarOrAnOpenReferenceAtTheEndStaysLiteral(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('costs 5$', $processor->process('costs 5$'));
        self::assertSame('tail ${', $processor->process('tail ${'));
        self::assertSame('open ${DB_HOST', $processor->process('open ${DB_HOST'));
    }

    public function testAnEmptyNestedReferenceInADefaultResolvesLeniently(): void
    {
        $processor = new EnvironmentProcessor($this->resolver, strict: false);

        self::assertSame('[]', $processor->process('[${UNDEFINED_A:${}}]'));
        self::assertSame('db.prod.example.com:5432', $processor->process('${DB_HOST}:${DB_PORT}'));
    }

    public function testTheNameEndsAtTheFirstColon(): void
    {
        $processor = new EnvironmentProcessor($this->resolver);

        self::assertSame('a:b', $processor->process('${UNDEFINED_A:a:b}'));
        self::assertSame('-x', $processor->process('${UNDEFINED_A:--x}'));
    }

    public function testStrictModeIsTheDefault(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(2830);

        new EnvironmentProcessor($this->resolver)->process('${UNDEFINED_A}');
    }
}
