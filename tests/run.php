<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use EvolutionCMS\Auth\LoginAttempt;
use EvolutionCMS\Auth\LoginPipeline;
use EvolutionCMS\Auth\PipelineUserManager;
use EvolutionCMS\ManagerTwoFactor\Auth\FactorGate;
use EvolutionCMS\ManagerTwoFactor\Auth\PasswordConfirmation;
use EvolutionCMS\ManagerTwoFactor\Auth\TwoFactorUserManager;
use EvolutionCMS\ManagerTwoFactor\Http\SettingsPage;
use EvolutionCMS\ManagerTwoFactor\Http\HashChallengePage;
use EvolutionCMS\ManagerTwoFactor\Security\Csrf;
use EvolutionCMS\ManagerTwoFactor\Security\SecretCipher;
use EvolutionCMS\ManagerTwoFactor\Security\Totp;
use EvolutionCMS\ManagerTwoFactor\TwoFactorException;
use EvolutionCMS\ManagerTwoFactor\TwoFactorService;
use EvolutionCMS\ManagerTwoFactor\TwoFactorServiceProvider;
use EvolutionCMS\ManagerTwoFactor\TwoFactorStore;
use Illuminate\Http\Request;

$checks = 0;
function check(bool $condition, string $label): void {
    global $checks;
    ++$checks;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $label); }
    echo "PASS: {$label}\n";
}
function refused(callable $call, ?string $reason = null): void {
    try { $call(); } catch (\EvolutionCMS\Exceptions\ServiceActionException $e) {
        check($reason === null || ($e instanceof TwoFactorException && $e->reason === $reason), 'request refused: ' . ($reason ?? 'core auth'));
        return;
    }
    throw new RuntimeException('Request unexpectedly accepted: ' . $reason);
}

$totp = new Totp();
$key = 'base64:' . base64_encode(random_bytes(32));
$cipher = new SecretCipher($key);
$store = new TwoFactorStore($db);
$factors = new TwoFactorService($store, $totp, $cipher);
evo()->instance(TwoFactorService::class, $factors);
evo()->instance(FactorGate::class, new FactorGate($factors));

// Published RFC vectors, six-digit reduction of the RFC 6238 SHA-1 vectors.
$rfcSecret = \ParagonIE\ConstantTime\Base32::encodeUpperUnpadded('12345678901234567890');
foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $expected) {
    check($totp->code($rfcSecret, intdiv($time, 30)) === $expected, 'RFC 6238 time ' . $time);
}
foreach (['28708', '0287082', ' 287082', '287082\n', 'abcdef'] as $invalid) {
    check($totp->matchStep($rfcSecret, $invalid, 59) === null, 'strict code format');
}
check($totp->matchStep($rfcSecret, '287082', 89) === 1, 'one past step accepted');
check($totp->matchStep($rfcSecret, '287082', 90) === null, 'older code rejected');
check($totp->matchStep($rfcSecret, '287082', 59, 1) === null, 'used TOTP step rejected');
check(strlen($totp->secret()) === 32, '160-bit random setup secret');
$encrypted = $cipher->encrypt('sensitive-test-value');
check($cipher->decrypt($encrypted) === 'sensitive-test-value' && !str_contains($encrypted, 'sensitive-test-value'), 'authenticated encryption roundtrip');
try { (new SecretCipher('bad')); throw new LogicException('invalid key accepted'); } catch (RuntimeException $e) { check(true, 'missing/invalid key rejected'); }
$payload = json_decode(base64_decode($encrypted), true);
$payload['value'] = base64_encode('tampered');
try { $cipher->decrypt(base64_encode(json_encode($payload))); throw new LogicException('tamper accepted'); } catch (\Illuminate\Contracts\Encryption\DecryptException $e) { check(true, 'ciphertext tampering rejected'); }

