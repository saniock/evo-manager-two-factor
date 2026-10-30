<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Auth;

use EvolutionCMS\ManagerTwoFactor\TwoFactorException;
use EvolutionCMS\Models\User;
use EvolutionCMS\UserManager\Services\Users\UserLogin;
use Illuminate\Database\Eloquent\Model;

final class HashLogin extends UserLogin
{
    use ChecksSecondFactor;

    public function process(): Model
    {
        // Do not inherit UserHashLogin: some 1.x releases redeclare userSettings as private
        // against UserLogin's protected property, which is a PHP fatal at class load.
        if (!is_string($this->userData['hash'] ?? null) || trim($this->userData['hash']) === '') {
            throw new TwoFactorException('invalid_login');
        }
        if (isset($this->userData['context'])) {
            if (!in_array($this->userData['context'], ['mgr', 'web'], true)) {
                throw new TwoFactorException('invalid_login');
            }
            $this->context = $this->userData['context'];
        }

        if (!$this->checkRules()) {
            throw new TwoFactorException('invalid_login');
        }
        $this->user = User::query()->where('cachepwd', $this->userData['hash'])->first();
        if ($this->user === null) {
            throw new TwoFactorException('invalid_login');
        }
        $this->userSettings = $this->user->settings->pluck('setting_value', 'setting_name')->toArray();
        $this->validateAuth();
        $this->authProcess();
        $this->checkRemember();
        $this->clearActiveUsers();
        if ($this->events) {
            evo()->invokeEvent('OnManagerLogin', [
                'userid' => $this->user->getKey(), 'username' => $this->user->username,
                'userpassword' => '', 'rememberme' => $this->userData['rememberme'] ?? false,
            ]);
        }
        return $this->user;
    }

    public function authProcess()
    {
        $this->checkSecondFactor();
        // Consume once, after both factors and before creating a session. Do not wrap
        // this in an outer transaction that would roll back failed-factor counters.
        $consumed = User::query()->whereKey($this->user->getKey())
            ->where('cachepwd', $this->userData['hash'])->update(['cachepwd' => '']);
        if ($consumed !== 1) {
            throw new TwoFactorException('invalid_login');
        }
        $this->user->cachepwd = '';
        parent::authProcess();
    }
}
