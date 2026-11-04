<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Security;

use Illuminate\Encryption\Encrypter;
use RuntimeException;
use SensitiveParameter;

/** Dedicated key, authenticated encryption and no serialized plaintext. */
final class SecretCipher
{
    private Encrypter $cipher;

    public function __construct(#[SensitiveParameter] string $key)
    {
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : false;
        if (!is_string($raw) || strlen($raw) !== 32) {
            throw new RuntimeException('EVO_MANAGER_2FA_KEY must contain base64: and a 32-byte key.');
        }
        $this->cipher = new Encrypter($raw, 'AES-256-GCM');
    }

    public function encrypt(#[SensitiveParameter] string $value): string
    {
        return $this->cipher->encryptString($value);
    }

    public function decrypt(#[SensitiveParameter] string $value): string
    {
        return $this->cipher->decryptString($value);
    }
}