$now = 1800000000;
check(!$factors->enabled(20), 'missing account is not enrolled');
$secret = $factors->begin(20, $now);
check(!$factors->enabled(20) && $factors->pending(20, $now), 'setup is pending until possession is proved');
check($store->read(20)->pending_secret !== $secret, 'pending secret encrypted at rest');
$codes = $factors->confirm(20, $totp->code($secret, intdiv($now, 30)), $now);
check($factors->enabled(20) && count($codes) === 10 && count(array_unique($codes)) === 10, 'enrollment and ten distinct recovery codes');
check(!str_contains($store->read(20)->recovery_hashes, $codes[0]), 'only recovery hashes stored');
refused(fn() => $factors->verify(20, $totp->code($secret, intdiv($now, 30)), $now), 'invalid_code');
$factors->verify(20, $codes[0], $now);
refused(fn() => $factors->verify(20, $codes[0], $now), 'invalid_code');
$replacement = $factors->regenerate(20, $codes[1], $now);
refused(fn() => $factors->verify(20, $codes[2], $now), 'invalid_code');
check(count($replacement) === 10, 'rotation replaces the old set atomically');
for ($i = 0; $i < 4; ++$i) { refused(fn() => $factors->verify(20, 'wrong', $now), 'invalid_code'); }
refused(fn() => $factors->verify(20, $replacement[0], $now), 'throttled');
check((int) $store->read(20)->attempts === 5, 'failed attempts survive transaction commit');
$factors->verify(20, $replacement[0], $now + 301);
refused(fn() => $factors->disable(20, 'wrong', $now + 301), 'invalid_code');
check($factors->enabled(20), 'failed disable preserves enrollment');
$factors->disable(20, $replacement[1], $now + 301);
check(!$factors->enabled(20) && $store->read(20)->recovery_hashes === null, 'disable clears all factor material');
$factors->begin(21, $now);
refused(fn() => $factors->confirm(21, '000000', $now + 600), 'expired');
$pending = $factors->begin(22, $now);
for ($i = 0; $i < 5; ++$i) { refused(fn() => $factors->confirm(22, 'wrong', $now), 'invalid_code'); }
$pending = $factors->begin(22, $now);
refused(fn() => $factors->confirm(22, $totp->code($pending, intdiv($now, 30)), $now), 'throttled');
check($db->getDatabaseName() === ':memory:', 'all persistence uses isolated in-memory SQLite');

// Exercise actual EVO LoginPipeline and user-manager process methods, including PHP sessions.
$now = time();
$secret = $factors->begin(1, $now);
$loginCodes = $factors->confirm(1, $totp->code($secret, intdiv($now, 30)), $now);
$manager = new TwoFactorUserManager(new LoginPipeline(evo()));
$base = ['username' => 'manager1', 'password' => 'test-password', 'rememberme' => false, 'context' => 'mgr'];
$token = Csrf::token();
refused(fn() => $manager->login($base), 'csrf');
refused(fn() => $manager->login($base + ['two_factor_token' => $token]), 'invalid_code');
check(empty($_SESSION['mgrValidated']) && $db->table('users')->find(1)->access_token === '', 'no manager session or access token before second factor');
check(!in_array('authProcess', evo()->trace, true), 'denial happens before core authProcess');
evo()->trace = [];
$badPassword = array_replace($base, ['password' => 'wrong', 'two_factor_code' => $loginCodes[0], 'two_factor_token' => $token]);
refused(fn() => $manager->login($badPassword));
check(count(json_decode($store->read(1)->recovery_hashes, true)) === 10, 'wrong password cannot consume a recovery code');
$manager->login($base + ['two_factor_code' => $loginCodes[0], 'two_factor_token' => $token]);
check(($_SESSION['mgrValidated'] ?? null) === 1 && $_SESSION['mgrInternalKey'] === 1, 'valid password and factor create manager session');
check($db->table('users')->find(1)->access_token !== '', 'core issues tokens only after both factors');
check(in_array('OnManagerLogin', evo()->trace, true), 'core success event preserved');
$_SESSION = ['evo_manager_2fa_csrf' => $token];
foreach (['loginById', 'loginByIdWithoutPipeline', 'hashLogin'] as $method) {
    $data = ['id' => 1, 'hash' => 'hash-1', 'context' => 'mgr', 'rememberme' => false, 'password' => '', 'two_factor_token' => $token];
    refused(fn() => $manager->$method($data, false, false), 'invalid_code');
    check(empty($_SESSION['mgrValidated']), $method . ' cannot bypass 2FA even with events=false');
}
refused(fn() => $manager->hashLogin(['hash' => '', 'context' => 'mgr']), 'invalid_login');
$challenge = new HashChallengePage($factors);
$challengeResponse = $challenge->handle(Request::create(EVO_MANAGER_URL . '?a=0&hash=hash-1'));
check($challengeResponse?->getStatusCode() === 200 && str_contains($challengeResponse->getContent(), 'method="post"'), 'native password recovery link renders a second-factor form');
check($challenge->handle(Request::create(EVO_MANAGER_URL . '?hash=invalid')) === null, 'unknown recovery link retains core handling');
$_POST = ['two_factor_code' => $loginCodes[1], 'two_factor_token' => $token];
$manager->hashLogin(['hash' => 'hash-1', 'context' => 'mgr'], false, false);
check($_SESSION['mgrInternalKey'] === 1 && $db->table('users')->find(1)->cachepwd === '', 'native hash login consumes its link only after second factor');
refused(fn() => $manager->hashLogin(['hash' => 'hash-1', 'context' => 'mgr'], false, false), 'invalid_login');
$_POST = [];
$_SESSION = ['evo_manager_2fa_csrf' => $token];
evo()->instance('request', Request::create('http://example.test/manager/', 'POST'));
refused(fn() => $manager->login($base + ['two_factor_code' => $loginCodes[1], 'two_factor_token' => $token]), 'https_required');
evo()->instance('request', Request::create('https://example.test/manager/', 'POST'));
$manager->loginById(['id' => 1, 'context' => 'web'], false, false);
check(($_SESSION['webValidated'] ?? null) === 1 && empty($_SESSION['mgrValidated']), 'web context is unaffected and cannot create mgr session');
$_SESSION = ['evo_manager_2fa_csrf' => $token];
$manager->loginById(['id' => 2, 'context' => 'mgr'], false, false);
check($_SESSION['mgrInternalKey'] === 2, 'unenrolled manager keeps the original login flow');

