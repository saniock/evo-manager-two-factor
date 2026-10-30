<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Auth;

/** Runs after core credential/account validation and before any authenticated state. */
trait ChecksSecondFactor
{
    public function authProcess()
    {
        $this->checkSecondFactor();
        parent::authProcess();
    }

    protected function checkSecondFactor(): void
    {
        if ($this->context === 'mgr') {
            evo()->make(FactorGate::class)->check((int) $this->user->getKey(), $this->context, $this->userData);
        }
    }
}
