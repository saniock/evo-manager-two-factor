<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Auth;

use EvolutionCMS\ManagerTwoFactor\TwoFactorException;
use EvolutionCMS\Models\User;
use EvolutionCMS\UserManager\Services\Users\UserLogin;
use SensitiveParameter;

final class PasswordConfirmation
{
    public function check(User $user, #[SensitiveParameter] string $password): void
    {
        if ($password === '' || strlen($password) > 4096) {
            throw new TwoFactorException('invalid_login');
        }
        $login = new class([
            'username' => $user->username, 'password' => $password, 'rememberme' => false, 'context' => 'mgr',
        ], true, false) extends UserLogin {
            public function confirm(User $user): void
            {
                $this->user = $user;
                $this->userSettings = $user->settings->pluck('setting_value', 'setting_name')->toArray();
                // Core lockout and password verification without session/token writes.
                $this->validateAuth();
                $this->checkPassword();
            }
        };
        $login->confirm($user);
    }
}
