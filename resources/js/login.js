(function () {
    'use strict';

    var field = document.getElementById('two-factor-code');
    var form = field && field.form;
    if (!form) return;

    // EVO 3.5.9's stock AJAX handler sends a fixed list of fields, omitting extras.
    // Serialize the entire form, retaining the stock text-error/Location protocol.
    // Capture runs before the theme's later-assigned form.onsubmit handler.
    var pending = false;
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        if (pending) return;

        var data = new FormData(form);
        data.set('ajax', '1');
        var loader = document.getElementById('mainloader');
        var button = form.querySelector('[type="submit"]');
        var xhr = new XMLHttpRequest();
        var finish = function () {
            pending = false;
            if (button) button.disabled = false;
            if (loader) loader.classList.remove('show');
        };
        pending = true;
        if (button) button.disabled = true;
        if (loader) loader.classList.add('show');
        xhr.open('POST', form.action, true);
        xhr.timeout = 30000;
        xhr.onload = function () {
            finish();
            var response = xhr.responseText.trim();
            if (xhr.status >= 200 && xhr.status < 300 && /^location:\s*/i.test(response)) {
                var destination = new URL(response.replace(/^location:\s*/i, ''), form.action);
                if (destination.protocol === 'http:' || destination.protocol === 'https:') {
                    window.location.assign(destination.href);
                    return;
                }
            }
            var captcha = document.getElementById('captcha_image');
            if (captcha) captcha.src = 'captcha.php?rand=' + Math.random();
            window.alert(response || field.dataset.requestError);
        };
        xhr.onerror = xhr.ontimeout = function () {
            finish();
            window.alert(field.dataset.requestError);
        };
        xhr.send(data);
    }, true);
}());
