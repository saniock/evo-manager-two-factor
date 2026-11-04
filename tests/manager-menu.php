<?php

declare(strict_types=1);

use Illuminate\Contracts\View\View;

// EVO merges serialized menu results by key; every listener sees the same input.
$mergeMenu = static function (array $original, array $results): array {
    $merged = [];
    foreach ($results as $result) {
        if ($result === null) {
            continue;
        }
        $data = unserialize($result, ['allowed_classes' => false]);
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $merged[$key] = $value;
            }
        }
    }
    return $merged !== [] ? $merged : $original;
};
$menuEvent = 'evolution.OnManagerMenuPrerender';
$originalMenu = [
    'modules' => ['modules', 'main', 'Modules', '#', '', '', '', '', 0, 10, ''],
    'module_product' => ['module_product', 'modules', 'Products', '#', '', '', '', '', 0, 90, ''],
    'module_old_seo' => ['module_old_seo', 'modules', 'Legacy SEO', '#', '', '', '', '', 0, 99, ''],
];
$customMenu = $originalMenu;
unset($customMenu['module_old_seo']);
$customMenu['catalog'] = ['catalog', 'modules', 'Catalog', '#', '', '', '', '', 0, 0, ''];
$customMenu['module_product'][1] = 'catalog';
$customMenu['module_product'][9] = 1;
$customListener = static fn(array $params): string => serialize($customMenu);

// A site plugin loaded during register() precedes the package's boot() listener.
$events = app('events');
$previousListeners = $events->getRawListeners()[$menuEvent] ?? [];
$events->forget($menuEvent);
$events->listen($menuEvent, $customListener);
foreach ($previousListeners as $listener) {
    $events->listen($menuEvent, $listener);
}
$menu = $mergeMenu($originalMenu, $events->dispatch($menuEvent, [['menu' => $originalMenu]]));
check($menu === $customMenu, '2FA preserves custom menu grouping, order and removed entries');

$events->forget($menuEvent);
foreach ($previousListeners as $listener) {
    $events->listen($menuEvent, $listener);
}
$events->listen($menuEvent, $customListener);
$menu = $mergeMenu($originalMenu, $events->dispatch($menuEvent, [['menu' => $originalMenu]]));
check($menu === $customMenu, '2FA also preserves custom menus registered after the provider');
$events->forget($menuEvent);
foreach ($previousListeners as $listener) {
    $events->listen($menuEvent, $listener);
}
check($mergeMenu($originalMenu, $events->dispatch($menuEvent, [['menu' => $originalMenu]])) === $originalMenu, '2FA leaves the standard EVO menu intact without other plugins');

$observerCalls = 0;
$events->listen($menuEvent, static function () use (&$observerCalls): void { ++$observerCalls; });
check($mergeMenu($originalMenu, $events->dispatch($menuEvent, [['menu' => $originalMenu]])) === $originalMenu && $observerCalls === 1, 'menu observers run once and cannot cause the original menu to disappear');
$events->forget($menuEvent);

$makeMenuView = static fn(array $data): View => new class($data) implements View {
    public function __construct(private array $data) {}
    public function name() { return 'manager::frame.1'; }
    public function render() { return $this->data['menu'] ?? ''; }
    public function getData() { return $this->data; }
    public function with($key, $value = null) { $this->data[$key] = $value; return $this; }
};
$composeMenu = static function (View $view) use ($events): void {
    $events->dispatch('composing: manager::frame.1', [$view]);
};
$rendered = '<ul id="nav" class="nav"><li id="catalog"><a>Catalog</a><ul class="dropdown-menu"><li id="product"><a>Products</a></li></ul></li><li id="access"><a>Access</a></li></ul>';
$view = $makeMenuView(['menu' => $rendered]);
$composeMenu($view);
$withTwoFactor = $view->getData()['menu'];
check(substr_count($withTwoFactor, 'id="manager-two-factor"') === 1 && str_contains($withTwoFactor, 'href="index.php?a=2&amp;evo_2fa=settings"') && str_contains($withTwoFactor, 'target="main"'), 'rendered manager menu contains one working 2FA link in the main frame');
check(preg_replace('~<li id="manager-two-factor">.*?</li>~s', '', $withTwoFactor) === $rendered && str_ends_with($withTwoFactor, '>2FA</a></li></ul>'), '2FA appends to the root menu without rewriting nested or custom markup');
$composeMenu($view);
check($view->getData()['menu'] === $withTwoFactor, 'repeated view composition does not duplicate the 2FA entry');

foreach (['<ul class="nav"></ul>', "\n<UL class='nav'><li>Site</li></UL>\n"] as $markup) {
    $view = $makeMenuView(['menu' => $markup]);
    $composeMenu($view);
    check(substr_count($view->getData()['menu'], 'id="manager-two-factor"') === 1, 'native menu wrapper accepts the 2FA entry');
}
foreach ([[], ['menu' => null], ['menu' => ''], ['menu' => '<nav>Custom navigation</nav>'], ['menu' => '<ul><li>Incomplete menu'], ['menu' => "<ul><li id='manager-two-factor'>Existing 2FA</li></ul>"]] as $data) {
    $view = $makeMenuView($data);
    $composeMenu($view);
    check($view->getData() === $data, 'missing, unsupported or already integrated menus are left unchanged');
}
