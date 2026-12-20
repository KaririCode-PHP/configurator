<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Conformance;

use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\Contract\ConfigValidator;
use KaririCode\Configurator\Core\Processor\TypeCastProcessor;
use KaririCode\Contract\Configuration\ValueProcessor;
use KaririCode\Configurator\Core\Processor\ValueProcessorChain;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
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
}
