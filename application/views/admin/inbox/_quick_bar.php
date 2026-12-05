<?php defined('BASEPATH') OR exit('No direct script access allowed');
/*
 * Quick replies above the WhatsApp reply box: Sir / Ma'am switch, a row of shortcut chips,
 * and "/" typed at the start of the box to search them. Picking one fills the box; nothing is sent.
 * Expects: $quick (rows), $qr_vars (name, car, ro), $phone.
 */
if (!$quick) { return; } ?>
<div class="qr-bar mb-2">
    <div class="btn-group btn-group-sm flex-shrink-0" role="group" aria-label="Address the customer as">
        <input type="radio" class="btn-check" name="qr_sir" id="qrSir" value="sir" autocomplete="off" checked>
        <label class="btn btn-outline-secondary" for="qrSir">Sir</label>
        <input type="radio" class="btn-check" name="qr_sir" id="qrMam" value="ma'am" autocomplete="off">
        <label class="btn btn-outline-secondary" for="qrMam">Ma'am</label>
    </div>
    <div class="qr-chips">
        <?php foreach ($quick as $q): ?>
            <button type="button" class="qr-chip" data-id="<?= (int) $q['id']; ?>" title="<?= html_escape($q['body']); ?>">/<?= html_escape($q['shortcut']); ?></button>
        <?php endforeach; ?>
        <a class="qr-chip qr-edit-link" href="<?= admin_url('inbox/quick-replies'); ?>" title="Add or change quick replies"><span class="mi mi-sm">edit</span></a>
    </div>
</div>
<div class="qr-pop list-group shadow-sm" id="qrPop" hidden></div>
<style>
.qr-bar { display: flex; gap: .5rem; align-items: center; }
.qr-chips { display: flex; gap: .35rem; overflow-x: auto; scrollbar-width: none; flex: 1 1 auto; min-width: 0; }
.qr-chips::-webkit-scrollbar { display: none; }
.qr-chip { flex: 0 0 auto; border: 1px solid #cfd6de; background: #fff; border-radius: 1rem; padding: .2rem .65rem; font-size: .8rem; color: #1f4fbf; text-decoration: none; line-height: 1.4; }
.qr-chip:hover { background: #eef3fd; }
.qr-pop { position: absolute; bottom: 100%; left: 1rem; right: 1rem; max-height: 16rem; overflow: auto; z-index: 20; }
.qr-pop .list-group-item { font-size: .85rem; }
.qr-pop .list-group-item.active code { color: #fff; }
</style>
<script>
// Runs after the page is built: the reply box comes after this bar.
document.addEventListener('DOMContentLoaded', function () {
    var Q = <?= json_encode(array_map(function ($q) { return array('id' => (int) $q['id'], 's' => $q['shortcut'], 'b' => $q['body']); }, $quick)); ?>;
    var V = <?= json_encode($qr_vars); ?>, phone = <?= json_encode((string) $phone); ?>, useUrl = <?= json_encode(admin_url('inbox/quick-replies/used')); ?>;
    var box = document.querySelector('textarea[name="body"]'), pop = document.getElementById('qrPop');
    if (!box) { return; }
    box.closest('footer').style.position = 'relative';
    // Sir / Ma'am remembered per chat on this device.
    var key = 'ymo_qr_sir_' + phone;
    try { if (localStorage.getItem(key) === "ma'am") { document.getElementById('qrMam').checked = true; } } catch (e) {}
    document.querySelectorAll('input[name="qr_sir"]').forEach(function (r) {
        r.addEventListener('change', function () {
            try { localStorage.setItem(key, r.value); } catch (e) {}
            // A quick reply already in the box (not edited since) switches too.
            if (last && box.getAttribute('data-qr') === '1') { box.value = fill(last.b); }
        });
    });
    function fill(t) {
        var sir = document.getElementById('qrMam').checked ? "ma'am" : 'sir';
        t = t.replace(/\{sir\}/g, sir).replace(/\{Sir\}/g, sir.charAt(0).toUpperCase() + sir.slice(1));
        ['name', 'car', 'ro'].forEach(function (k) { t = t.replace(new RegExp('\\{' + k + '\\}', 'g'), V[k] || ''); });
        // "Hello , your car  is ready" → tidy the gaps an empty value leaves.
        return t.replace(/ +([,.!?])/g, '$1').replace(/ {2,}/g, ' ').replace(/\( *\)/g, '');
    }
    var last = null;
    function use(q) {
        last = q;
        box.value = fill(q.b);
        box.setAttribute('data-qr', '1');
        pop.hidden = true;
        box.focus(); box.setSelectionRange(box.value.length, box.value.length);
        // Usage count only. No CSRF token here: the form keeps it for the real send (tokens change on every POST).
        try { var fd = new FormData(); fd.append('id', q.id); navigator.sendBeacon && navigator.sendBeacon(useUrl, fd); } catch (e) {}
    }
    document.querySelectorAll('.qr-chip[data-id]').forEach(function (b) {
        b.addEventListener('click', function () { var id = +b.getAttribute('data-id'); use(Q.filter(function (q) { return q.id === id; })[0]); });
    });
    var sel = 0, shown = [];
    function render() {
        pop.innerHTML = shown.map(function (q, i) {
            var d = document.createElement('div'); d.textContent = fill(q.b);
            return '<button type="button" class="list-group-item list-group-item-action' + (i === sel ? ' active' : '') + '" data-i="' + i + '"><code>/' + q.s + '</code> ' + d.innerHTML.replace(/\n/g, ' ') + '</button>';
        }).join('');
        pop.hidden = !shown.length;
    }
    box.addEventListener('input', function () {
        box.removeAttribute('data-qr');
        var m = box.value.match(/^\/([a-z0-9_-]*)$/i);
        if (!m) { pop.hidden = true; shown = []; return; }
        var t = m[1].toLowerCase();
        shown = Q.filter(function (q) { return q.s.indexOf(t) === 0; }).concat(Q.filter(function (q) { return q.s.indexOf(t) > 0 || (t && q.b.toLowerCase().indexOf(t) >= 0 && q.s.indexOf(t) !== 0); })).slice(0, 8);
        sel = 0; render();
    });
    box.addEventListener('keydown', function (e) {
        if (pop.hidden || !shown.length) { return; }
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); sel = (sel + (e.key === 'ArrowDown' ? 1 : shown.length - 1)) % shown.length; render(); }
        else if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); use(shown[sel]); }
        else if (e.key === 'Escape') { pop.hidden = true; }
    });
    pop.addEventListener('click', function (e) { var b = e.target.closest('[data-i]'); if (b) { use(shown[+b.getAttribute('data-i')]); } });
});
</script>
