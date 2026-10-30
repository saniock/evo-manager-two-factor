<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($t('title')) ?></title>
    <style>
        :root {color-scheme:light dark;font-family:system-ui,sans-serif;color:#172434;background:#eef2f6}
        body {margin:0;padding:32px 20px} main {max-width:680px;margin:auto;background:#fff;padding:32px;border-radius:12px}
        h1 {font-size:26px;margin-top:0} p {line-height:1.55} fieldset {border:0;padding:0;margin:24px 0}
        label {display:block;margin:16px 0 6px} input {box-sizing:border-box;width:100%;padding:10px;border:1px solid #8493a3;border-radius:5px;font:inherit;background:#fff;color:#172434}
        button {padding:11px 18px;margin:16px 8px 0 0;border:0;border-radius:5px;background:#176640;color:#fff;font:inherit;cursor:pointer}
        .danger {background:#993333} .message {padding:14px;border-radius:5px;background:#e2f3e9} .error {background:#ffe9e5;color:#8b2317}
        code,pre {font-size:14px;overflow-wrap:anywhere;white-space:pre-wrap} .secret {padding:12px;background:#edf2f7} img {display:block;max-width:100%;background:#fff}
        a {color:#176640} details {margin-top:24px} .status {font-weight:600}
        @media (prefers-color-scheme:dark) { :root {background:#141d27;color:#e4ebf2} main {background:#202d3b} input {background:#14202b;color:#e4ebf2} .secret {background:#14202b} a {color:#7ed5ab} .message {background:#173e30} .error {background:#502c29;color:#ffd3ca} }
    </style>
</head>
<body><main>
    <h1><?= $escape($t('title')) ?></h1>
    <p><?= $escape($user->username) ?> · <span class="status"><?= $escape($t($enabled ? 'status_on' : 'status_off')) ?></span></p>
    <?php if ($error): ?><p class="message error" role="alert"><?= $escape($error) ?></p><?php endif ?>
    <?php if ($message): ?><p class="message" role="status"><?= $escape($message) ?></p><?php endif ?>
    <?php if ($codes): ?>
        <h2><?= $escape($t('recovery_title')) ?></h2>
        <p><?= $escape($t('recovery_hint')) ?></p>
        <pre class="secret"><?= $escape(implode("\n", $codes)) ?></pre>
    <?php endif ?>
    <?php if ($secret): ?>
        <p><?= $escape($t('scan_hint')) ?></p>
        <img src="<?= $escape($qr) ?>" alt="<?= $escape($t('qr_alt')) ?>" width="240" height="240">
        <p><?= $escape($t('manual_key')) ?></p>
        <p class="secret"><code><?= $escape($secret) ?></code></p>
    <?php endif ?>
    <form method="post" action="<?= $escape($url) ?>" autocomplete="off">
        <input type="hidden" name="two_factor_token" value="<?= $escape($token) ?>">
        <input type="hidden" name="_token" value="<?= $escape($coreToken) ?>">
        <label for="password"><?= $escape($t('password_label')) ?></label>
        <input id="password" name="password" type="password" required autocomplete="current-password" maxlength="4096">
        <?php if ($enabled || $pending): ?>
            <label for="code"><?= $escape($t($enabled ? 'code_label' : 'totp_label')) ?></label>
            <input id="code" name="two_factor_code" type="text" required autocomplete="one-time-code" maxlength="35" spellcheck="false">
        <?php endif ?>
        <?php if ($enabled): ?>
            <button name="operation" value="regenerate"><?= $escape($t('regenerate')) ?></button>
            <details><summary><?= $escape($t('disable')) ?></summary><p><?= $escape($t('disable_hint')) ?></p><button class="danger" name="operation" value="disable"><?= $escape($t('disable')) ?></button></details>
        <?php elseif ($pending): ?>
            <p><?= $escape($t('confirm_hint')) ?></p>
            <button name="operation" value="confirm"><?= $escape($t('confirm')) ?></button>
            <button name="operation" value="begin" formnovalidate><?= $escape($t('restart')) ?></button>
        <?php else: ?>
            <p><?= $escape($t('setup_hint')) ?></p>
            <button name="operation" value="begin"><?= $escape($t('begin')) ?></button>
        <?php endif ?>
    </form>
    <p><a href="<?= $escape(EVO_MANAGER_URL) ?>" target="_top"><?= $escape($t('back')) ?></a></p>
</main></body></html>
