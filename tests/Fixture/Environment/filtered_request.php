<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Core\Environment;

/**
 * Stands in for ini_get() where filter.default rewrites the request: PHP sets
 * that option only in its configuration files, not while a test runs.
 */
function ini_get(string $option): string|false
{
    return $option === 'filter.default' ? 'string' : \ini_get($option);
}
