<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Environment;

/**
 * Stands in for getenv() under PHP-FPM during a request with the headers
 * "KCode-Port: from_header", "KCode.Dot: from_header" and "KCode-Cut", whose
 * text goes on after a NUL byte. The call without a name lists all under the
 * names that $_ENV uses, the call with a name knows only the first, and the
 * local one answers with what the process itself holds.
 *
 * @return array<string, string>|string|false
 */
function getenv(?string $name = null, bool $local_only = false): array|string|false
{
    if ($name === null) {
        return ['HTTP_KCODE_PORT' => 'from_header', 'HTTP_KCODE_DOT' => 'from_header', 'HTTP_KCODE_CUT' => "from_header\0tail"] + \getenv();
    }

    return $name === 'HTTP_KCODE_PORT' && !$local_only ? 'from_header' : \getenv($name, true);
}
