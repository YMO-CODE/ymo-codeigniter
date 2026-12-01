<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** @var array $wo @var array $insp @var array $sections @var array $counts @var bool $can_edit @var bool $can_reopen @var string $report_url */
$car = trim(($wo['vehicle_make'] ?? '').' '.($wo['vehicle_variant'] ?? ''));
$checked = $counts['total'] - $counts['unchecked'];
$short = array('ok' => 'OK', 'soon' => 'Soon', 'now' => 'Now', 'na' => 'N/A');
?>
<style>
.insp-head .insp-prog { height: 8px; border-radius: 6px; background: #e8ece9; overflow: hidden; }
.insp-head .insp-prog > span { display: block; height: 100%; background: #2d6a4f; transition: width .2s; }
.insp-chip { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 99px; font-size: 13px; font-weight: 600; margin: 2px 4px 2px 0; }
.insp-chip.ok { background: #d1fae5; color: #065f46; } .insp-chip.soon { background: #fef3c7; color: #92400e; }
.insp-chip.now { background: #fee2e2; color: #991b1b; } .insp-chip.un { background: #eef0ef; color: #4b5563; }
.insp-sec > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: 8px; padding: 12px 14px; font-weight: 700; }
.insp-sec > summary::-webkit-details-marker { display: none; }
.insp-sec > summary .insp-sec-count { margin-left: auto; font-weight: 500; font-size: 13px; color: #5f6b66; }
.insp-sec[open] > summary { border-bottom: 1px solid #eef0ef; }
.insp-item { padding: 10px 14px; border-bottom: 1px solid #f1f3f2; }
.insp-item:last-child { border-bottom: 0; }
.insp-item .insp-label { font-weight: 600; font-size: 15px; margin-bottom: 6px; }
.insp-seg { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; }
.insp-seg input { position: absolute; opacity: 0; pointer-events: none; }
.insp-seg label { text-align: center; padding: 9px 2px; border: 1.5px solid #d6dbd8; border-radius: 10px; font-weight: 700; font-size: 14px; cursor: pointer; user-select: none; background: #fff; color: #374151; }
.insp-seg input:checked + label.r-ok { background: #16a34a; border-color: #16a34a; color: #fff; }
.insp-seg input:checked + label.r-soon { background: #f59e0b; border-color: #f59e0b; color: #fff; }
.insp-seg input:checked + label.r-now { background: #dc2626; border-color: #dc2626; color: #fff; }
.insp-seg input:checked + label.r-na { background: #6b7280; border-color: #6b7280; color: #fff; }
.insp-seg input:focus-visible + label { outline: 2px solid #2d6a4f; outline-offset: 2px; }
.insp-note { margin-top: 6px; width: 100%; max-width: none; }
.insp-ro .insp-row { display: flex; gap: 8px; align-items: baseline; padding: 8px 14px; border-bottom: 1px solid #f1f3f2; }
.insp-ro .insp-dot { width: 10px; height: 10px; border-radius: 50%; flex: none; margin-top: 4px; }
.insp-dot.ok { background: #16a34a; } .insp-dot.soon { background: #f59e0b; } .insp-dot.now { background: #dc2626; } .insp-dot.na, .insp-dot.un { background: #c4c9c6; }
.insp-save { font-size: 13px; color: #5f6b66; min-height: 1.2em; }
</style>

<div class="mb-2"><a href="<?= admin_url('job-cards/'.(int) $wo['id']); ?>"><span class="mi mi-sm">arrow_back</span> <?= html_escape($wo['ro_number']); ?></a></div>

<div class="ymo-card mb-3 insp-head">
    <div class="d-flex flex-wrap align-items-start gap-2">
        <div>
            <h2 class="h5 mb-1">Check-in inspection</h2>
            <div class="ymo-muted small"><?= html_escape($wo['ro_number']); ?><?= $wo['vehicle_number'] ? ' · '.html_escape($wo['vehicle_number']) : ''; ?><?= $car !== '' ? ' · '.html_escape($car) : ''; ?> · <?= html_escape((string) $wo['customer_name']); ?></div>
        </div>
        <span class="ms-auto badge <?= $insp['status'] === 'done' ? 'bg-success' : 'bg-secondary'; ?>"><?= $insp['status'] === 'done' ? 'Completed' : 'In progress'; ?></span>
    </div>
    <div class="mt-3 d-flex justify-content-between small"><span><b id="insp_checked"><?= $checked; ?></b> of <?= (int) $counts['total']; ?> checked</span><span class="insp-save" id="insp_save"></span></div>
    <div class="insp-prog mt-1"><span id="insp_bar" style="width: <?= $counts['total'] ? round(100 * $checked / $counts['total']) : 0; ?>%"></span></div>
    <div class="mt-2" id="insp_counts">
        <span class="insp-chip ok"><span data-c="ok"><?= (int) $counts['ok']; ?></span> OK</span>
        <span class="insp-chip soon"><span data-c="soon"><?= (int) $counts['soon']; ?></span> Soon</span>
        <span class="insp-chip now"><span data-c="now"><?= (int) $counts['now']; ?></span> Now</span>
        <?php if ($counts['na']): ?><span class="insp-chip un"><span data-c="na"><?= (int) $counts['na']; ?></span> N/A</span><?php endif; ?>
    </div>
    <?php if (!$can_edit): ?>
        <div class="mt-3 d-flex flex-wrap gap-2">
            <?php if ($insp['status'] === 'done' && $can_reopen): ?>
                <?php
                $insp_confirm = $insp['sent_at']
                    ? 'The report was already sent on '.date('j M, g:i A', strtotime($insp['sent_at'])).'. Send it again?'
                    : '';
                ?>
                <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/inspection/send'), array('class' => 'd-inline insp-send-form', 'data-insp-confirm' => $insp_confirm)); ?>
                    <button class="btn btn-primary btn-sm"><span class="mi mi-sm mi-leading">send</span><?= $insp['sent_at'] ? 'Send again on WhatsApp' : 'Send to customer on WhatsApp'; ?></button>
                <?= form_close(); ?>
            <?php endif; ?>
            <?php if ($insp['status'] === 'done'): ?>
                <a class="btn btn-outline-secondary btn-sm" href="<?= html_escape($report_url); ?>" target="_blank" rel="noopener"><span class="mi mi-sm mi-leading">open_in_new</span>Customer report</a>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="insp_copy" data-url="<?= html_escape($report_url); ?>"><span class="mi mi-sm mi-leading">content_copy</span>Copy link</button>
            <?php endif; ?>
            <?php if ($can_reopen): ?>
                <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/inspection/reopen'), array('class' => 'd-inline')); ?>
                    <button class="btn btn-link btn-sm">Reopen to change</button>
                <?= form_close(); ?>
            <?php endif; ?>
        </div>
        <?php if ($insp['sent_at']): ?>
            <?php
            $ws = isset($wa_status) && is_array($wa_status) ? $wa_status : NULL;
            $ws_label = array('sent' => array('Sent, waiting for delivery', 'ymo-muted'), 'delivered' => array('Delivered', 'text-success'),
                'read' => array('Read by the customer', 'text-success'), 'failed' => array('Not delivered', 'text-danger'));
            $ws_code = $ws && $ws['status'] === 'failed' && preg_match('/\b(13\d{4})\b/', (string) $ws['error'], $m) ? $m[1] : '';
            $ws_why = array(
                '131049' => 'WhatsApp blocked it to limit business messages to this number. Copy the link and share it yourself, or ask the customer to message us first.',
                '131026' => 'This number cannot receive WhatsApp messages. Copy the link and share it another way.',
                '131047' => 'More than 24 hours since the customer last messaged us. Try again once the new template is approved.',
            );
            ?>
            <div class="small mt-2">
                <span class="ymo-muted">Sent to the customer <?= date('j M, g:i A', strtotime($insp['sent_at'])); ?>.</span>
                <?php if ($ws && isset($ws_label[$ws['status']])): ?>
                    <span class="fw-semibold <?= $ws_label[$ws['status']][1]; ?>"><span class="mi mi-sm mi-leading"><?= $ws['status'] === 'failed' ? 'error' : ($ws['status'] === 'sent' ? 'schedule' : 'done_all'); ?></span><?= $ws_label[$ws['status']][0]; ?></span>
                    <?php if ($ws['status'] === 'failed'): ?>
                        <div class="text-danger mt-1"><?= html_escape(isset($ws_why[$ws_code]) ? $ws_why[$ws_code] : ('WhatsApp error: '.mb_strimwidth((string) $ws['error'], 0, 160, '…'))); ?></div>
                    <?php elseif ($ws['status'] === 'sent'): ?>
                        <a href="" class="ms-1">Refresh</a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($can_edit): ?>
<?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/inspection'), array('id' => 'insp_form')); ?>
    <p class="small ymo-muted mb-2">Tap one per point: <b>OK</b>, <b>Soon</b> (keep an eye on it), <b>Now</b> (needs repair now) or <b>N/A</b>. Add a note for Soon / Now. Changes save as you go.</p>
    <?php $i = 0; foreach ($sections as $section => $items): $i++;
        $done = count(array_filter($items, function ($it) { return $it['rating'] !== NULL && $it['rating'] !== ''; })); ?>
    <details class="ymo-card p-0 mb-2 insp-sec" <?= $done < count($items) && $i <= 8 ? 'open' : ''; ?>>
        <summary><span class="mi mi-sm">checklist</span><?= html_escape($section); ?><span class="insp-sec-count"><span data-sec-done><?= $done; ?></span>/<?= count($items); ?></span></summary>
        <div class="px-3 pt-2"><button type="button" class="btn btn-sm btn-outline-success insp-rest-ok">Mark the rest OK</button></div>
        <?php foreach ($items as $it): $id = (int) $it['id']; ?>
        <div class="insp-item" data-item="<?= $id; ?>">
            <div class="insp-label"><?= html_escape($it['label']); ?></div>
            <div class="insp-seg" role="radiogroup" aria-label="<?= html_escape($it['label']); ?>">
                <?php foreach ($short as $k => $lbl): ?>
                    <input type="radio" name="rating[<?= $id; ?>]" id="r<?= $id.$k; ?>" value="<?= $k; ?>" <?= $it['rating'] === $k ? 'checked' : ''; ?>>
                    <label for="r<?= $id.$k; ?>" class="r-<?= $k; ?>"><?= $lbl; ?></label>
                <?php endforeach; ?>
            </div>
            <input class="form-control form-control-sm insp-note" name="note[<?= $id; ?>]" maxlength="255" placeholder="Note (what you found)" value="<?= html_escape((string) $it['note']); ?>" <?= in_array($it['rating'], array('soon', 'now'), TRUE) || $it['note'] ? '' : 'hidden'; ?>>
        </div>
        <?php endforeach; ?>
    </details>
    <?php endforeach; ?>

    <div class="ymo-card mb-3">
        <label class="form-label fw-semibold" for="insp_notes">Other remarks (customer can see these)</label>
        <textarea class="form-control" id="insp_notes" name="notes" rows="3" maxlength="2000" placeholder="e.g. Customer says AC is weak on long drives."><?= html_escape((string) $insp['notes']); ?></textarea>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-4">
        <button class="btn btn-outline-secondary" name="save" value="1">Save</button>
        <button class="btn btn-primary" name="complete" value="1" id="insp_complete"><span class="mi mi-sm mi-leading">task_alt</span>Complete inspection</button>
    </div>
<?= form_close(); ?>
<?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/inspection/discard'), array('class' => 'mb-4', 'onsubmit' => "return confirm('Throw away this inspection and start again later?');")); ?>
    <button class="btn btn-link btn-sm text-danger p-0">Discard this inspection</button>
<?= form_close(); ?>
<?php else: ?>
    <?php if ($insp['notes']): ?><div class="ymo-card mb-3"><div class="fw-semibold mb-1">Remarks</div><div style="white-space: pre-line"><?= html_escape($insp['notes']); ?></div></div><?php endif; ?>
    <?php foreach ($sections as $section => $items): ?>
    <div class="ymo-card p-0 mb-2 insp-ro">
        <div class="px-3 py-2 fw-bold border-bottom"><?= html_escape($section); ?></div>
        <?php foreach ($items as $it): $r = $it['rating'] ?: 'un'; ?>
            <div class="insp-row"><span class="insp-dot <?= $r; ?>"></span><div><?= html_escape($it['label']); ?> <span class="ymo-muted small">· <?= $r === 'un' ? 'Not checked' : Crm_inspection_model::RATINGS[$r]; ?></span><?= $it['note'] ? '<div class="small">'.html_escape($it['note']).'</div>' : ''; ?></div></div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<script>
(function () {
    var copy = document.getElementById('insp_copy');
    if (copy) {
        copy.addEventListener('click', function () {
            var url = copy.getAttribute('data-url');
            (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () {
                copy.lastChild.textContent = 'Copied';
            }, function () { window.prompt('Copy this link', url); });
        });
    }
    var form = document.getElementById('insp_form');
    if (!form) { return; }
    var status = document.getElementById('insp_save');
    var total = <?= (int) $counts['total']; ?>;
    var pending = {}, timer = null, busy = false;

    function csrfInput() { return form.querySelector('input[type=hidden][name="<?= $this->security->get_csrf_token_name(); ?>"]'); }

    function counts() {
        var c = { ok: 0, soon: 0, now: 0, na: 0 }, done = 0;
        form.querySelectorAll('.insp-seg input:checked').forEach(function (i) { c[i.value]++; done++; });
        document.getElementById('insp_checked').textContent = done;
        document.getElementById('insp_bar').style.width = (total ? Math.round(100 * done / total) : 0) + '%';
        document.querySelectorAll('#insp_counts [data-c]').forEach(function (el) { el.textContent = c[el.getAttribute('data-c')]; });
        form.querySelectorAll('.insp-sec').forEach(function (sec) {
            sec.querySelector('[data-sec-done]').textContent = sec.querySelectorAll('.insp-seg input:checked').length;
        });
        return done;
    }

    function flush() {
        if (busy) { timer = setTimeout(flush, 400); return; }
        var keys = Object.keys(pending);
        if (!keys.length) { return; }
        var fd = new FormData();
        var tok = csrfInput();
        if (tok) { fd.append(tok.name, tok.value); }
        keys.forEach(function (k) { fd.append(k, pending[k]); });
        pending = {};
        busy = true;
        status.textContent = 'Saving…';
        fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (j) {
                if (j.csrf && tok) { tok.value = j.csrf.hash; }
                status.textContent = 'Saved';
            })
            .catch(function () {
                keys.forEach(function (k) { if (!(k in pending)) { pending[k] = (form.elements[k] && form.elements[k].value) || ''; } });
                status.textContent = 'Not saved yet – check the connection; tap Save to retry';
            })
            .then(function () { busy = false; });
    }

    function queue(name, value) {
        pending[name] = value;
        status.textContent = 'Saving…';
        clearTimeout(timer);
        timer = setTimeout(flush, 700);
    }

    form.addEventListener('change', function (e) {
        var t = e.target;
        if (t.type === 'radio' && t.name.indexOf('rating[') === 0) {
            var item = t.closest('.insp-item');
            var note = item.querySelector('.insp-note');
            if (t.value === 'soon' || t.value === 'now') { note.hidden = false; }
            else if (!note.value) { note.hidden = true; }
            queue(t.name, t.value);
            counts();
        } else if (t.name && (t.name.indexOf('note[') === 0 || t.name === 'notes')) {
            queue(t.name, t.value);
        }
    });

    form.querySelectorAll('.insp-rest-ok').forEach(function (btn) {
        btn.addEventListener('click', function () {
            btn.closest('.insp-sec').querySelectorAll('.insp-item').forEach(function (item) {
                if (!item.querySelector('.insp-seg input:checked')) {
                    var ok = item.querySelector('input[value="ok"]');
                    ok.checked = true;
                    queue(ok.name, 'ok');
                }
            });
            counts();
        });
    });

    document.getElementById('insp_complete').addEventListener('click', function (e) {
        var left = total - counts();
        if (left > 0 && !confirm(left + ' point' + (left > 1 ? 's are' : ' is') + ' not checked yet. Complete anyway?')) {
            e.preventDefault();
        }
    });
    // A save in flight refreshes the form's security token; wait for it before a normal submit.
    form.addEventListener('submit', function (e) {
        if (!busy) { pending = {}; clearTimeout(timer); return; }
        e.preventDefault();
        var btn = e.submitter;
        var wait = setInterval(function () {
            if (busy) { return; }
            clearInterval(wait);
            pending = {};
            clearTimeout(timer);
            if (btn) { var h = document.createElement('input'); h.type = 'hidden'; h.name = btn.name; h.value = btn.value; form.appendChild(h); }
            form.submit();
        }, 150);
    });
    window.addEventListener('beforeunload', function () { if (Object.keys(pending).length) { flush(); } });
})();
</script>

<script>
(function () {
    document.querySelectorAll('.insp-send-form').forEach(function (form) {
        // Spinner, "Sending…" and the double-tap guard come from assets/js/admin-busy.js.
        form.addEventListener('submit', function (e) {
            var msg = form.getAttribute('data-insp-confirm');
            if (msg && !form.hasAttribute('data-ymo-busy') && !window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });
})();
</script>
