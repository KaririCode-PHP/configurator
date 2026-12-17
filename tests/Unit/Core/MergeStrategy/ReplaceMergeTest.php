<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\MergeStrategy;

use KaririCode\Configurator\Core\MergeStrategy\ReplaceMerge;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReplaceMergeTest extends TestCase
{
    private ReplaceMerge $strategy;

    protected function setUp(): void
    {
        $this->strategy = new ReplaceMerge();
    }

    #[Test]
    public function replacesTopLevelKeys(): void
    {
        $result = $this->strategy->merge(
            ['a' => 1, 'b' => 2],
            ['b' => 3, 'c' => 4],
        );

        self::assertSame(['a' => 1, 'b' => 3, 'c' => 4], $result);
    }

    #[Test]
    public function replacesNestedArrayEntirely(): void
    {
        $result = $this->strategy->merge(
            ['db' => ['host' => 'localhost', 'port' => 5432]],
            ['db' => ['host' => 'prod.db.com']],
        );

        // port is lost — replace strategy does not descend
        self::assertSame(['host' => 'prod.db.com'], $result['db']);
    }

    #[Test]
    public function emptySourcePreservesBase(): void
    {
        $result = $this->strategy->merge(['a' => 1], []);
        self::assertSame(['a' => 1], $result);
    }
}