$pipe = new class {
    public int $calls = 0;
    public function handle(LoginAttempt $attempt, Closure $next) { ++$this->calls; return $next($attempt); }
};
app('config')->set('cms.auth.pipeline', ['*' => [$pipe]]);
$manager->loginById(['id' => 2, 'context' => 'web'], false, false);
check($pipe->calls === 1, 'configured core login pipes still execute');
app('config')->set('cms.auth.pipeline', []);

// Settings endpoints: existing manager session alone does not authorize factor changes.
$page = new SettingsPage($factors, new PasswordConfirmation(), $totp);
$_SESSION = [];
check($page->handle(Request::create(EVO_MANAGER_URL))->getStatusCode() === 403, 'anonymous settings request rejected');
$_SESSION = ['mgrValidated' => 1, 'mgrInternalKey' => 3, 'evo_manager_2fa_csrf' => $token];
$overview = $page->handle(Request::create(EVO_MANAGER_URL));
check(!str_contains($overview->getContent(), '<form') && str_contains($overview->getContent(), 'two_factor_action=begin'), 'disabled overview offers setup without requesting credentials');
$beginScreen = $page->handle(Request::create(EVO_MANAGER_URL . '?two_factor_action=begin'));
check(str_contains($beginScreen->getContent(), 'name="password"') && !str_contains($beginScreen->getContent(), 'name="two_factor_code"') && !$factors->pending(3, time()), 'choosing setup requests only a password without generating a secret');
$post = ['operation' => 'begin', 'password' => 'test-password', 'two_factor_token' => $token, '_token' => csrf_token(), 'user_id' => 1];
check($page->handle(Request::create(EVO_MANAGER_URL, 'POST', array_replace($post, ['two_factor_token' => 'bad'])))->getStatusCode() === 422, 'settings requires CSRF');
check(!$factors->pending(3, time()), 'CSRF failure cannot generate secret');
check($page->handle(Request::create(EVO_MANAGER_URL, 'POST', array_replace($post, ['password' => 'wrong'])))->getStatusCode() === 422, 'settings requires current password');
$response = $page->handle(Request::create(EVO_MANAGER_URL, 'POST', $post));
check($response->getStatusCode() === 200 && str_contains($response->getContent(), 'data:image/svg+xml;base64,'), 'setup renders a local QR code');
check($factors->pending(3, time()) && !$factors->pending(1, time()), 'user_id input cannot change another account');
check(str_contains($response->headers->get('Cache-Control'), 'no-store') && $response->headers->get('Referrer-Policy') === 'same-origin', 'settings forbids caching and off-site referrers while allowing EVO same-site CSRF checks');
$pendingSecret = $cipher->decrypt($store->read(3)->pending_secret);
$response = $page->handle(Request::create(EVO_MANAGER_URL, 'POST', array_replace($post, ['operation' => 'confirm', 'two_factor_code' => $totp->code($pendingSecret, intdiv(time(), 30))])));
check($response->getStatusCode() === 200 && $factors->enabled(3), 'settings confirms enrollment');
$plainCodes = [];
preg_match_all('/[0-9a-f]{8}(?:-[0-9a-f]{8}){3}/', $response->getContent(), $plainCodes);
check(count($plainCodes[0]) === 10, 'settings displays recovery codes once');
check(!str_contains($response->getContent(), '<form') && str_contains($response->getContent(), '>Done</a>'), 'successful enrollment shows codes and Done without another credential form');
check(str_contains($response->getContent(), 'id="copy-recovery-codes"') && str_contains($response->getContent(), 'id="download-recovery-codes"'), 'issued recovery codes have copy and text download controls');
preg_match('/<script>(.*?)<\/script>/s', $response->getContent(), $script);
$scriptHash = base64_encode(hash('sha256', $script[1], true));
check(str_contains($response->headers->get('Content-Security-Policy'), "script-src 'sha256-{$scriptHash}'"), 'CSP permits the exact recovery script without allowing other inline scripts');
check(str_contains($response->getContent(), '<body class="darkness">') && str_contains($response->getContent(), '/media/style/test/css/styles.min.css?v=3.5.9'), 'settings use the active EVO stylesheet and manager color mode');
$reload = $page->handle(Request::create(EVO_MANAGER_URL));
check(!str_contains($reload->getContent(), $plainCodes[0][0]) && !str_contains($reload->getContent(), $pendingSecret), 'reload never reveals saved secret or recovery codes');
check(!str_contains($reload->getContent(), 'id="recovery-actions"') && !str_contains($reload->headers->get('Content-Security-Policy'), 'script-src'), 'reload has neither recovery export controls nor script permission');
check(!str_contains($reload->getContent(), '<form') && str_contains($reload->getContent(), '2FA enabled') && str_contains($reload->getContent(), 'two_factor_action=regenerate') && str_contains($reload->getContent(), 'two_factor_action=disable'), 'enabled overview shows status and two actions without requesting credentials');
$beforeChoice = (array)$store->read(3);
foreach (['regenerate', 'disable'] as $operation) {
    $confirmation = $page->handle(Request::create(EVO_MANAGER_URL . '?two_factor_action=' . $operation));
    check(str_contains($confirmation->getContent(), 'name="password"') && str_contains($confirmation->getContent(), 'name="two_factor_code"') && str_contains($confirmation->getContent(), 'value="' . $operation . '"') && str_contains($confirmation->getContent(), '>Cancel</a>') && (array)$store->read(3) === $beforeChoice, $operation . ' GET only opens confirmation and does not modify factors');
    $wrongPassword = $page->handle(Request::create(EVO_MANAGER_URL, 'POST', array_replace($post, ['operation' => $operation, 'password' => 'wrong', 'two_factor_code' => $plainCodes[0][0]])));
    check($wrongPassword->getStatusCode() === 422 && str_contains($wrongPassword->getContent(), 'value="' . $operation . '"') && (array)$store->read(3) === $beforeChoice, $operation . ' password failure retains the chosen form and leaves factors unchanged');
}
$invalidChoice = $page->handle(Request::create(EVO_MANAGER_URL . '?two_factor_action=unknown'));
check(!str_contains($invalidChoice->getContent(), '<form') && (array)$store->read(3) === $beforeChoice, 'unknown action falls back to the unchanged overview');
$cancelled = $page->handle(Request::create(EVO_MANAGER_URL));
check(!str_contains($cancelled->getContent(), '<form') && (array)$store->read(3) === $beforeChoice, 'cancel returns to overview without changing factors');
$missingCode = $page->handle(Request::create(EVO_MANAGER_URL, 'POST', array_replace($post, ['operation' => 'disable'])));
check($missingCode->getStatusCode() === 422 && $factors->enabled(3) && str_contains($missingCode->getContent(), 'value="disable"'), 'disable still requires a second factor and retains confirmation on failure');
$regenerated = $page->handle(Request::create(EVO_MANAGER_URL, 'POST', array_replace($post, ['operation' => 'regenerate', 'two_factor_code' => $plainCodes[0][0]])));
check($regenerated->getStatusCode() === 200 && str_contains($regenerated->getContent(), 'id="recovery-actions"') && !str_contains($regenerated->getContent(), $plainCodes[0][0]), 'regeneration exports only newly issued recovery codes');
check(!str_contains($regenerated->getContent(), '<form') && !str_contains($regenerated->getContent(), 'two_factor_action=disable') && str_contains($regenerated->getContent(), '>Done</a>'), 'regeneration finishes with code saving and Done instead of another credential form');
preg_match('/[0-9a-f]{8}(?:-[0-9a-f]{8}){3}/', $regenerated->getContent(), $newCode);
$disabled = $page->handle(Request::create(EVO_MANAGER_URL, 'POST', array_replace($post, ['operation' => 'disable', 'two_factor_code' => $newCode[0]])));
check($disabled->getStatusCode() === 200 && !$factors->enabled(3) && !str_contains($disabled->getContent(), '<form') && str_contains($disabled->getContent(), 'two_factor_action=begin'), 'successful disable returns to disabled overview without credential fields');
$db->table('users')->where('id', 3)->update(['username' => '<script>alert(1)</script>']);
check(!str_contains($page->handle(Request::create(EVO_MANAGER_URL))->getContent(), '<script>alert'), 'account label is HTML escaped');

