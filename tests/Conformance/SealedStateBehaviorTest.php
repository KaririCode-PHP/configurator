<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Conformance;

use KaririCode\Configurator\Configuration;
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
}
