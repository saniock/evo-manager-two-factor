(function () {
    'use strict';

    var codes = document.getElementById('recovery-codes');
    var actions = document.getElementById('recovery-actions');
    var status = document.getElementById('recovery-status');
    var copy = document.getElementById('copy-recovery-codes');
    var download = document.getElementById('download-recovery-codes');
    if (!codes || !actions || !status || !copy || !download) return;

    function text() {
        return codes.textContent.trim() + '\n';
    }

    // Clipboard API can be unavailable or denied in an embedded manager page.
    function legacyCopy(value) {
        var input = document.createElement('textarea');
        input.value = value;
        input.readOnly = true;
        input.style.cssText = 'position:fixed;left:0;top:0;opacity:0';
        document.body.appendChild(input);
        try {
            input.select();
            return document.execCommand('copy');
        } finally {
            input.remove();
            copy.focus();
        }
    }

    copy.addEventListener('click', async function () {
        copy.disabled = true;
        status.textContent = '';
        try {
            try {
                await navigator.clipboard.writeText(text());
            } catch (error) {
                if (!legacyCopy(text())) throw error;
            }
            status.textContent = actions.dataset.copied;
        } catch (error) {
            var range = document.createRange();
            range.selectNodeContents(codes);
            var selection = window.getSelection();
            if (selection) {
                selection.removeAllRanges();
                selection.addRange(range);
            }
            status.textContent = actions.dataset.copyFailed;
        } finally {
            copy.disabled = false;
        }
    });

    download.addEventListener('click', function () {
        var url;
        var link = document.createElement('a');
        status.textContent = '';
        try {
            url = URL.createObjectURL(new Blob([text()], {type: 'text/plain;charset=utf-8'}));
            link.href = url;
            link.download = 'evo-manager-2fa-recovery-codes.txt';
            document.body.appendChild(link);
            link.click();
        } catch (error) {
            status.textContent = actions.dataset.downloadFailed;
        } finally {
            link.remove();
            // Keep the blob alive long enough for Safari to start the download.
            if (url) window.setTimeout(function () { URL.revokeObjectURL(url); }, 30000);
        }
    });

    actions.hidden = false;
}());
