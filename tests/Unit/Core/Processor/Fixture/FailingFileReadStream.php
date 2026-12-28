<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Processor\Fixture;

/** A local stream fixture that reports a readable file and then refuses to open it. */
final class FailingFileReadStream
{
    public mixed $context = null;

    /** @return array<array-key, int>|false */
    public function url_stat(string $path, int $flags): array|false
    {
        return stat(__FILE__);
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return false;
    }
}
