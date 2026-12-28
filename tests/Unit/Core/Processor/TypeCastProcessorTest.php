<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Processor;

use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Core\Processor\TypeCastProcessor;
use KaririCode\Configurator\Exception\TypeCastFailedException;
use KaririCode\Configurator\Tests\Unit\Core\Processor\Fixture\FailingFileReadStream;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TypeCastProcessorTest extends TestCase
{
    private TypeCastProcessor $processor;

    protected function setUp(): void
    {
        $this->processor = new TypeCastProcessor();
    }

    // ── supports() ───────────────────────────────────────────────────────

    #[Test]
    public function supportsKnownPrefixes(): void
    {
        self::assertTrue($this->processor->supports('int:8080'));
        self::assertTrue($this->processor->supports('float:3.14'));
        self::assertTrue($this->processor->supports('bool:true'));
        self::assertTrue($this->processor->supports('json:{"a":1}'));
        self::assertTrue($this->processor->supports('csv:a,b,c'));
        self::assertTrue($this->processor->supports('base64:dGVzdA=='));
        self::assertTrue($this->processor->supports('trim:  hello  '));
        self::assertTrue($this->processor->supports('lower:HELLO'));
        self::assertTrue($this->processor->supports('upper:hello'));
    }

    #[Test]
    public function doesNotSupportUnknownPrefixes(): void
    {
        self::assertFalse($this->processor->supports('unknown:value'));
        self::assertFalse($this->processor->supports('localhost:3306'));
        self::assertFalse($this->processor->supports('no_colon'));
    }

    #[Test]
    public function doesNotSupportNonStrings(): void
    {
        self::assertFalse($this->processor->supports(42));
        self::assertFalse($this->processor->supports(null));
    }

    // ── int ──────────────────────────────────────────────────────────────

    #[Test]
    public function castsToInt(): void
    {
        self::assertSame(8080, $this->processor->process('int:8080'));
        self::assertSame(0, $this->processor->process('int:0'));
        self::assertSame(-1, $this->processor->process('int:-1'));
        self::assertSame(42, $this->processor->process('int:+42'));
        self::assertSame(PHP_INT_MAX, $this->processor->process('int:' . PHP_INT_MAX));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNumbers(): iterable
    {
        yield 'int of text' => ['int:abc'];
        yield 'int of nothing' => ['int:'];
        yield 'int with trailing text' => ['int:8080x'];
        yield 'int of a fraction' => ['int:1.5'];
        yield 'int beyond 64 bits' => ['int:9223372036854775808'];
        yield 'float of text' => ['float:abc'];
        yield 'float of nothing' => ['float:'];
        yield 'float with a comma' => ['float:1,5'];
    }

    /** Spec V4.3.3 §8.3: a cast that does not apply fails instead of becoming 0. */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidNumbers')]
    #[Test]
    #[Group('fail-closed')]
    public function numericCastsRejectWhatIsNotANumber(string $value): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(2831);

        $this->processor->process($value);
    }

    #[Test]
    public function aPrefixMustHaveAName(): void
    {
        $this->processor->registerCaster('', static fn(string $v): string => 'cast');

        self::assertFalse($this->processor->supports(':value'));
    }

    #[Test]
    public function booleanWordsAreCaseInsensitiveAndEmptyIsFalse(): void
    {
        self::assertTrue($this->processor->process('bool:TRUE'));
        self::assertTrue($this->processor->process('bool:On'));
        self::assertFalse($this->processor->process('bool:'));
    }

    #[Test]
    public function jsonDecodesUpToItsDepthLimit(): void
    {
        self::assertIsArray($this->processor->process('json:' . str_repeat('[', 511) . str_repeat(']', 511)));

        $this->expectException(ConfigurationException::class);

        $this->processor->process('json:' . str_repeat('[', 512) . str_repeat(']', 512));
    }

    #[Test]
    public function fileReadsAndTrimsAReadableFile(): void
    {
        $path = sys_get_temp_dir() . '/kariricode-config-file-' . bin2hex(random_bytes(4));
        file_put_contents($path, "  token-value \n");

        try {
            self::assertSame('token-value', $this->processor->process('file:' . $path));
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function anEmptyReadableFileRemainsAnEmptyString(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'kc-empty-');
        self::assertIsString($path);

        try {
            self::assertSame('', $this->processor->process('file:' . $path));
        } finally {
            unlink($path);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function fileReadFailureIsNotAnEmptyString(): void
    {
        $scheme = 'kc-configurator-read-failure';
        $path = $scheme . '://file';
        self::assertTrue(stream_wrapper_register($scheme, FailingFileReadStream::class));
        $warnings = 0;
        set_error_handler(static function () use (&$warnings): bool {
            ++$warnings;

            return true;
        }, E_WARNING);

        try {
            // The fixture can be statted as a readable file but refuses the read.
            self::assertTrue(is_file($path));
            self::assertTrue(is_readable($path));
            $this->expectException(TypeCastFailedException::class);
            $this->expectExceptionCode(2831);
            $this->expectExceptionMessage("Type cast to 'file' failed: the file is not readable.");
            $this->processor->process('file:' . $path);
        } finally {
            restore_error_handler();
            stream_wrapper_unregister($scheme);
            self::assertSame(1, $warnings);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function fileRejectsADirectoryAndAMissingPath(): void
    {
        foreach ([sys_get_temp_dir(), sys_get_temp_dir() . '/kariricode-missing-' . bin2hex(random_bytes(4))] as $path) {
            try {
                $this->processor->process('file:' . $path);
                self::fail('not a readable file: ' . $path);
            } catch (ConfigurationException $exception) {
                self::assertSame(2831, $exception->getCode());
            }
        }
    }

    // ── float ────────────────────────────────────────────────────────────

    #[Test]
    public function castsToFloat(): void
    {
        self::assertSame(3.14, $this->processor->process('float:3.14'));
        self::assertSame(0.0, $this->processor->process('float:0'));
        self::assertSame(1000.0, $this->processor->process('float:1e3'));
        self::assertSame(-0.5, $this->processor->process('float:-0.5'));
    }

    // ── bool ─────────────────────────────────────────────────────────────

    #[Test]
    public function castsToBoolTrue(): void
    {
        self::assertTrue($this->processor->process('bool:true'));
        self::assertTrue($this->processor->process('bool:1'));
        self::assertTrue($this->processor->process('bool:yes'));
        self::assertTrue($this->processor->process('bool:on'));
    }

    #[Test]
    public function castsToBoolFalse(): void
    {
        self::assertFalse($this->processor->process('bool:false'));
        self::assertFalse($this->processor->process('bool:0'));
        self::assertFalse($this->processor->process('bool:no'));
        self::assertFalse($this->processor->process('bool:off'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function boolCastThrowsOnInvalidValue(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->processor->process('bool:maybe');
    }

    // ── json ─────────────────────────────────────────────────────────────

    #[Test]
    public function castsJsonToArray(): void
    {
        self::assertSame(['a' => 1, 'b' => 2], $this->processor->process('json:{"a":1,"b":2}'));
    }

    #[Test]
    public function jsonCastThrowsOnInvalidJson(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->processor->process('json:{invalid}');
    }

    // ── csv ──────────────────────────────────────────────────────────────

    #[Test]
    public function castsCsvToArray(): void
    {
        self::assertSame(['a', 'b', 'c'], $this->processor->process('csv:a,b,c'));
    }

    #[Test]
    public function csvTrimsWhitespace(): void
    {
        self::assertSame(['a', 'b', 'c'], $this->processor->process('csv: a , b , c '));
    }

    #[Test]
    public function csvEmptyReturnsEmptyArray(): void
    {
        self::assertSame([], $this->processor->process('csv:'));
    }

    // ── base64 ───────────────────────────────────────────────────────────

    #[Test]
    public function decodesBase64(): void
    {
        self::assertSame('test', $this->processor->process('base64:dGVzdA=='));
    }

    #[Test]
    public function base64ThrowsOnInvalidEncoding(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->processor->process('base64:!!!invalid!!!');
    }

    // ── String transforms ────────────────────────────────────────────────

    #[Test]
    public function trimsValue(): void
    {
        self::assertSame('hello', $this->processor->process('trim:  hello  '));
    }

    #[Test]
    public function lowercasesValue(): void
    {
        self::assertSame('hello world', $this->processor->process('lower:HELLO WORLD'));
    }

    #[Test]
    public function uppercasesValue(): void
    {
        self::assertSame('HELLO WORLD', $this->processor->process('upper:hello world'));
    }

    // ── Custom caster ────────────────────────────────────────────────────

    #[Test]
    public function overridesFileCasterOnlyOnTheRegisteredInstance(): void
    {
        $path = sys_get_temp_dir() . '/kariricode-missing-' . bin2hex(random_bytes(4));
        $this->processor->registerCaster('file', static fn(string $v): string => 'custom:' . $v);

        self::assertSame('custom:' . $path, $this->processor->process('file:' . $path));
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(2831);
        new TypeCastProcessor()->process('file:' . $path);
    }

    #[Test]
    public function customCasterRegistration(): void
    {
        $this->processor->registerCaster(
            'hex',
            static fn(string $v): int => (int) hexdec($v),
        );

        self::assertTrue($this->processor->supports('hex:ff'));
        self::assertSame(255, $this->processor->process('hex:ff'));
    }

    // ── Pass-through ─────────────────────────────────────────────────────

    #[Test]
    public function nonStringPassesThrough(): void
    {
        self::assertSame(42, $this->processor->process(42));
    }

    #[Test]
    public function stringsWithoutAKnownPrefixPassThrough(): void
    {
        self::assertSame('plain', $this->processor->process('plain'));
        self::assertSame('https://example.org', $this->processor->process('https://example.org'));
    }
}
