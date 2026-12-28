<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Environment;

use KaririCode\Contract\Environment\EnvironmentResolver;

/**
 * Resolves environment variables from the process: `$_ENV`, then
 * `$_SERVER`, then getenv(), the order phpdotenv and Symfony Dotenv use,
 * so values set by Docker, Kubernetes, systemd or a .env loader are all
 * found.
 *
 * A name that starts with `HTTP_` is also the name PHP gives a request
 * header, so such a name never comes from `$_SERVER`, and never from a
 * header that the web server put in `$_ENV`: a client cannot set it.
 * Under plain CGI (not FastCGI) the headers are the process environment,
 * and there no `HTTP_` name is safe.
 *
 * It is the default resolver of `${VAR}` interpolation. Entries that are
 * not scalars (`$_SERVER['argv']`) are not environment values and
 * resolve to null.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; reads the process environment on every call
 * and caches nothing.
 *
 * Side effects: none; it never writes the environment.
 *
 * Example:
 *
 *     $home = new SystemEnvironmentResolver()->get('HOME');
 *
 * ```php
 * $name = 'KC_EXAMPLE_PORT_' . bin2hex(random_bytes(6));
 * putenv($name . '=8080');
 * try {
 *     assert((new \KaririCode\Configurator\Core\Environment\SystemEnvironmentResolver())->get($name) === '8080');
 * } finally {
 *     putenv($name);
 * }
 * ```
 *
 * References: ADR-004; kariricode/contract
 * `Environment\EnvironmentResolver`.
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class SystemEnvironmentResolver implements EnvironmentResolver
{
    #[\Override]
    public function get(string $name): ?string
    {
        if (str_starts_with($name, 'HTTP_')) {
            return $this->outsideTheRequest($name);
        }

        $value = $this->scalarToString($_ENV[$name] ?? null)
            ?? $this->scalarToString($_SERVER[$name] ?? null)
            ?? getenv($name);

        return $value !== false ? $value : null;
    }

    #[\Override]
    public function has(string $name): bool
    {
        return $this->get($name) !== null;
    }

    /**
     * The value of an HTTP_* name that no request header supplied. PHP-FPM
     * copies the headers into $_ENV when variables_order has an "E"; only the
     * local form of getenv() reads the process alone. getenv() without a name
     * lists the headers under the names $_ENV uses ("." as "_"), but whole:
     * in $_ENV a header ends at a NUL byte and has passed filter.default. An
     * entry equal to the header is refused, whoever wrote it, and so is every
     * entry beside a header that a filter may have changed. Any other entry is
     * what a .env loader wrote.
     */
    private function outsideTheRequest(string $name): ?string
    {
        $own = getenv($name, true);
        $received = getenv()[$name] ?? false;
        $value = $this->scalarToString($_ENV[$name] ?? null);

        if (is_string($received) && $received !== $own) {
            $filtered = !in_array(needle: ini_get('filter.default'), haystack: [false, '', 'unsafe_raw'], strict: true);
            $value = $filtered || $value === explode("\0", $received)[0] ? null : $value;
        }

        return $value ?? ($own !== false ? $own : null);
    }

    /**
     * Superglobals also hold non-scalar entries ($_SERVER['argv'] is an
     * array); only scalars are environment values. Casting an array
     * would yield "Array" and emit a warning.
     */
    private function scalarToString(mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }
}
