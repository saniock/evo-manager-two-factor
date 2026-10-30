<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Auth;

use EvolutionCMS\UserManager\Services\Users\UserLoginById;

final class IdLogin extends UserLoginById
{
    use ChecksSecondFactor;
}
