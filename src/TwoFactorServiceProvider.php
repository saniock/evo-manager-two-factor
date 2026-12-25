<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor;

use EvolutionCMS\Auth\LoginPipeline;
use EvolutionCMS\Auth\PipelineUserManager;
use EvolutionCMS\Interfaces\UserManagerInterface;
use EvolutionCMS\ManagerTwoFactor\Auth\TwoFactorUserManager;
use EvolutionCMS\ManagerTwoFactor\Http\SettingsPage;
use EvolutionCMS\ManagerTwoFactor\Http\HashChallengePage;
use EvolutionCMS\ManagerTwoFactor\Security\Csrf;
use EvolutionCMS\ManagerTwoFactor\Security\SecretCipher;
use EvolutionCMS\UserManager\Services\UserManager;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Facade;
use RuntimeException;

final class TwoFactorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__) . '/config/manager_two_factor.php', 'manager_two_factor');
        if (!$this->app['config']->get('manager_two_factor.enabled', false)) {
            return;
        }
        $this->app->singleton(SecretCipher::class, fn() => new SecretCipher((string)$this->app['config']->get('manager_two_factor.key')));
        $this->app->singleton(TwoFactorStore::class, fn() => new TwoFactorStore($this->app['db']->connection()));
        $this->app->singleton(TwoFactorService::class);
        $this->app->extend('UserManager', function (object $manager): TwoFactorUserManager {
            // Do not silently discard another extra's custom authentication implementation.
            if (!in_array($manager::class, [PipelineUserManager::class, UserManager::class], true)) {
                throw new RuntimeException('Manager 2FA requires an explicit adapter for the configured UserManager.');
            }
            return new TwoFactorUserManager(new LoginPipeline($this->app));
        });
        $this->app->alias('UserManager', UserManager::class);
        $this->app->alias('UserManager', PipelineUserManager::class);
        $this->app->alias('UserManager', UserManagerInterface::class);
        Facade::clearResolvedInstance('UserManager');
        $this->app->rebinding('UserManager', static function ($app, object $manager): void {
            if (!$manager instanceof TwoFactorUserManager) {
                throw new RuntimeException('Manager 2FA requires an explicit adapter for a replacement UserManager.');
            }
            Facade::clearResolvedInstance('UserManager');
        });
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root . '/database/migrations');
        $this->publishes([$root . '/config/manager_two_factor.php' => EVO_CORE_PATH . 'custom/config/manager_two_factor.php'], 'manager-two-factor-config');
        if (!$this->app['config']->get('manager_two_factor.enabled', false)) {
            return;
        }
        if (!class_exists(PipelineUserManager::class)) {
            throw new RuntimeException('Manager 2FA requires the complete Evolution CMS 3.5.9 login pipeline.');
        }
        // The key guards the manager sign-in and nothing else. A storefront page or a console command never reads a
        // factor, so a broken key must not stop them. A sign-in with context "mgr" still cannot pass without a valid
        // key wherever it starts: FactorGate cannot be built without the cipher.
        if ($this->managerRequest()) {
            $this->app->make(SecretCipher::class);
        }
        // Validate activation even when another package resolved UserManager before this provider.
        if (!$this->app->make('UserManager') instanceof TwoFactorUserManager) {
            throw new RuntimeException('Manager 2FA authentication binding was replaced.');
        }

        $this->app['events']->listen('evolution.OnManagerLoginFormRender', static function (): string {
            $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return '<div class="form-group"><label for="two-factor-code">' . $escape(Text::get('code_label')) . '</label>'
                . '<input class="form-control" id="two-factor-code" name="two_factor_code" type="text" autocomplete="one-time-code" maxlength="35" spellcheck="false" data-request-error="' . $escape(Text::get('invalid_request')) . '">'
                . '<small>' . $escape(Text::get('login_hint')) . '</small>'
                . '<input type="hidden" name="two_factor_token" value="' . $escape(Csrf::token()) . '">'
                . '<input type="hidden" name="_token" value="' . $escape(csrf_token()) . '"></div>'
                . '<script>' . file_get_contents(dirname(__DIR__) . '/resources/js/login.js') . '</script>';
        });
        $this->app['events']->listen('composing: manager::frame.1', [ManagerMenu::class, 'compose']);
        $this->app['events']->listen('evolution.OnManagerPageInit', function (array $params): void {
            if (($_GET['evo_2fa'] ?? null) === 'settings') {
                $this->app->make(SettingsPage::class)->handle(request())->send();
                exit;
            }
            if ((int)($params['action'] ?? -1) === 0 && request()->isMethod('GET') && isset($_GET['hash'])) {
                $response = $this->app->make(HashChallengePage::class)->handle(request());
                if ($response !== null) {
                    $response->send();
                    exit;
                }
            }
        });
    }

    /** core/artisan defines IN_MANAGER_MODE as true as well, so the console is told apart. */
    private function managerRequest(): bool
    {
        return defined('IN_MANAGER_MODE') && IN_MANAGER_MODE === true && !$this->app->runningInConsole();
    }
}
