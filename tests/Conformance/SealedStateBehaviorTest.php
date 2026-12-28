<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Conformance;

use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\Contract\ConfigValidator;
use KaririCode\Configurator\Core\Processor\TypeCastProcessor;
use KaririCode\Configurator\Core\Processor\ValueProcessorChain;
use KaririCode\Configurator\Core\Validator\SchemaValidator;
use KaririCode\Configurator\Exception\InvalidSnapshotException;
use KaririCode\Contract\Configuration\ValueProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SealedStateBehaviorTest extends TestCase
{
    #[Test]
    public function repeatedSealPreservesPublishedState(): void
    {
        $processor = $this->createMock(ValueProcessor::class);
        $processor->expects(self::once())->method('supports')->willReturn(true);
        $processor->expects(self::once())->method('process')->willReturn('processed');
        $chain = new ValueProcessorChain()->add($processor);
        $configuration = new Configuration(processorChain: $chain);
        $configuration->merge(['value' => 'raw'])->seal();
        self::assertSame('processed', $configuration->getString('value'));

        $configuration->seal();

        self::assertSame('processed', $configuration->getString('value'));
    }

    #[Test]
    public function sealedStateDoesNotExposeMutableInput(): void
    {
        $value = new \stdClass();
        $value->name = 'original';
        $configuration = new Configuration();
        $configuration->merge(['value' => $value])->seal();

        $value->name = 'changed';

        $published = $configuration->get('value');
        self::assertInstanceOf(\stdClass::class, $published);
        self::assertSame('original', $published->name);
    }

    #[Test]
    #[Group('fail-closed')]
    public function failedSealPreservesUnpublishedState(): void
    {
        $validator = $this->createMock(ConfigValidator::class);
        $validator->expects(self::once())->method('validate')->willThrowException(new \RuntimeException('fixture rejection'));
        $chain = new ValueProcessorChain()->add(new TypeCastProcessor());
        $configuration = new Configuration(validator: $validator, processorChain: $chain);
        $configuration->merge(['value' => 'int:42']);

        try {
            $configuration->seal();
            self::fail('Expected validation failure');
        } catch (\RuntimeException $exception) {
            self::assertSame('fixture rejection', $exception->getMessage());
        }

        self::assertSame('int:42', $configuration->get('value'));
    }

    #[Test]
    public function sealedStateDoesNotExposeNestedMutableOutput(): void
    {
        $child = new \stdClass();
        $child->name = 'original';
        $configuration = new Configuration();
        $configuration->merge(['nested' => ['child' => $child]])->seal();

        $published = $configuration->get('nested.child');
        self::assertInstanceOf(\stdClass::class, $published);
        $published->name = 'changed';

        $again = $configuration->get('nested.child');
        self::assertInstanceOf(\stdClass::class, $again);
        self::assertSame('original', $again->name);
    }

    #[Test]
    public function sealedStateDoesNotRetainScalarReferences(): void
    {
        $value = 'original';
        $configuration = new Configuration();
        $configuration->merge(['nested' => ['value' => &$value]])->seal();
        $value = 'changed';

        self::assertSame('original', $configuration->getString('nested.value'));
    }

    #[Test]
    public function aliasedSiblingArraysAreNotCyclesAndKeepKeyTypes(): void
    {
        $shared = [7 => 'numeric-key', 'null' => null];
        $configuration = new Configuration()->merge(['left' => &$shared, 'right' => &$shared])->seal();
        $shared[7] = 'external edit';

        $all = $configuration->all();
        self::assertIsArray($all['left']);
        $all['left'][7] = 'returned edit';

        self::assertSame([7 => 'numeric-key', 'null' => null], $configuration->getArray('left'));
        self::assertSame([7 => 'numeric-key', 'null' => null], $configuration->getArray('right'));
        self::assertSame('default', $configuration->get('left.null', 'default'));
    }

    #[Test]
    public function recordHandlesAreDetachedInEveryGetter(): void
    {
        $child = (object) ['name' => 'original'];
        $configuration = new Configuration()->merge(['nested' => ['record' => (object) ['child' => $child]]])->seal();

        $array = $configuration->getArray('nested');
        self::childRecord($array)->name = 'from getArray';
        $all = $configuration->all();
        self::assertIsArray($all['nested']);
        self::childRecord($all['nested'])->name = 'from all';
        $untyped = $configuration->get('nested');
        self::assertIsArray($untyped);
        self::childRecord($untyped)->name = 'from get';
        $child->name = 'external alias';

        $read = $configuration->get('nested.record');
        self::assertInstanceOf(\stdClass::class, $read);
        self::assertInstanceOf(\stdClass::class, $read->child);
        self::assertSame('original', $read->child->name);
    }

    #[Test]
    #[Group('fail-closed')]
    public function arrayCyclesFailBeforeProcessorsAndDoNotSeal(): void
    {
        $cycle = [];
        $cycle['loop'] = &$cycle;
        $processor = $this->createMock(ValueProcessor::class);
        $processor->expects(self::never())->method('process');
        $configuration = new Configuration(processorChain: new ValueProcessorChain()->add($processor))
            ->merge(['cycle' => $cycle, 'marker' => 'before']);

        try {
            $configuration->seal();
            self::fail('Expected array cycle rejection');
        } catch (InvalidSnapshotException $exception) {
            self::assertSame(2802, $exception->getCode());
            self::assertStringContainsString('circular reference', $exception->getMessage());
        }

        self::assertSame('before', $configuration->getString('marker'));
        $configuration->merge(['marker' => 'still mutable']);
        self::assertSame('still mutable', $configuration->getString('marker'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function mixedObjectAndArrayCyclesAreRejected(): void
    {
        $record = new \stdClass();
        $record->children = [$record];

        $this->expectException(InvalidSnapshotException::class);
        $this->expectExceptionMessage('circular reference');
        new Configuration()->merge(['root' => $record])->seal();
    }

    #[Test]
    public function aTreeAtTheDepthLimitIsSealed(): void
    {
        $value = self::treeOfDepth(64);

        self::assertSame($value, new Configuration()->merge($value)->seal()->all());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTreePastTheDepthLimitIsRefused(): void
    {
        $this->expectException(InvalidSnapshotException::class);
        $this->expectExceptionMessage('maximum container depth');
        new Configuration()->merge(self::treeOfDepth(65))->seal();
    }

    /** @return iterable<string, array{\Closure(): mixed}> */
    public static function valuesWithoutADefinedCopy(): iterable
    {
        yield 'mutable date' => [static fn(): \DateTime => new \DateTime()];
        yield 'closure' => [static fn(): \Closure => static fn(): int => 1];
        yield 'service' => [static fn(): Configuration => new Configuration()];
        yield 'subclass of stdClass' => [static fn(): \stdClass => new class extends \stdClass {}];
        yield 'subclass of DateTimeImmutable' => [static fn(): \DateTimeImmutable => new class extends \DateTimeImmutable {}];
        yield 'resource' => [static fn(): mixed => \STDERR];
    }

    /** @param \Closure(): mixed $value */
    #[Test]
    #[DataProvider('valuesWithoutADefinedCopy')]
    #[Group('fail-closed')]
    public function unsupportedRuntimeValuesDoNotBecomePublishedValues(\Closure $value): void
    {
        $this->expectException(InvalidSnapshotException::class);
        $this->expectExceptionMessage('unsupported value');
        new Configuration()->merge(['value' => $value()])->seal();
    }

    #[Test]
    public function processorResultsAndValidatorArgumentsHaveNoPersistentAliases(): void
    {
        $record = (object) ['name' => 'original'];
        $processor = $this->createMock(ValueProcessor::class);
        $processor->expects(self::once())->method('supports')->with('input')->willReturn(true);
        $processor->expects(self::once())->method('process')->with('input')->willReturn($record);
        $validator = $this->createMock(ConfigValidator::class);
        $validator->expects(self::once())->method('validate')->willReturnCallback(
            static function (array $candidate): void {
                self::assertInstanceOf(\stdClass::class, $candidate['value']);
                $candidate['value']->name = 'validator edit';
            },
        );
        $configuration = new Configuration(validator: $validator, processorChain: new ValueProcessorChain()->add($processor));
        $configuration->merge(['value' => 'input'])->seal();
        $record->name = 'processor edit';

        $published = $configuration->get('value');
        self::assertInstanceOf(\stdClass::class, $published);
        self::assertSame('original', $published->name);
    }

    #[Test]
    #[Group('fail-closed')]
    public function unsupportedProcessorOutputLeavesRawConfigurationUnchanged(): void
    {
        $processor = $this->createMock(ValueProcessor::class);
        $processor->method('supports')->willReturn(true);
        $processor->method('process')->willReturn(static fn(): string => 'not a sealed value');
        $configuration = new Configuration(processorChain: new ValueProcessorChain()->add($processor))->merge(['value' => 'raw']);

        try {
            $configuration->seal();
            self::fail('Expected unsupported output rejection');
        } catch (InvalidSnapshotException $exception) {
            self::assertSame(2802, $exception->getCode());
        }

        self::assertSame('raw', $configuration->getString('value'));
    }

    #[Test]
    public function schemaStillChecksProcessedValuesAndSupportedClassTypes(): void
    {
        $date = new \DateTimeImmutable('2026-12-20T20:00:00-03:00');
        $configuration = new Configuration(
            validator: new SchemaValidator(['port' => 'int', 'date' => \DateTimeInterface::class]),
            processorChain: new ValueProcessorChain()->add(new TypeCastProcessor()),
        );
        $configuration->merge(['port' => 'int:42', 'date' => $date])->seal();

        self::assertSame(42, $configuration->getInt('port'));
        $published = $configuration->get('date');
        self::assertInstanceOf(\DateTimeImmutable::class, $published);
        self::assertEquals($date, $published);
        self::assertNotSame($date, $published);
        self::assertNotSame($published, $configuration->get('date'));
    }

    /** @return array<array-key, mixed> */
    private static function treeOfDepth(int $containers): array
    {
        $tree = ['value' => true];
        for ($depth = 1; $depth < $containers; ++$depth) {
            $tree = ['next' => $tree];
        }

        return $tree;
    }

    /** @param array<array-key, mixed> $array */
    private static function childRecord(array $array): \stdClass
    {
        $record = $array['record'];
        self::assertInstanceOf(\stdClass::class, $record);

        $child = $record->child;
        self::assertInstanceOf(\stdClass::class, $child);

        return $child;
    }
    #[Test]
    #[Group('fail-closed')]
    public function sharedAcyclicTreeCannotExhaustSnapshotResources(): void
    {
        $tree = ['leaf' => true];
        for ($i = 0; $i < 20; ++$i) {
            $tree = ['left' => $tree, 'right' => $tree];
        }

        $configuration = new Configuration()->merge(['tree' => $tree]);
        $this->expectException(InvalidSnapshotException::class);
        $this->expectExceptionMessage('maximum node budget');
        $configuration->seal();
    }
    #[Test]
    public function suspendedSealRejectsConcurrentWritesAndReentrantSeal(): void
    {
        $validator = $this->createMock(ConfigValidator::class);
        $validator->expects(self::once())->method('validate')->willReturnCallback(
            static function (array $candidate): void {
                \Fiber::suspend();
            },
        );
        $configuration = new Configuration(validator: $validator)->merge(['value' => 'original']);
        $fiber = new \Fiber(static function () use ($configuration): void {
            $configuration->seal();
        });
        $fiber->start();

        try {
            foreach ([
                static fn() => $configuration->merge(['value' => 'changed']),
                static fn() => $configuration->seal(),
            ] as $operation) {
                try {
                    $operation();
                    self::fail('Expected busy configuration rejection');
                } catch (\KaririCode\Configurator\Exception\ImmutableViolationException $exception) {
                    self::assertSame(2801, $exception->getCode());
                }
            }
        } finally {
            $fiber->resume();
        }

        self::assertTrue($fiber->isTerminated());
        self::assertSame('original', $configuration->getString('value'));
    }
    #[Test]
    public function generatedSnapshotsPreserveValuesAcrossMutationSequences(): void
    {
        for ($seed = 1; $seed <= 64; ++$seed) {
            $value = 'value-' . $seed;
            $record = (object) ['name' => $value];
            $tree = ['scalar' => &$value, 'record' => $record];
            for ($depth = 0; $depth < $seed % 12; ++$depth) {
                $tree = ['next' => $tree];
            }

            $configuration = new Configuration()->merge(['tree' => $tree])->seal();
            $path = 'tree.' . str_repeat('next.', $seed % 12);
            $expected = 'value-' . $seed;
            $value = 'external';
            $record->name = 'external';
            for ($step = 0; $step < 4; ++$step) {
                $configuration->seal();
                $read = $configuration->get($path . 'record');
                self::assertInstanceOf(\stdClass::class, $read);
                self::assertSame($expected, $read->name);
                self::assertSame($expected, $configuration->getString($path . 'scalar'));
                $read->name = 'returned-' . $step;
            }
        }
    }

    #[Test]
    public function failedLoadReleasesLifecycleGuard(): void
    {
        $loader = $this->createMock(\KaririCode\Configurator\Contract\Loader::class);
        $loader->expects(self::once())->method('load')->willThrowException(new \RuntimeException('load failed'));
        $configuration = new Configuration()->registerLoader($loader, 'fixture');
        try {
            $configuration->load('test.fixture');
            self::fail('Expected loader failure');
        } catch (\RuntimeException $exception) {
            self::assertSame('load failed', $exception->getMessage());
        }

        $configuration->merge(['recovered' => true])->seal();
        self::assertTrue($configuration->getBool('recovered'));
    }

    #[Test]
    public function failedMergeReleasesLifecycleGuard(): void
    {
        $strategy = $this->createMock(\KaririCode\Configurator\Contract\MergeStrategy::class);
        $strategy->expects(self::exactly(2))->method('merge')->willReturnCallback(
            static function (array $base, array $incoming): array {
                if (isset($incoming['fail'])) {
                    throw new \RuntimeException('merge failed');
                }

                return array_replace($base, $incoming);
            },
        );
        $configuration = new Configuration(mergeStrategy: $strategy);
        try {
            $configuration->merge(['fail' => true]);
            self::fail('Expected merge failure');
        } catch (\RuntimeException $exception) {
            self::assertSame('merge failed', $exception->getMessage());
        }

        $configuration->merge(['recovered' => true])->seal();
        self::assertTrue($configuration->getBool('recovered'));
        self::assertFalse($configuration->has('fail'));
    }

    #[Test]
    public function aTreeAtTheNodeBudgetIsSealed(): void
    {
        $configuration = new Configuration()->merge(array_fill(0, 100_000, true))->seal();
        self::assertSame(100_000, $configuration->count);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTreePastTheNodeBudgetIsRefused(): void
    {
        $this->expectException(InvalidSnapshotException::class);
        $this->expectExceptionMessage('maximum node budget');
        new Configuration()->merge(array_fill(0, 100_001, true))->seal();
    }

    #[Test]
    public function snapshotPreservesAppendCursorAndDetachesReferences(): void
    {
        $external = 'original';
        $array = [0 => &$external, 9 => 'removed'];
        unset($array[9]);

        $snapshot = new \KaririCode\Configurator\Core\SnapshotCopier()->copy(['nested' => $array]);
        $external = 'changed';
        self::assertIsArray($snapshot['nested']);
        $snapshot['nested'][] = 'appended';

        self::assertSame([0 => 'original', 10 => 'appended'], $snapshot['nested']);
    }
}
