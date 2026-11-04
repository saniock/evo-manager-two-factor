<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Http;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use EvolutionCMS\Exceptions\ServiceActionException;
use EvolutionCMS\ManagerTwoFactor\Auth\PasswordConfirmation;
use EvolutionCMS\ManagerTwoFactor\Security\Csrf;
use EvolutionCMS\ManagerTwoFactor\Security\Totp;
use EvolutionCMS\ManagerTwoFactor\Text;
use EvolutionCMS\ManagerTwoFactor\TwoFactorException;
use EvolutionCMS\ManagerTwoFactor\TwoFactorService;
use EvolutionCMS\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SettingsPage
{
    public function __construct(
        private readonly TwoFactorService     $factors,
        private readonly PasswordConfirmation $passwords,
        private readonly Totp                 $totp,
    )
    {
    }

    public function handle(Request $request): Response
    {
        $headers = [
            // EVO also validates the same-site Referer before dispatching manager POSTs.
            'Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache', 'Referrer-Policy' => 'same-origin',
            'X-Frame-Options' => 'SAMEORIGIN', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'self' 'unsafe-inline'; font-src 'self' data:; img-src 'self' data:; form-action 'self'; frame-ancestors 'self'; base-uri 'none'",
        ];
        if (empty($_SESSION['mgrValidated']) || (int)($_SESSION['mgrInternalKey'] ?? 0) < 1) {
            return new Response(Text::get('unauthorized'), 403, $headers);
        }
        if (config('manager_two_factor.require_https', true) && !$request->isSecure()) {
            return new Response(Text::get('https_required'), 403, $headers);
        }
        $user = User::query()->find((int)$_SESSION['mgrInternalKey']);
        if ($user === null || $user->attributes === null || (int)$user->attributes->blocked === 1) {
            return new Response(Text::get('unauthorized'), 403, $headers);
        }
        if (!in_array($request->method(), ['GET', 'POST'], true)) {
            return new Response('', 405, $headers + ['Allow' => 'GET, POST']);
        }
        $error = $message = $secret = $qr = null;
        $codes = [];
        $status = 200;
        // GET selects a confirmation screen only; all changes still require an authenticated POST.
        $action = $request->isMethod('POST') ? $request->input('operation') : $request->query('two_factor_action');
        $action = in_array($action, ['begin', 'confirm', 'regenerate', 'disable'], true) ? $action : null;
        if ($request->isMethod('POST')) {
            try {
                Csrf::verify($request->input('two_factor_token'));
                // Also satisfy EVO 3.5.8+ manager CSRF middleware through the form's _token.
                $password = $request->input('password');
                $this->passwords->check($user, is_string($password) ? $password : '');
                $input = $request->input('two_factor_code');
                $code = is_string($input) ? trim($input) : '';
                $id = (int)$user->getKey();
                switch ($request->input('operation')) {
                    case 'begin':
                        $secret = $this->factors->begin($id, time());
                        $uri = $this->totp->uri($secret, (string)config('manager_two_factor.issuer', 'Evolution CMS'), $user->username);
                        $writer = new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd()));
                        $qr = 'data:image/svg+xml;base64,' . base64_encode($writer->writeString($uri));
                        $action = 'confirm';
                        break;
                    case 'confirm':
                        $codes = $this->factors->confirm($id, $code, time());
                        $message = Text::get('enabled_message');
                        $action = null;
                        break;
                    case 'regenerate':
                        $codes = $this->factors->regenerate($id, $code, time());
                        $message = Text::get('regenerated_message');
                        $action = null;
                        break;
                    case 'disable':
                        $this->factors->disable($id, $code, time());
                        $message = Text::get('disabled_message');
                        $action = null;
                        break;
                    default:
                        throw new TwoFactorException('invalid_request');
                }
            } catch (ServiceActionException $exception) {
                $error = $exception->getMessage();
                $status = 422;
            }
        }
        $enabled = $this->factors->enabled((int)$user->getKey());
        $pending = $this->factors->pending((int)$user->getKey(), time());
        if (!in_array($action, $enabled ? ['regenerate', 'disable'] : ['begin', 'confirm'], true)) {
            $action = null;
        } elseif ($action === 'confirm' && !$pending) {
            $action = 'begin';
        }
        $token = Csrf::token();
        $coreToken = csrf_token();
        $theme = evo()->make('ManagerTheme');
        $recoveryScript = '';
        if ($codes !== []) {
            $recoveryScript = file_get_contents(dirname(__DIR__, 2) . '/resources/js/recovery-codes.js');
            $scriptHash = base64_encode(hash('sha256', $recoveryScript, true));
            $headers['Content-Security-Policy'] .= "; script-src 'sha256-" . $scriptHash . "'";
        }
        $url = rtrim(EVO_MANAGER_URL, '/') . '/?a=2&evo_2fa=settings';
        $t = static fn(string $key): string => Text::get($key);
        $escape = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/resources/views/settings.php';
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return new Response($html, $status, $headers + ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