// Provider registration really decorates the same key used by EVO's facade.
app('config')->set('manager_two_factor.key', $key);
evo()->singleton('UserManager', fn() => new PipelineUserManager(new LoginPipeline(evo())));
$oldFacadeRoot = \EvolutionCMS\UserManager\Facades\UserManager::getFacadeRoot();
$provider = new TwoFactorServiceProvider(evo());
$provider->register();
$provider->boot();
check(evo()->make('UserManager') instanceof TwoFactorUserManager, 'service provider installs the guarded manager');
check(\EvolutionCMS\UserManager\Facades\UserManager::getFacadeRoot() instanceof TwoFactorUserManager && $oldFacadeRoot !== \EvolutionCMS\UserManager\Facades\UserManager::getFacadeRoot(), 'previously resolved facade is replaced');
check(evo()->make(\EvolutionCMS\UserManager\Services\UserManager::class) === evo()->make('UserManager') && evo()->make(\EvolutionCMS\Interfaces\UserManagerInterface::class) === evo()->make('UserManager'), 'container class and contract resolve to the guarded singleton');
$field = app('events')->dispatch('evolution.OnManagerLoginFormRender')[0];
check(str_contains($field, 'two_factor_code') && str_contains($field, 'two_factor_token'), 'login field and pre-authentication CSRF token registered');
check(count(require dirname(__DIR__) . '/resources/lang/en.php') === count(require dirname(__DIR__) . '/resources/lang/ru.php') && count(require dirname(__DIR__) . '/resources/lang/en.php') === count(require dirname(__DIR__) . '/resources/lang/uk.php'), 'English, Russian and Ukrainian catalogs complete');
require __DIR__ . '/manager-menu.php';
try {
    evo()->singleton('UserManager', fn() => new class extends \EvolutionCMS\UserManager\Services\UserManager {});
    evo()->make('UserManager');
    throw new LogicException('custom manager silently replaced');
} catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'explicit adapter'), 'conflicting custom manager fails closed'); }

