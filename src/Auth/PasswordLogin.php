<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Auth;

use EvolutionCMS\UserManager\Services\Users\UserLogin;

final class PasswordLogin extends UserLogin
{
    use ChecksSecondFactor;
}
