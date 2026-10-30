<?php

return [
    // Enable only after migrating and setting a persistent, backed-up key.
    'enabled' => false,
    'key' => env('EVO_MANAGER_2FA_KEY'),
    'issuer' => 'Evolution CMS',
    'require_https' => true,
];
