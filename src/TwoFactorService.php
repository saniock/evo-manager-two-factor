<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor;

use EvolutionCMS\ManagerTwoFactor\Security\SecretCipher;
use EvolutionCMS\ManagerTwoFactor\Security\Totp;
use SensitiveParameter;

/** Account-scoped enrollment, throttling and single-use factor verification. */
final class TwoFactorService
{
    public function __construct(
        private readonly TwoFactorStore $store,
        private readonly Totp           $totp,
        private readonly SecretCipher   $cipher,
    )
    {
    }

    public function enabled(int $userId): bool
    {
        return $this->store->read($userId)?->secret !== null;
    }

    public function pending(int $userId, int $now): bool
    {
        $row = $this->store->read($userId);
        return $row !== null && $row->secret === null && $row->pending_secret !== null && $row->pending_until > $now;
    }

    /** Call only after authenticating the current password. The secret expires in ten minutes. */
    public function begin(int $userId, int $now): string
    {
        return $this->store->locked($userId, function (object $row) use ($now): string {
            if ($row->secret !== null) {
                throw new TwoFactorException('already_enabled');
            }
            $secret = $this->totp->secret();
            $row->pending_secret = $this->cipher->encrypt($secret);
            $row->pending_until = $now + 600;
            // Re-enrollment must not reset the account's verification budget.
            return $secret;
        });
    }

    public function confirm(int $userId, #[SensitiveParameter] string $code, int $now): array
    {
        return $this->execute($userId, $code, $now, 'confirm');
    }

    public function verify(int $userId, #[SensitiveParameter] string $code, int $now): void
    {
        $this->execute($userId, $code, $now, 'verify');
    }

    public function disable(int $userId, #[SensitiveParameter] string $code, int $now): void
    {
        $this->execute($userId, $code, $now, 'disable');
    }

    public function regenerate(int $userId, #[SensitiveParameter] string $code, int $now): array
    {
        return $this->execute($userId, $code, $now, 'regenerate');
    }

    private function execute(int $userId, #[SensitiveParameter] string $code, int $now, string $operation): array
    {
        $result = $this->store->locked($userId, function (object $row) use ($code, $now, $operation): array|string {
            if ($operation === 'confirm' && ($row->secret !== null || $row->pending_secret === null || $row->pending_until <= $now)) {
                return 'expired';
            }
            if ($operation !== 'confirm' && $row->secret === null) {
                return 'not_enabled';
            }
            if ($row->window_until <= $now) {
                $row->attempts = 0;
                $row->window_until = $now + 300;
            }
            if ($row->attempts >= 5) {
                return 'throttled';
            }
            ++$row->attempts;
            $encrypted = $operation === 'confirm' ? $row->pending_secret : $row->secret;
            $step = $this->totp->matchStep($this->cipher->decrypt($encrypted), $code, $now, (int)$row->last_step);
            $hashes = json_decode($row->recovery_hashes ?? '[]', true, 512, JSON_THROW_ON_ERROR);
            $recovery = false;
            if ($operation !== 'confirm' && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{8}-[0-9a-f]{8}-[0-9a-f]{8}\z/Di', $code) === 1) {
                $candidate = hash('sha256', strtolower($code));
                foreach ($hashes as $index => $hash) {
                    if (hash_equals($hash, $candidate)) {
                        unset($hashes[$index]);
                        $recovery = true;
                        break;
                    }
                }
            }
            if ($step === null && !$recovery) {
                return 'invalid_code';
            }
            if ($step !== null) {
                $row->last_step = $step;
            }
            $row->recovery_hashes = json_encode(array_values($hashes), JSON_THROW_ON_ERROR);
            $row->attempts = 0;
            $row->window_until = 0;
            if ($operation === 'confirm') {
                $row->secret = $row->pending_secret;
                $row->pending_secret = null;
                $row->pending_until = 0;
            }
            if ($operation === 'disable') {
                $row->secret = $row->pending_secret = $row->recovery_hashes = null;
                $row->pending_until = 0;
                $row->last_step = -1;
            }
            $codes = [];
            if (in_array($operation, ['confirm', 'regenerate'], true)) {
                for ($i = 0; $i < 10; ++$i) {
                    $codes[] = implode('-', str_split(bin2hex(random_bytes(16)), 8));
                }
                $row->recovery_hashes = json_encode(array_map(static fn(string $value): string => hash('sha256', $value), $codes), JSON_THROW_ON_ERROR);
            }

            return $codes;
        });
        // Throw after commit: an invalid factor must persist its failed-attempt counter.
        if (is_string($result)) {
            throw new TwoFactorException($result);
        }

        return $result;
    }
}
