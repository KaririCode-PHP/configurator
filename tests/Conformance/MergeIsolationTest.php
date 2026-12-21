<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Conformance;

use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\Contract\MergeStrategy;
use KaririCode\Configurator\Exception\ImmutableViolationException;
use KaririCode\Configurator\Exception\InvalidSnapshotException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * P0.03: a custom merge strategy works on snapshots. Whatever it does to its
 * arguments before it throws, while the Fiber that runs it is suspended, or
 * to the array it returned, the published tree and the caller's input stay
 * as they were.
 */
final class MergeIsolationTest extends TestCase
{
    #[Test]
    public function aStrategyThatMutatesThenThrowsLeavesTheTreeAndTheInputIntact(): void
    {
        $strategy = $this->createMock(MergeStrategy::class);
        $strategy->method('merge')->willReturnCallback(static function (array $base, array $incoming): array {
            if (!isset($incoming['fail'])) {
                return array_replace($base, $incoming);
            }

            $database = $base['db'];
            $flag = $incoming['fail'];
            self::assertInstanceOf(\stdClass::class, $database);
            self::assertInstanceOf(\stdClass::class, $flag);
            $database->host = 'tampered';
            $flag->seen = true;

            throw new \RuntimeException('merge failed');
        });
        $configuration = new Configuration(mergeStrategy: $strategy);
        $configuration->merge(['db' => (object) ['host' => 'primary']]);
        $input = ['fail' => (object) ['seen' => false]];

        try {
            $configuration->merge($input);
            self::fail('Expected merge failure');
        } catch (\RuntimeException) {
        }

        self::assertEquals((object) ['host' => 'primary'], $configuration->get('db'));
        self::assertFalse($input['fail']->seen);

        $configuration->merge(['after' => 1]);
        self::assertSame(1, $configuration->get('after'));
    }

    #[Test]
    public function aStrategyCannotReachTheTreeThroughTheArrayItReturned(): void
    {
        $kept = (object) ['level' => 'info'];
        $strategy = $this->createMock(MergeStrategy::class);
        $strategy->method('merge')->willReturn(['log' => $kept]);
        $configuration = new Configuration(mergeStrategy: $strategy);

        $configuration->merge([]);
        $kept->level = 'debug';

        self::assertEquals((object) ['level' => 'info'], $configuration->get('log'));
    }

    #[Test]
    public function whileAStrategyIsSuspendedTheTreeStaysPublishedAndClosedToWrites(): void
    {
        $strategy = $this->createMock(MergeStrategy::class);
        $strategy->method('merge')->willReturnCallback(static function (array $base, array $incoming): array {
            if (\Fiber::getCurrent() !== null) {
                \Fiber::suspend();
            }

            return array_replace($base, $incoming);
        });
        $configuration = new Configuration(mergeStrategy: $strategy);
        $configuration->merge(['db' => (object) ['host' => 'primary']]);
        $input = ['db' => (object) ['host' => 'replica']];
        $fiber = new \Fiber(static function () use ($configuration, $input): void {
            $configuration->merge($input);
        });

        $fiber->start();

        self::assertEquals((object) ['host' => 'primary'], $configuration->get('db'));

        try {
            $configuration->merge(['other' => 1]);
            self::fail('Expected the write to be refused while the merge is suspended');
        } catch (ImmutableViolationException) {
        }

        $input['db']->host = 'tampered';
        $fiber->resume();

        self::assertTrue($fiber->isTerminated());
        self::assertEquals((object) ['host' => 'replica'], $configuration->get('db'));
    }

    #[Test]
    public function aValueTheSnapshotCannotCopyIsRefusedBeforeTheStrategyRuns(): void
    {
        $strategy = $this->createMock(MergeStrategy::class);
        $strategy->expects(self::never())->method('merge');
        $configuration = new Configuration(mergeStrategy: $strategy);

        $this->expectException(InvalidSnapshotException::class);

        $configuration->merge(['clock' => new \DateTime()]);
    }
}
