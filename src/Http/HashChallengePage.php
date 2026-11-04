<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor\Http;

use EvolutionCMS\ManagerTwoFactor\Security\Csrf;
use EvolutionCMS\ManagerTwoFactor\Text;
use EvolutionCMS\ManagerTwoFactor\TwoFactorService;
use EvolutionCMS\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Native password-recovery links need a POST form before core hashLogin can proceed. */
final class HashChallengePage
{
    public function __construct(private readonly TwoFactorService $factors)
    {
    }

    public function handle(Request $request): ?Response
    {
        $hash = $request->query('hash');
        if (!$request->isMethod('GET') || !is_string($hash) || trim($hash) === '' || strlen($hash) > 255) {
            return null;
        }
        $headers = [
            // Preserve EVO's manager Referer check without disclosing recovery URLs off-site.
            'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'same-origin',
            'Content-Type' => 'text/html; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
        ];
        if (config('manager_two_factor.require_https', true) && !$request->isSecure()) {
            return new Response(Text::get('https_required'), 403, $headers);
        }
        $user = User::query()->where('cachepwd', $hash)->first();
        if ($user === null || !$this->factors->enabled((int)$user->getKey())) {
            return null;
        }
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = $escape(Text::get('title'));
        $label = $escape(Text::get('code_label'));
        $submit = $escape(Text::get('continue'));
        $url = $escape(rtrim(EVO_MANAGER_URL, '/') . '/?a=0&hash=' . rawurlencode($hash));
        $token = $escape(Csrf::token());
        $coreToken = $escape(csrf_token());
        $html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $title . '</title><style>body{font-family:system-ui,sans-serif;max-width:480px;margin:60px auto;padding:20px}label{display:block;margin:20px 0 8px}input,button{font:inherit;padding:12px;box-sizing:border-box;width:100%}button{margin-top:20px}</style></head><body><h1>' . $title . '</h1>'
            . '<form method="post" action="' . $url . '"><label for="code">' . $label . '</label>'
            . '<input id="code" name="two_factor_code" autocomplete="one-time-code" maxlength="35" required>'
            . '<input type="hidden" name="two_factor_token" value="' . $token . '">'
            . '<input type="hidden" name="_token" value="' . $coreToken . '"><button>' . $submit . '</button></form></body></html>';

        return new Response($html, 200, $headers);
    }
}
