<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Auth;

use EvolutionCMS\Auth\LoginAttempt;
use EvolutionCMS\Auth\PipelineUserManager;
use SensitiveParameter;

/** Preserves EVO login pipes and installs the factor check at their terminal services. */
final class TwoFactorUserManager extends PipelineUserManager
{
    public function login(array $userData, bool $events = true, bool $cache = true)
    {
        return $this->runGuarded('login', PasswordLogin::class, $userData, $events, $cache);
    }

    public function loginById(array $userData, bool $events = true, bool $cache = true)
    {
        return $this->runGuarded('loginById', IdLogin::class, $userData, $events, $cache);
    }

    public function hashLogin(array $userData, bool $events = true, bool $cache = true)
    {
        return $this->runGuarded('hashLogin', HashLogin::class, $userData, $events, $cache);
    }

    public function loginByIdWithoutPipeline(array $userData, bool $events = true, bool $cache = true)
    {
        // SSO pipes skip re-entering the pipeline, never the second factor.
        return (new IdLogin($userData, $events, $cache))->process();
    }

    private function runGuarded(string $stage, string $service, #[SensitiveParameter] array $data, bool $events, bool $cache): mixed
    {
        return $this->pipeline->run(
            new LoginAttempt($stage, $data, $this, $events, $cache),
            static fn(LoginAttempt $attempt) => (new $service($attempt->data, $attempt->events, $attempt->cache))->process(),
        );
    }
}
