<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Environment;

use KaririCode\Configurator\Core\Environment\CompositeEnvironmentResolver;
use KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver;
use KaririCode\Configurator\Core\Environment\SystemEnvironmentResolver;
use KaririCode\Contract\Environment\EnvironmentResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EnvironmentResolverTest extends TestCase
{
    // ── InMemoryEnvironmentResolver ──────────────────────────────────────

    #[Test]
    public function inMemoryGetReturnsSetValue(): void
    {
        $resolver = new InMemoryEnvironmentResolver(['KEY' => 'value']);

        self::assertSame('value', $resolver->get('KEY'));
    }

    #[Test]
    public function inMemoryGetReturnsNullForMissing(): void
    {
        $resolver = new InMemoryEnvironmentResolver();

        self::assertNull($resolver->get('MISSING'));
    }

    #[Test]
    public function inMemoryHasReturnsCorrectly(): void
    {
        $resolver = new InMemoryEnvironmentResolver(['EXISTS' => 'yes']);

        self::assertTrue($resolver->has('EXISTS'));
        self::assertFalse($resolver->has('NOT_EXISTS'));
    }

    #[Test]
    public function inMemorySetAddsVariable(): void
    {
        $resolver = new InMemoryEnvironmentResolver();
        $resolver->set('NEW_KEY', 'new_value');

        self::assertSame('new_value', $resolver->get('NEW_KEY'));
    }

    #[Test]
    public function inMemoryRemoveDeletesVariable(): void
    {
        $resolver = new InMemoryEnvironmentResolver(['KEY' => 'value']);
        $resolver->remove('KEY');

        self::assertNull($resolver->get('KEY'));
        self::assertFalse($resolver->has('KEY'));
    }

    #[Test]
    public function inMemoryEmptyStringIsValid(): void
    {
        $resolver = new InMemoryEnvironmentResolver(['EMPTY' => '']);

        self::assertTrue($resolver->has('EMPTY'));
        self::assertSame('', $resolver->get('EMPTY'));
    }

    #[Test]
    public function inMemoryAllReturnsAllVariables(): void
    {
        $vars = ['A' => '1', 'B' => '2'];
        $resolver = new InMemoryEnvironmentResolver($vars);

        self::assertSame($vars, $resolver->all());
    }

    // ── SystemEnvironmentResolver ────────────────────────────────────────

    #[Test]
    public function systemResolverReadsFromEnvSuperglobal(): void
    {
        $_ENV['KCODE_TEST_VAR'] = 'from_env';
        $resolver = new SystemEnvironmentResolver();

        try {
            self::assertSame('from_env', $resolver->get('KCODE_TEST_VAR'));
            self::assertTrue($resolver->has('KCODE_TEST_VAR'));
        } finally {
            unset($_ENV['KCODE_TEST_VAR']);
        }
    }

    #[Test]
    public function systemResolverReadsFromServerSuperglobal(): void
    {
        $_SERVER['KCODE_SERVER_VAR'] = 'from_server';
        $resolver = new SystemEnvironmentResolver();

        try {
            self::assertSame('from_server', $resolver->get('KCODE_SERVER_VAR'));
        } finally {
            unset($_SERVER['KCODE_SERVER_VAR']);
        }
    }

    #[Test]
    public function systemResolverReturnsNullForMissing(): void
    {
        $resolver = new SystemEnvironmentResolver();

        self::assertNull($resolver->get('KCODE_VERY_UNLIKELY_VAR_12345'));
        self::assertFalse($resolver->has('KCODE_VERY_UNLIKELY_VAR_12345'));
    }

    #[Test]
    public function systemResolverPrioritizesEnvOverServer(): void
    {
        $_ENV['KCODE_PRIORITY_VAR'] = 'from_env';
        $_SERVER['KCODE_PRIORITY_VAR'] = 'from_server';
        $resolver = new SystemEnvironmentResolver();

        try {
            self::assertSame('from_env', $resolver->get('KCODE_PRIORITY_VAR'));
        } finally {
            unset($_ENV['KCODE_PRIORITY_VAR'], $_SERVER['KCODE_PRIORITY_VAR']);
        }
    }

    // ── CompositeEnvironmentResolver ─────────────────────────────────────

    #[Test]
    public function compositeResolvesFromFirstResolver(): void
    {
        $primary = new InMemoryEnvironmentResolver(['KEY' => 'primary']);
        $fallback = new InMemoryEnvironmentResolver(['KEY' => 'fallback']);

        $composite = new CompositeEnvironmentResolver($primary, $fallback);

        self::assertSame('primary', $composite->get('KEY'));
    }

    #[Test]
    public function compositeFallsBackToSecondResolver(): void
    {
        $primary = new InMemoryEnvironmentResolver([]);
        $fallback = new InMemoryEnvironmentResolver(['KEY' => 'fallback']);

        $composite = new CompositeEnvironmentResolver($primary, $fallback);

        self::assertSame('fallback', $composite->get('KEY'));
    }

    #[Test]
    public function compositeReturnsNullWhenNoneResolves(): void
    {
        $r1 = new InMemoryEnvironmentResolver([]);
        $r2 = new InMemoryEnvironmentResolver([]);

        $composite = new CompositeEnvironmentResolver($r1, $r2);

        self::assertNull($composite->get('MISSING'));
        self::assertFalse($composite->has('MISSING'));
    }

    #[Test]
    public function compositeHasChecksAllResolvers(): void
    {
        $primary = new InMemoryEnvironmentResolver([]);
        $fallback = new InMemoryEnvironmentResolver(['ONLY_IN_FALLBACK' => 'yes']);

        $composite = new CompositeEnvironmentResolver($primary, $fallback);

        self::assertTrue($composite->has('ONLY_IN_FALLBACK'));
    }

    #[Test]
    public function compositeThreeResolverChain(): void
    {
        $r1 = new InMemoryEnvironmentResolver(['A' => 'from_r1']);
        $r2 = new InMemoryEnvironmentResolver(['B' => 'from_r2']);
        $r3 = new InMemoryEnvironmentResolver(['C' => 'from_r3']);

        $composite = new CompositeEnvironmentResolver($r1, $r2, $r3);

        self::assertSame('from_r1', $composite->get('A'));
        self::assertSame('from_r2', $composite->get('B'));
        self::assertSame('from_r3', $composite->get('C'));
        self::assertNull($composite->get('D'));
    }

    #[Test]
    public function compositeWithNoResolvers(): void
    {
        $composite = new CompositeEnvironmentResolver();

        self::assertNull($composite->get('ANY'));
        self::assertFalse($composite->has('ANY'));
    }

    #[Test]
    public function systemResolverTurnsNumbersIntoStrings(): void
    {
        $int = 'KCODE_INT_' . bin2hex(random_bytes(4));
        $float = 'KCODE_FLOAT_' . bin2hex(random_bytes(4));
        $_SERVER[$int] = 42;
        $_SERVER[$float] = 1.5;

        try {
            $resolver = new SystemEnvironmentResolver();

            self::assertSame('42', $resolver->get($int));
            self::assertSame('1.5', $resolver->get($float));
        } finally {
            unset($_SERVER[$int], $_SERVER[$float]);
        }
    }
}
