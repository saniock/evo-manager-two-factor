<!doctype html>
<html lang="<?= $escape($theme->getLang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($t('title')) ?></title>
    <link rel="stylesheet" href="<?= $escape($theme->css()) ?>">
    <style>
        .two-factor-content {max-width:52rem}
        .two-factor-content pre {white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.8}
        #recovery-codes {user-select:all;margin-bottom:.5rem}
        .recovery-actions {display:flex;flex-wrap:wrap;gap:.5rem}
        .recovery-actions[hidden] {display:none}
        .recovery-status {min-height:1.5em;margin:.5rem 0 1rem}
        .two-factor-qr {display:block;max-width:100%;height:auto;margin:1rem 0}
        .two-factor-disable {margin-top:1.5rem}
        .two-factor-disable summary {cursor:pointer;margin-bottom:.5rem}
    </style>
</head>
<body class="<?= $escape($theme->getThemeStyle()) ?>">
<h1><i class="fa fa-shield" aria-hidden="true"></i> <?= $escape($t('title')) ?></h1>
<div class="tab-page">
<main class="container container-body"><div class="two-factor-content">
    <p><?= $escape($user->username) ?> · <strong><?= $escape($t($enabled ? 'status_on' : 'status_off')) ?></strong></p>
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= $escape($error) ?></div><?php endif ?>
    <?php if ($message): ?><div class="alert alert-success" role="status"><?= $escape($message) ?></div><?php endif ?>
    <?php if ($codes): ?>
        <h2><?= $escape($t('recovery_title')) ?></h2>
        <p><?= $escape($t('recovery_hint')) ?></p>
        <pre id="recovery-codes" class="form-control"><?= $escape(implode("\n", $codes)) ?></pre>
        <div id="recovery-actions" class="recovery-actions" hidden
             data-copied="<?= $escape($t('recovery_copied')) ?>"
             data-copy-failed="<?= $escape($t('recovery_copy_failed')) ?>"
             data-download-failed="<?= $escape($t('recovery_download_failed')) ?>">
            <button id="copy-recovery-codes" class="btn btn-secondary" type="button">
                <i class="fa fa-copy" aria-hidden="true"></i> <?= $escape($t('recovery_copy')) ?>
            </button>
            <button id="download-recovery-codes" class="btn btn-secondary" type="button">
                <i class="fa fa-download" aria-hidden="true"></i> <?= $escape($t('recovery_download')) ?>
            </button>
        </div>
        <p id="recovery-status" class="recovery-status" role="status" aria-live="polite"></p>
    <?php endif ?>
    <?php if ($secret): ?>
        <p><?= $escape($t('scan_hint')) ?></p>
        <img class="two-factor-qr" src="<?= $escape($qr) ?>" alt="<?= $escape($t('qr_alt')) ?>" width="240" height="240">
        <p><?= $escape($t('manual_key')) ?></p>
        <pre class="form-control"><?= $escape($secret) ?></pre>
    <?php endif ?>
    <form method="post" action="<?= $escape($url) ?>" autocomplete="off">
        <input type="hidden" name="two_factor_token" value="<?= $escape($token) ?>">
        <input type="hidden" name="_token" value="<?= $escape($coreToken) ?>">
        <div class="form-group">
            <label for="password"><?= $escape($t('password_label')) ?></label>
            <input class="form-control" id="password" name="password" type="password" required autocomplete="current-password" maxlength="4096">
        </div>
        <?php if ($enabled || $pending): ?>
            <div class="form-group">
                <label for="code"><?= $escape($t($enabled ? 'code_label' : 'totp_label')) ?></label>
                <input class="form-control" id="code" name="two_factor_code" type="text" required autocomplete="one-time-code" maxlength="35" spellcheck="false">
            </div>
        <?php endif ?>
        <div class="form-group">
            <?php if ($enabled): ?>
                <button class="btn btn-primary" name="operation" value="regenerate"><?= $escape($t('regenerate')) ?></button>
                <details class="two-factor-disable"><summary><?= $escape($t('disable')) ?></summary><p><?= $escape($t('disable_hint')) ?></p><button class="btn btn-danger" name="operation" value="disable"><?= $escape($t('disable')) ?></button></details>
            <?php elseif ($pending): ?>
                <p><?= $escape($t('confirm_hint')) ?></p>
                <button class="btn btn-success" name="operation" value="confirm"><?= $escape($t('confirm')) ?></button>
                <button class="btn btn-secondary" name="operation" value="begin" formnovalidate><?= $escape($t('restart')) ?></button>
            <?php else: ?>
                <p><?= $escape($t('setup_hint')) ?></p>
                <button class="btn btn-success" name="operation" value="begin"><?= $escape($t('begin')) ?></button>
            <?php endif ?>
        </div>
    </form>
    <p><a class="btn btn-secondary" href="<?= $escape(EVO_MANAGER_URL) ?>" target="_top"><i class="fa fa-arrow-left" aria-hidden="true"></i> <?= $escape($t('back')) ?></a></p>
</div></main>
</div>
<?php if ($codes): ?><script><?= $recoveryScript ?></script><?php endif ?>
</body></html>
