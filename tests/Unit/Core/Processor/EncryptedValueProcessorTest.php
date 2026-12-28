<?php

declare(strict_types=1);

namespace KaririCode\Configurator\Tests\Unit\Core\Processor;

use KaririCode\Configurator\Exception\ConfigurationException;
use KaririCode\Configurator\Core\Processor\EncryptedValueProcessor;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EncryptedValueProcessorTest extends TestCase
{
    private string $rawKey;
    private string $hexKey;

    protected function setUp(): void
    {
        $this->rawKey = random_bytes(32);
        $this->hexKey = bin2hex($this->rawKey);
    }

    // ── supports() ───────────────────────────────────────────────────────

    #[Test]
    public function supportsEncEnvelope(): void
    {
        $processor = new EncryptedValueProcessor($this->rawKey);

        self::assertTrue($processor->supports('ENC(dGVzdA==)'));
        self::assertTrue($processor->supports('ENC(abc123)'));
    }

    #[Test]
    public function doesNotSupportPlainStrings(): void
    {
        $processor = new EncryptedValueProcessor($this->rawKey);

        self::assertFalse($processor->supports('plain_text'));
        self::assertFalse($processor->supports('ENC('));
        self::assertFalse($processor->supports('ENCRYPTED(data)'));
        self::assertFalse($processor->supports(42));
    }

    // ── Round-trip ───────────────────────────────────────────────────────

    #[Test]
    public function encryptDecryptRoundTrip(): void
    {
        $processor = new EncryptedValueProcessor($this->rawKey);
        $plaintext = 's3cr3t_p@ssw0rd!';

        $encrypted = EncryptedValueProcessor::encrypt($plaintext, $this->rawKey);
        self::assertStringStartsWith('ENC(', $encrypted);
        self::assertStringEndsWith(')', $encrypted);

        $decrypted = $processor->process($encrypted);
        self::assertSame($plaintext, $decrypted);
    }

    #[Test]
    public function emptyPlaintextRoundTrip(): void
    {
        // Regression: GCM produces 0-byte ciphertext for empty input,
        // so the payload is exactly nonce + tag. Must still decrypt.
        $processor = new EncryptedValueProcessor($this->rawKey);

        $encrypted = EncryptedValueProcessor::encrypt('', $this->rawKey);
        self::assertSame('', $processor->process($encrypted));
    }

    #[Test]
    public function unicodePlaintextRoundTrip(): void
    {
        $processor = new EncryptedValueProcessor($this->rawKey);
        $plaintext = 'senha_çãõ_日本語_🔐';

        $encrypted = EncryptedValueProcessor::encrypt($plaintext, $this->rawKey);
        self::assertSame($plaintext, $processor->process($encrypted));
    }

    #[Test]
    public function roundTripWithHexKey(): void
    {
        $processor = new EncryptedValueProcessor($this->hexKey);
        $plaintext = 'database_password';

        $encrypted = EncryptedValueProcessor::encrypt($plaintext, $this->hexKey);
        $decrypted = $processor->process($encrypted);

        self::assertSame($plaintext, $decrypted);
    }

    #[Test]
    public function differentPlaintextsProduceDifferentCiphertext(): void
    {
        $enc1 = EncryptedValueProcessor::encrypt('password1', $this->rawKey);
        $enc2 = EncryptedValueProcessor::encrypt('password2', $this->rawKey);

        self::assertNotSame($enc1, $enc2);
    }

    #[Test]
    public function samePlaintextProducesDifferentCiphertext(): void
    {
        // Different nonces should produce different ciphertext
        $enc1 = EncryptedValueProcessor::encrypt('same', $this->rawKey);
        $enc2 = EncryptedValueProcessor::encrypt('same', $this->rawKey);

        self::assertNotSame($enc1, $enc2);
    }

    // ── Error cases ──────────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function invalidKeyLengthThrows(): void
    {
        $this->expectException(\KaririCode\Configurator\Exception\InvalidEncryptionKeyException::class);
        $this->expectExceptionCode(2840);

        new EncryptedValueProcessor('too_short');
    }

    #[Test]
    public function invalidBase64Throws(): void
    {
        $processor = new EncryptedValueProcessor($this->rawKey);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('invalid base64');

        $processor->process('ENC(!!!not-base64!!!)');
    }

    #[Test]
    #[Group('fail-closed')]
    public function tamperedCiphertextThrows(): void
    {
        $processor = new EncryptedValueProcessor($this->rawKey);
        $encrypted = EncryptedValueProcessor::encrypt('test', $this->rawKey);

        // Tamper with the base64 payload
        $tampered = substr($encrypted, 0, -2) . 'XX)';

        $this->expectException(ConfigurationException::class);

        $processor->process($tampered);
    }

    #[Test]
    #[Group('fail-closed')]
    public function wrongKeyCannotDecrypt(): void
    {
        $processor = new EncryptedValueProcessor(random_bytes(32));
        $encrypted = EncryptedValueProcessor::encrypt('test', $this->rawKey);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('decryption failed');

        $processor->process($encrypted);
    }

    #[Test]
    public function ciphertextTooShortThrows(): void
    {
        $processor = new EncryptedValueProcessor($this->rawKey);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('too short');

        $processor->process('ENC(' . base64_encode('short') . ')');
    }

    // ── Non-string pass-through ──────────────────────────────────────────

    #[Test]
    public function nonStringPassesThrough(): void
    {
        $processor = new EncryptedValueProcessor($this->rawKey);

        self::assertSame(42, $processor->process(42));
    }

    #[Test]
    public function aKeyIsHexOnlyWhenAllOfItIs(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(2840);

        new EncryptedValueProcessor('Z' . str_repeat('ab', 32));
    }
}