// A broken key stops the manager and nothing else, and never lets a manager sign-in through: tests/key-scope.php.
$keyScope = static function (string $case): array {
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/key-scope.php') . ' ' . escapeshellarg($case) . ' 2>&1', $lines);
    $result = json_decode((string)end($lines), true);
    if (!is_array($result)) {
        throw new RuntimeException('key-scope ' . $case . ': ' . implode("\n", $lines));
    }
    return $result;
};
$refusedEverywhere = ['tested' => 'this checkout', 'boot' => 'ok', 'guarded' => true, 'mgr password' => 'key refused', 'mgr by id' => 'key refused', 'mgr by id, no pipeline' => 'key refused', 'mgr by link' => 'key refused', 'link kept' => true, 'mgr session' => false, 'web password' => 'signed in'];
check($keyScope('storefront') === $refusedEverywhere, 'broken key: a storefront request boots, every manager sign-in is refused, a web sign-in works');
check($keyScope('undefined') === $refusedEverywhere, 'broken key: the same when the entry point defines no manager mode at all');
check($keyScope('console') === $refusedEverywhere, 'broken key: a console command boots, every manager sign-in is refused');
check($keyScope('manager') === ['tested' => 'this checkout', 'boot' => 'key refused'], 'broken key: a manager request stops at boot');
$validKey = $keyScope('manager-valid-key');
check($validKey['boot'] === 'ok' && $validKey['guarded'] === true && $validKey['mgr password'] === 'signed in' && $validKey['mgr by link'] === 'signed in' && $validKey['link kept'] === false && $validKey['mgr session'] === true, 'valid key: a manager request boots and an account without 2FA signs in as before');

session_destroy();
$output = ob_get_clean();
echo $output, "\nALL PASS ({$checks} checks)\n";
