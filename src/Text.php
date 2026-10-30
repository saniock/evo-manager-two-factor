<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor;

final class Text
{
    public static function get(string $key): string
    {
        $locale = function_exists('evo') ? (string) evo()->getConfig('manager_language', 'en') : 'en';
        $locale = match ($locale) {
            'russian', 'ru' => 'ru',
            'ukrainian', 'uk', 'ua' => 'uk',
            default => 'en',
        };
        $messages = require dirname(__DIR__) . '/resources/lang/' . $locale . '.php';

        return $messages[$key] ?? $key;
    }
}
