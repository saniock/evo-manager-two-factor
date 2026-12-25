<?php

declare(strict_types=1);

// Deliberately no CMS bootstrap, .env, production connection, HTTP or artisan.
function evo() { return $GLOBALS['twoFactorTestApp']; }
function EvolutionCMS() { return evo(); }
function app($abstract = null, array $parameters = []) { return $abstract === null ? evo() : evo()->make($abstract, $parameters); }
function config($key = null, $default = null) { return $key === null ? app('config') : app('config')->get($key, $default); }
function request($key = null, $default = null) { return $key === null ? app('request') : app('request')->input($key, $default); }
function csrf_token() { return 'isolated-test-core-csrf'; }

$autoload = getenv('EVO_2FA_TEST_AUTOLOAD') ?: '';
if ($autoload === '') {
    for ($dir = dirname(__DIR__); $dir !== dirname($dir); $dir = dirname($dir)) {
        if (is_file($dir . '/vendor/autoload.php') && (is_dir($dir . '/vendor/illuminate/support') || is_dir($dir . '/vendor/laravel/framework'))) {
            $autoload = $dir . '/vendor/autoload.php';
            break;
        }
    }
}
if (!is_file($autoload)) {
    throw new RuntimeException('Install Composer dependencies or set EVO_2FA_TEST_AUTOLOAD.');
}
$loader = require $autoload;
$loader->setClassMapAuthoritative(false);
$loader->addPsr4('EvolutionCMS\\ManagerTwoFactor\\', dirname(__DIR__) . '/src/', true);
// An optimized autoloader of a site that has this package installed maps its classes to the installed copy,
// and a class map wins over PSR-4: without this the tests would pass on the installed copy, not on this checkout.
$ownPrefix = 'EvolutionCMS\\ManagerTwoFactor\\';
$ownClasses = [];
foreach (array_keys($loader->getClassMap()) as $class) {
    if (str_starts_with($class, $ownPrefix)) {
        $ownClasses[$class] = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($ownPrefix))) . '.php';
    }
}
$loader->addClassMap($ownClasses);
foreach (['evolution-cms/evolution', 'evolutioncms/evolution'] as $package) {
    $vendorCore = dirname($autoload) . '/' . $package . '/core/src';
    if (is_dir($vendorCore)) {
        $loader->addPsr4('EvolutionCMS\\', $vendorCore);
    }
}
if ($snapshot = getenv('EVO_2FA_TEST_CORE')) {
    $loader->addPsr4('EvolutionCMS\\', $snapshot, true);
}
if (!class_exists(\EvolutionCMS\Auth\LoginPipeline::class)) {
    throw new RuntimeException('Tests require EVO 3.5.9 core sources (EVO_2FA_TEST_CORE for an isolated snapshot).');
}

final class TwoFactorTestApp extends \Illuminate\Container\Container
{
    public array $trace = [];
    public bool $console = false;
    public function getContext(): string { return 'mgr'; }
    public function getConfig($key, $default = null): mixed
    {
        return ['blocked_minutes' => 5, 'failed_login_attempts' => 50, 'manager_language' => 'en', 'server_offset_time' => 0][$key] ?? $default;
    }
    public function invokeEvent($name, $params = []): array
    {
        $this->trace[] = $name;
        if ($name === 'OnManagerAuthentication') {
            return [password_verify($params['userpassword'], $params['savedpassword'])];
        }
        return [];
    }
    public function getManagerApi(): object { return new class { public function getHashType($hash) { return 'test'; } }; }
    public function cleanupExpiredLocks(): void { $this->trace[] = 'authProcess'; }
    public function cleanupMultipleActiveUsers(): void {}
    public function configurationIsCached(): bool { return false; }
    public function runningInConsole(): bool { return $this->console; }
}
$GLOBALS['twoFactorTestApp'] = new TwoFactorTestApp();
\Illuminate\Container\Container::setInstance(evo());
\Illuminate\Support\Facades\Facade::setFacadeApplication(evo());
evo()->instance('config', new \Illuminate\Config\Repository([
    'manager_two_factor' => ['enabled' => true, 'require_https' => true, 'issuer' => 'EVO test'],
]));
evo()->instance('request', \Illuminate\Http\Request::create('https://example.test/manager/', 'POST'));
evo()->instance('events', new \Illuminate\Events\Dispatcher(evo()));
evo()->instance('ManagerTheme', new class {
    public function css(): string { return 'https://example.test/manager/media/style/test/css/styles.min.css?v=3.5.9'; }
    public function getThemeStyle(): string { return 'darkness'; }
    public function getLang(): string { return 'ru'; }
});
$translator = new \Illuminate\Translation\Translator(new \Illuminate\Translation\ArrayLoader(), 'en');
evo()->instance('translator', $translator);
evo()->instance('validator', new \Illuminate\Validation\Factory($translator, evo()));
class_alias(\Illuminate\Support\Facades\Lang::class, 'Lang');
class_alias(\Illuminate\Support\Facades\Validator::class, 'Validator');

$capsule = new \Illuminate\Database\Capsule\Manager(evo());
$capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
$capsule->setAsGlobal();
$capsule->bootEloquent();
evo()->instance('db', $capsule->getDatabaseManager());
$db = $capsule->getConnection();
evo()->bind('db.schema', fn() => $db->getSchemaBuilder());
$migration = require dirname(__DIR__) . '/database/migrations/2026_10_30_000001_create_manager_two_factor.php';
$migration->up();

$schema = $db->getSchemaBuilder();
$schema->create('users', function ($table) {
    $table->increments('id'); $table->string('username'); $table->string('password');
    foreach (['cachepwd', 'refresh_token', 'access_token', 'valid_to'] as $name) { $table->string($name)->default(''); }
});
$schema->create('user_attributes', function ($table) {
    $table->increments('id'); $table->integer('internalKey');
    foreach (['failedlogincount', 'blockeduntil', 'blocked', 'blockedafter', 'logincount', 'thislogin', 'lastlogin', 'role', 'createdon', 'editedon'] as $name) { $table->integer($name)->default(0); }
    $table->integer('verified')->default(1);
    foreach (['fullname', 'email', 'sessionid'] as $name) { $table->string($name)->default(''); }
});
$schema->create('user_settings', function ($table) { $table->increments('id'); $table->integer('user'); $table->string('setting_name'); $table->string('setting_value'); });
$schema->create('user_roles', function ($table) { $table->increments('id'); });
$schema->create('member_groups', function ($table) { $table->increments('id'); $table->integer('member'); $table->integer('user_group'); });
$schema->create('membergroup_access', function ($table) { $table->increments('id'); $table->integer('membergroup'); $table->integer('documentgroup'); });
$schema->create('active_user_sessions', function ($table) { $table->string('sid')->primary(); $table->integer('internalKey'); });
for ($id = 1; $id <= 4; ++$id) {
    $db->table('users')->insert(['id' => $id, 'username' => 'manager' . $id, 'password' => password_hash('test-password', PASSWORD_DEFAULT), 'cachepwd' => 'hash-' . $id]);
    $db->table('user_attributes')->insert(['internalKey' => $id]);
}

define('EVO_MANAGER_URL', 'https://example.test/manager/');
define('MODX_BASE_URL', '/');
define('EVO_CORE_PATH', dirname(__DIR__, 4) . '/');
$_SERVER['SERVER_PORT'] = 443;
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_POST = [];
// Real PHP session rotation is exercised without sharing the site's session storage.
session_save_path(sys_get_temp_dir());
session_name('evo_2fa_isolated_test');
session_start();
ob_start();
