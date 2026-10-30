<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Security;

use EvolutionCMS\ManagerTwoFactor\TwoFactorException;

/** Uses the manager's native session, including before authentication. */
final class Csrf
{
    public static function token(): string
    {
        return $_SESSION['evo_manager_2fa_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function verify(mixed $submitted): void
    {
        $expected = $_SESSION['evo_manager_2fa_csrf'] ?? null;
        if (!is_string($submitted) || !is_string($expected) || !hash_equals($expected, $submitted)) {
            throw new TwoFactorException('csrf');
        }
    }
}
