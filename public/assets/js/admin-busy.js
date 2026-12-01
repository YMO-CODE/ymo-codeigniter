/*
 * Busy feedback for every CRM page (loaded by layout/admin.php).
 *
 * - Any normal form submit: the tapped button shows a spinner + "Sending…/Saving…" and
 *   is disabled, a thin progress bar runs at the top, and a second tap is ignored.
 * - Any normal link navigation: the progress bar runs (and a tapped .btn link dims).
 * - Forms/links that handle themselves with JavaScript (preventDefault) are left alone.
 * - Opt out with data-no-busy on a form, button or link; set your own text with data-busy-text.
 * - Downloads (no page change) and the back button restore the buttons.
 */
(function () {
    'use strict';
    if (window.__ymoBusy) { return; }
    window.__ymoBusy = true;

    var css = ''
        + '#ymo-busy-bar{position:fixed;top:0;left:0;height:3px;width:0;z-index:2000;background:var(--ymo-primary,#3a6f37);'
        + 'box-shadow:0 0 6px rgba(0,0,0,.2);transition:width .25s ease,opacity .3s ease;opacity:0;pointer-events:none}'
        + '#ymo-busy-bar.on{opacity:1}'
        + '.ymo-busy-btn{pointer-events:none;opacity:.85}'
        + '.ymo-busy-btn .ymo-busy-spin{display:inline-block;width:1em;height:1em;margin-right:.45em;vertical-align:-.15em;'
        + 'border:2px solid currentColor;border-right-color:transparent;border-radius:50%;animation:ymo-busy-spin .7s linear infinite}'
        + 'a.ymo-busy-link{opacity:.6;pointer-events:none}'
        + '@keyframes ymo-busy-spin{to{transform:rotate(360deg)}}';
    var style = document.createElement('style');
    style.textContent = css;
    document.head.appendChild(style);

    var bar = null, barTimer = null, width = 0;
    function startBar() {
        if (!bar) {
            bar = document.createElement('div');
            bar.id = 'ymo-busy-bar';
            document.body.appendChild(bar);
        }
        clearInterval(barTimer);
        width = 8;
        bar.style.width = width + '%';
        bar.classList.add('on');
        barTimer = setInterval(function () {
            width += (90 - width) * 0.08; // creeps towards 90% until the next page loads
            bar.style.width = width + '%';
        }, 200);
    }
    function stopBar() {
        clearInterval(barTimer);
        if (bar) {
            bar.style.width = '100%';
            setTimeout(function () { if (bar) { bar.classList.remove('on'); bar.style.width = '0'; } }, 250);
        }
    }

    function busyLabel(el) {
        if (el.getAttribute('data-busy-text')) { return el.getAttribute('data-busy-text'); }
        var t = (el.textContent || el.value || '').replace(/\s+/g, ' ').trim().toLowerCase();
        if (/whatsapp|send|share|remind|notify|request/.test(t)) { return 'Sending…'; }
        if (/delete|remove|cancel|void|discard/.test(t)) { return 'Removing…'; }
        if (/sign in|log in|login/.test(t)) { return 'Signing in…'; }
        if (/upload|import|photo/.test(t)) { return 'Uploading…'; }
        if (/create|add|new|raise|book|start/.test(t)) { return 'Creating…'; }
        if (/search|find|filter|apply/.test(t)) { return 'Searching…'; }
        if (/save|update|change|mark|approve|complete|deliver|confirm|done/.test(t)) { return 'Saving…'; }
        return 'Please wait…';
    }

    var busyButtons = [];
    function setBusy(btn) {
        if (!btn || btn.classList.contains('ymo-busy-btn')) { return; }
        btn.dataset.ymoBusyHtml = btn.tagName === 'INPUT' ? btn.value : btn.innerHTML;
        btn.style.minWidth = btn.offsetWidth + 'px';
        btn.classList.add('ymo-busy-btn');
        btn.setAttribute('aria-busy', 'true');
        var label = busyLabel(btn);
        if (btn.tagName === 'INPUT') {
            btn.value = label;
        } else {
            btn.innerHTML = '<span class="ymo-busy-spin" aria-hidden="true"></span>' + label;
        }
        // Disable after the browser has read the form (a disabled submitter is not sent).
        setTimeout(function () { btn.disabled = true; }, 0);
        busyButtons.push(btn);
    }
    function clearBusy() {
        busyButtons.forEach(function (btn) {
            if (btn.dataset.ymoBusyHtml !== undefined) {
                if (btn.tagName === 'INPUT') { btn.value = btn.dataset.ymoBusyHtml; } else { btn.innerHTML = btn.dataset.ymoBusyHtml; }
                delete btn.dataset.ymoBusyHtml;
            }
            btn.disabled = false;
            btn.classList.remove('ymo-busy-btn');
            btn.removeAttribute('aria-busy');
            btn.style.minWidth = '';
        });
        busyButtons = [];
        document.querySelectorAll('form[data-ymo-busy]').forEach(function (f) { f.removeAttribute('data-ymo-busy'); });
        document.querySelectorAll('a.ymo-busy-link').forEach(function (a) { a.classList.remove('ymo-busy-link'); });
        stopBar();
    }

    // Track the button that was actually tapped (older browsers lack e.submitter).
    var lastSubmitter = null;
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('button, input[type=submit], input[type=image]');
        if (b && b.form && (b.type === 'submit' || b.type === 'image' || (b.tagName === 'BUTTON' && !b.getAttribute('type')))) {
            lastSubmitter = b;
        }
    }, true);

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || !form || form.tagName !== 'FORM') { return; } // confirm cancelled, or JS handles it
        if (form.hasAttribute('data-no-busy') || (form.getAttribute('target') || '') === '_blank') { return; }
        if (form.hasAttribute('data-ymo-busy')) { e.preventDefault(); return; } // second tap
        var btn = e.submitter || (lastSubmitter && lastSubmitter.form === form ? lastSubmitter : null)
            || form.querySelector('button[type=submit], button:not([type]), input[type=submit]');
        if (btn && btn.hasAttribute('data-no-busy')) { return; }
        form.setAttribute('data-ymo-busy', '1');
        setBusy(btn);
        startBar();
        // Downloads (PDF, CSV) keep the page: give the buttons back.
        setTimeout(clearBusy, 15000);
    });

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.hasAttribute('data-no-busy') || a.hasAttribute('download')) { return; }
        if ((a.getAttribute('target') || '') === '_blank' || a.getAttribute('data-bs-toggle')) { return; }
        var href = a.getAttribute('href') || '';
        if (href === '' || href.charAt(0) === '#' || /^(javascript|tel|mailto|sms|whatsapp|upi|intent):/i.test(href)) { return; }
        var url;
        try { url = new URL(a.href, location.href); } catch (err) { return; }
        if (url.origin !== location.origin) { return; }
        if (url.pathname === location.pathname && url.search === location.search && url.hash) { return; } // same-page anchor
        if (/\.(pdf|csv|xlsx?|zip|jpe?g|png)(\?|$)/i.test(url.pathname) || /\/(pdf|print|export)(\/|$|\?)/i.test(url.pathname)) { return; }
        if (a.classList.contains('btn') || a.classList.contains('md-btn')) { a.classList.add('ymo-busy-link'); }
        startBar();
        setTimeout(clearBusy, 15000);
    });

    // Back/forward cache: never come back to a page with stuck spinners.
    window.addEventListener('pageshow', function (e) { if (e.persisted) { clearBusy(); } });
})();
