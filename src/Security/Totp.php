<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Security;

use InvalidArgumentException;
use ParagonIE\ConstantTime\Base32;
use SensitiveParameter;

/** RFC 6238: SHA-1, six digits, 30-second steps and one step of clock skew. */
final class Totp
{
    public function secret(): string
    {
        return Base32::encodeUpperUnpadded(random_bytes(20));
    }

    public function code(#[SensitiveParameter] string $secret, int $step): string
    {
        if ($step < 0) {
            throw new InvalidArgumentException('Invalid TOTP time step.');
        }
        $counter = pack('N2', intdiv($step, 4294967296), $step & 0xffffffff);
        $hash = hash_hmac('sha1', $counter, Base32::decodeUpper($secret), true);
        $offset = ord($hash[19]) & 15;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;

        return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function matchStep(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $code, int $now, int $lastStep = -1): ?int
    {
        if (preg_match('/\A[0-9]{6}\z/D', $code) !== 1) {
            return null;
        }
        $current = intdiv($now, 30);
        // Prefer the newest matching step, so even a rare adjacent collision cannot replay.
        for ($step = $current + 1; $step >= max(0, $current - 1); --$step) {
            if ($step > $lastStep && hash_equals($this->code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public function uri(#[SensitiveParameter] string $secret, string $issuer, string $account): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?' . http_build_query([
                'secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => 6, 'period' => 30,
            ], '', '&', PHP_QUERY_RFC3986);
    }
}
