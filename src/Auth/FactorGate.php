<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Auth;

use EvolutionCMS\ManagerTwoFactor\Security\Csrf;
use EvolutionCMS\ManagerTwoFactor\TwoFactorException;
use EvolutionCMS\ManagerTwoFactor\TwoFactorService;
use SensitiveParameter;

final class FactorGate
{
    public function __construct(private readonly TwoFactorService $factors)
    {
    }

    public function check(int $userId, string $context, #[SensitiveParameter] array $data): void
    {
        if ($context !== 'mgr' || !$this->factors->enabled($userId)) {
            return;
        }
        if (config('manager_two_factor.require_https', true) && !request()->isSecure()) {
            throw new TwoFactorException('https_required');
        }
        Csrf::verify($data['two_factor_token'] ?? $_POST['two_factor_token'] ?? null);
        $code = $data['two_factor_code'] ?? $_POST['two_factor_code'] ?? '';
        $this->factors->verify($userId, is_string($code) ? trim($code) : '', time());
    }
}
