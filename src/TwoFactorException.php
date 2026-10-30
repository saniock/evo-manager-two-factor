<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor;

use EvolutionCMS\Exceptions\ServiceActionException;

final class TwoFactorException extends ServiceActionException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(Text::get($reason));
    }
}
