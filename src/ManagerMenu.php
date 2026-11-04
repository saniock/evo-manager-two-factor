<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor;

use Illuminate\Contracts\View\View;

final class ManagerMenu
{
    public function compose(View $view): void
    {
        $menu = $view->getData()['menu'] ?? null;
        if (!is_string($menu) || preg_match('~\bid\s*=\s*([\'"])manager-two-factor\1~i', $menu)) {
            return;
        }

        // EVO's Menu::build() returns one root <ul>. Append only to that root,
        // after all OnManagerMenuPrerender results have already been applied.
        // Returning the original menu from that event would restore entries
        // removed by other plugins, regardless of listener registration order.
        if (!preg_match('~\A\s*<ul\b~i', $menu)
            || !preg_match('~</ul>\s*\z~i', $menu, $closing, PREG_OFFSET_CAPTURE)) {
            return;
        }

        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $entry = '<li id="manager-two-factor"><a href="index.php?a=2&amp;evo_2fa=settings"'
            . ' title="' . $escape(Text::get('title')) . '" target="main">2FA</a></li>';
        $offset = $closing[0][1];
        $view->with('menu', substr($menu, 0, $offset) . $entry . substr($menu, $offset));
    }
}
