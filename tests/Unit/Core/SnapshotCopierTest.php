<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core;

use DateTimeImmutable;
use KaririCode\Configurator\Core\SnapshotCopier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

/** What the copier shares and what it detaches, level by level (ADR-015). */
#[CoversClass(SnapshotCopier::class)]
final class SnapshotCopierTest extends TestCase
{
    #[Test]
    public function detachesARecordHeldByReference(): void
    {
        $record = new stdClass();
        $record->host = 'db.internal';
        $copier = new SnapshotCopier();

        $copy = $copier->copy(['database' => &$record]);
        $record->host = 'changed';
        $record = null;

        self::assertEquals(['database' => (object) ['host' => 'db.internal']], $copy);
        self::assertTrue($copier->hasMutableHandles);
    }

    #[Test]
    public function detachesAHandleAtEveryLevelAboveIt(): void
    {
        $date = new DateTimeImmutable('2026-12-22');
        $record = new stdClass();

        $copy = new SnapshotCopier()->copy(['app' => ['release' => ['at' => $date], 'owner' => ['record' => $record]]]);
        $handles = [];
        array_walk_recursive($copy, static function (mixed $handle) use (&$handles): void {
            $handles[] = $handle;
        });

        self::assertEquals([$date, $record], $handles);
        self::assertNotContains($date, $handles);
        self::assertNotContains($record, $handles);
    }

    #[Test]
    public function detachesAReferenceDeepInPlainArrays(): void
    {
        $port = 3306;
        $values = ['plain' => ['cache' => ['ttl' => 300]], 'database' => ['mysql' => ['port' => &$port]]];
        $copier = new SnapshotCopier();

        $copy = $copier->copy($values);
        $port = 5432;

        self::assertSame(['plain' => ['cache' => ['ttl' => 300]], 'database' => ['mysql' => ['port' => 3306]]], $copy);
        self::assertFalse($copier->hasMutableHandles, 'Plain arrays need no copy on read.');
    }
}
