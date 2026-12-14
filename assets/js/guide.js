(function () {
    var status = document.getElementById('a11yquiz-copy-status');

    function announce(msg) {
        if (!status) return;
        status.textContent = '';
        setTimeout(function () { status.textContent = msg; }, 50);
    }

    function fallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        return ok;
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.a11yquiz-copy');
        if (!btn) return;
        var text = btn.getAttribute('data-copy');
        var label = btn.textContent;

        function done(ok) {
            if (ok) {
                btn.textContent = 'Copied';
                btn.classList.add('is-copied');
                announce('Copied ' + text);
                setTimeout(function () { btn.textContent = label; btn.classList.remove('is-copied'); }, 2000);
            } else {
                announce('Copy failed. Select the text and copy it manually.');
            }
        }

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { done(true); }, function () { done(fallbackCopy(text)); });
        } else {
            done(fallbackCopy(text));
        }
    });
})();
