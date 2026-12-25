<?php

declare(strict_types=1);

// Run by tests/run.php, one process per case: IN_MANAGER_MODE is a constant, and EVO's entry point defines it
// before the application boots.
//
// A broken EVO_MANAGER_2FA_KEY must stop the manager and nothing else. Before 0.1.0-beta.5 the provider built
// the cipher on every request, so one bad value in the key took the storefront and every console command down
// with it. What must not change: a sign-in with context "mgr" never passes without a valid key, wherever it
// starts.
$case = $argv[1] ?? '';
if (in_array($case, ['manager', 'manager-valid-key', 'console'], true)) {
    // core/artisan defines it as true as well.
    define('IN_MANAGER_MODE', true);
} elseif ($case === 'storefront') {
    define('IN_MANAGER_MODE', false);
} elseif ($case !== 'undefined') {
    fwrite(STDERR, "unknown case\n");
    exit(2);
}

require __DIR__ . '/bootstrap.php';

use EvolutionCMS\Auth\LoginPipeline;
use EvolutionCMS\Auth\PipelineUserManager;
use EvolutionCMS\ManagerTwoFactor\Auth\TwoFactorUserManager;
use EvolutionCMS\ManagerTwoFactor\TwoFactorServiceProvider;

evo()->console = $case === 'console';
app('config')->set('manager_two_factor.key', $case === 'manager-valid-key' ? 'base64:' . base64_encode(random_bytes(32)) : '');
evo()->singleton('UserManager', fn() => new PipelineUserManager(new LoginPipeline(evo())));

$keyRefused = static fn(Throwable $e): bool => $e instanceof RuntimeException && str_contains($e->getMessage(), 'EVO_MANAGER_2FA_KEY');
$result = ['tested' => (new ReflectionClass(TwoFactorServiceProvider::class))->getFileName() === dirname(__DIR__) . '/src/TwoFactorServiceProvider.php' ? 'this checkout' : 'ANOTHER COPY'];
try {
    $provider = new TwoFactorServiceProvider(evo());
    $provider->register();
    $provider->boot();
    $result['boot'] = 'ok';
} catch (Throwable $e) {
    $result['boot'] = $keyRefused($e) ? 'key refused' : 'other: ' . $e::class . ' ' . $e->getMessage();
}

if ($result['boot'] === 'ok') {
    $result['guarded'] = evo()->make('UserManager') instanceof TwoFactorUserManager;
    $signIn = static function (string $method, array $data) use ($keyRefused): string {
        try {
            evo()->make('UserManager')->{$method}($data);
            return 'signed in';
        } catch (Throwable $e) {
            return $keyRefused($e) ? 'key refused' : 'refused: ' . $e::class;
        }
    };
    $password = ['username' => 'manager1', 'password' => 'test-password', 'rememberme' => false, 'context' => 'mgr'];
    $result['mgr password'] = $signIn('login', $password);
    $result['mgr by id'] = $signIn('loginById', ['id' => 2, 'context' => 'mgr']);
    $result['mgr by id, no pipeline'] = $signIn('loginByIdWithoutPipeline', ['id' => 3, 'context' => 'mgr']);
    $result['mgr by link'] = $signIn('hashLogin', ['hash' => 'hash-2', 'context' => 'mgr']);
    // A refused sign-in must not use the link up.
    $result['link kept'] = $db->table('users')->find(2)->cachepwd === 'hash-2';
    $result['mgr session'] = !empty($_SESSION['mgrValidated']);
    $result['web password'] = $signIn('login', array_replace($password, ['username' => 'manager4', 'context' => 'web']));
}

ob_end_clean();
echo json_encode($result), "\n";
