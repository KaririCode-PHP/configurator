<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Environment;

use KaririCode\Configurator\Core\Environment\CompositeEnvironmentResolver;
use KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver;
use KaririCode\Configurator\Core\Environment\SystemEnvironmentResolver;
use KaririCode\Contract\Environment\EnvironmentResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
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

    #[Test]
    #[Group('fail-closed')]
    public function aRequestHeaderIsNotAnEnvironmentVariable(): void
    {
        $_SERVER['HTTP_KCODE_PORT'] = 'from_header';
        $resolver = new SystemEnvironmentResolver();

        try {
            self::assertNull($resolver->get('HTTP_KCODE_PORT'));
            self::assertFalse($resolver->has('HTTP_KCODE_PORT'));

            putenv('HTTP_KCODE_PORT=from_process');

            self::assertSame('from_process', $resolver->get('HTTP_KCODE_PORT'));
        } finally {
            putenv('HTTP_KCODE_PORT');
            unset($_SERVER['HTTP_KCODE_PORT']);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    public function aRequestHeaderInTheEnvSuperglobalIsRefused(): void
    {
        // PHP-FPM with "E" in variables_order, PHP's default without a php.ini.
        require __DIR__ . '/../../../Fixture/Environment/request_header.php';
        $_ENV['HTTP_KCODE_PORT'] = 'from_header';
        $resolver = new SystemEnvironmentResolver();

        self::assertNull($resolver->get('HTTP_KCODE_PORT'));

        putenv('HTTP_KCODE_PORT=from_process');

        self::assertSame('from_process', $resolver->get('HTTP_KCODE_PORT'));
    }

    #[Test]
    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    public function aRequestHeaderWithADotInItsNameIsRefused(): void
    {
        // PHP writes the dot as "_" in $_ENV, and getenv() with a name does not find it.
        require __DIR__ . '/../../../Fixture/Environment/request_header.php';
        $_ENV['HTTP_KCODE_DOT'] = 'from_header';

        self::assertNull(new SystemEnvironmentResolver()->get('HTTP_KCODE_DOT'));
    }

    #[Test]
    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    public function aRequestHeaderCutInTheEnvSuperglobalIsRefused(): void
    {
        // $_ENV ends at the NUL byte, and getenv() without a name does not.
        require __DIR__ . '/../../../Fixture/Environment/request_header.php';
        $_ENV['HTTP_KCODE_CUT'] = 'from_header';

        self::assertNull(new SystemEnvironmentResolver()->get('HTTP_KCODE_CUT'));
    }

    #[Test]
    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    public function aRequestHeaderThatAFilterMayHaveChangedIsRefused(): void
    {
        require __DIR__ . '/../../../Fixture/Environment/request_header.php';
        require __DIR__ . '/../../../Fixture/Environment/filtered_request.php';
        $_ENV['HTTP_KCODE_PORT'] = 'header as the filter left it';
        $_ENV['HTTP_KCODE_ALONE'] = 'from_loader';
        $resolver = new SystemEnvironmentResolver();

        self::assertNull($resolver->get('HTTP_KCODE_PORT'));
        self::assertSame('from_loader', $resolver->get('HTTP_KCODE_ALONE'));

        putenv('HTTP_KCODE_PORT=from_process');

        self::assertSame('from_process', $resolver->get('HTTP_KCODE_PORT'));
    }

    #[Test]
    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    public function aRequestHeaderDoesNotHideTheValueOfALoader(): void
    {
        require __DIR__ . '/../../../Fixture/Environment/request_header.php';
        $_ENV['HTTP_KCODE_PORT'] = 'from_loader';
        $_ENV['HTTP_KCODE_DOT'] = 'from_loader';
        $resolver = new SystemEnvironmentResolver();

        self::assertSame('from_loader', $resolver->get('HTTP_KCODE_PORT'));
        self::assertSame('from_loader', $resolver->get('HTTP_KCODE_DOT'));
    }

    #[Test]
    #[RunInSeparateProcess]
    public function aLoaderThatAlsoWritesTheProcessWinsOverTheSameHeader(): void
    {
        require __DIR__ . '/../../../Fixture/Environment/request_header.php';
        putenv('HTTP_KCODE_PORT=from_header');
        $_ENV['HTTP_KCODE_PORT'] = 'from_header';

        self::assertSame('from_header', new SystemEnvironmentResolver()->get('HTTP_KCODE_PORT'));
    }

    #[Test]
    public function aLoaderMayStillDefineAnHttpNameInTheEnvSuperglobal(): void
    {
        $_ENV['HTTP_KCODE_PORT'] = 'from_loader';
        $_SERVER['HTTP_KCODE_PORT'] = 'from_loader';

        try {
            self::assertSame('from_loader', new SystemEnvironmentResolver()->get('HTTP_KCODE_PORT'));
        } finally {
            unset($_ENV['HTTP_KCODE_PORT'], $_SERVER['HTTP_KCODE_PORT']);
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

    /** @return iterable<string, array{string}> */
    public static function partsOfARequest(): iterable
    {
        foreach (['CONTENT_TYPE', 'QUERY_STRING', 'PATH_INFO', 'PHP_AUTH_USER', 'REQUEST_URI', 'SERVER_NAME'] as $name) {
            yield $name => [$name];
        }
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('partsOfARequest')]
    public function aPartOfTheRequestIsNoEnvironmentVariable(string $name): void
    {
        $resolver = new SystemEnvironmentResolver();
        $before = $_SERVER;
        $_SERVER[$name] = 'from_the_client';

        try {
            self::assertNull($resolver->get($name));
            self::assertFalse($resolver->has($name));

            putenv($name . '=from_process');

            self::assertSame('from_process', $resolver->get($name));
        } finally {
            putenv($name);
            $_SERVER = $before;
        }
    }
}
