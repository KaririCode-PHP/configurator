<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Conformance;

use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\Core\Processor\TypeCastProcessor;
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
        $chain = new ValueProcessorChain()->add(new TypeCastProcessor());
        $configuration = new Configuration(processorChain: $chain);
        $configuration->merge(['value' => 'trim:upper:abc'])->seal();
        self::assertSame('upper:abc', $configuration->getString('value'));

        $configuration->seal();

        self::assertSame('upper:abc', $configuration->getString('value'));
    }

    #[Test]
    public function sealedStateDoesNotExposeMutableInput(): void
    {
        $value = new \stdClass();
        $value->name = 'original';
        $configuration = new Configuration();
        $configuration->merge(['value' => $value])->seal();

        $value->name = 'changed';

        self::assertSame('original', $configuration->all()['value']->name);
    }
}
