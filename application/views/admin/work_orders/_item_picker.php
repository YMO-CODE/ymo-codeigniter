<?php defined('BASEPATH') OR exit('No direct script access allowed');
/*
 * OkMechanic-style item picker, shared by the work order and the estimate screens.
 *  - "+ Add" on Services / Spare parts opens a full-screen list of Items (search on top).
 *  - Tapping an item opens the "Add service to Work order" dialog: Rate, Qty, Disc, Tax %, Inclusive of tax.
 *  - The same dialog edits a line (⋮ → Edit).
 * Expects: $base (admin URL of the work order / estimate, no trailing slash), $noun ('Work order' | 'Estimate'),
 *          optional $tech_list (work order only), $ask (TRUE shows "Ask customer first").
 * Buttons that open it: [data-ok-pick="service|part"]; [data-ok-edit='{json line}'].
 */
$tech_list = isset($tech_list) ? $tech_list : array();
$ask = !empty($ask);
?>
<div class="modal fade ok-pick" id="okPick" tabindex="-1" aria-label="Pick an item">
  <div class="modal-dialog modal-fullscreen-md-down modal-dialog-scrollable modal-lg">
    <div class="modal-content">
      <div class="ok-pick-head">
        <button type="button" class="okw-icon" data-bs-dismiss="modal" aria-label="Back"><span class="mi">arrow_back</span></button>
        <input type="search" id="okPickQ" placeholder="Type here" autocomplete="off" aria-label="Search items">
      </div>
      <div class="modal-body p-0"><div class="ok-pick-list" id="okPickList"></div></div>
      <button type="button" class="ok-pick-fab" id="okPickNew"><span class="mi">add</span><span id="okPickNewL">Service</span></button>
    </div>
  </div>
</div>

<div class="modal fade ok-dlg" id="okItem" tabindex="-1" aria-labelledby="okItemT">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <?= form_open($base.'/lines/add', array('id' => 'okItemF', 'autocomplete' => 'off')); ?>
      <div class="modal-header pb-1"><h5 class="modal-title" id="okItemT">Add service to <?= html_escape($noun); ?></h5></div>
      <div class="modal-body pt-1">
        <input type="hidden" name="type" value="service">
        <input type="hidden" name="catalog_item_id" value="">
        <div class="ok-fld"><label>Name *</label><input name="name" maxlength="255" required></div>
        <div class="ok-desc" id="okItemD"></div>
        <input type="hidden" name="description" value="">
        <div class="ok-grid3">
          <div class="ok-fld"><label>Rate *</label><input name="rate" type="number" step="0.01" min="0" inputmode="decimal" required></div>
          <div class="ok-fld"><label>Qty *</label><input name="qty" type="number" step="0.01" min="0.01" inputmode="decimal" value="1" required></div>
          <div class="ok-fld"><label>Disc %</label><input name="discount_pct" type="number" step="0.01" min="0" max="100" inputmode="decimal" placeholder="Di…"></div>
        </div>
        <div class="ok-grid2">
          <div class="ok-fld"><label>Tax %</label><input name="tax_pct" type="number" step="0.01" min="0" max="28" inputmode="decimal"></div>
          <label class="ok-switch form-switch ps-0"><span id="okInclL">Inclusive of tax</span>
            <input type="hidden" name="tax_inclusive" value="1">
            <input class="form-check-input" type="checkbox" role="switch" id="okIncl" checked></label>
        </div>
        <a class="small text-decoration-none" data-bs-toggle="collapse" href="#okItemMore" role="button">Additional details <span class="mi mi-sm">expand_more</span></a>
        <div class="collapse" id="okItemMore"><div class="pt-3">
          <div class="ok-fld"><label>Description</label><textarea name="description_edit" rows="2" maxlength="2000"></textarea></div>
          <?php if ($tech_list): ?>
          <div class="ok-fld"><label>Technician</label><select name="technician_id"><option value="">—</option><?php foreach ($tech_list as $t): ?><option value="<?= (int) $t['id']; ?>"><?= html_escape($t['name']); ?></option><?php endforeach; ?></select></div>
          <?php endif; ?>
          <?php if ($ask): ?>
          <div class="ok-fld"><label>Customer approval</label><select name="approval"><?php foreach (Crm_work_order_model::APPROVAL as $k => $l): ?><option value="<?= $k; ?>"><?= $l; ?></option><?php endforeach; ?></select></div>
          <?php endif; ?>
        </div></div>
      </div>
      <div class="modal-footer flex-column align-items-end gap-1 pt-0">
        <button class="btn btn-link" id="okItemGo">Add service to <?= html_escape($noun); ?></button>
        <button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancel</button>
      </div>
      <?= form_close(); ?>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var base = <?= json_encode($base); ?>, noun = <?= json_encode($noun); ?>, searchUrl = <?= json_encode(admin_url('job-cards/catalog-search')); ?>;
    var pickEl = document.getElementById('okPick'), itemEl = document.getElementById('okItem');
    if (!pickEl || !window.bootstrap) { return; }
    var pick = bootstrap.Modal.getOrCreateInstance(pickEl), dlg = bootstrap.Modal.getOrCreateInstance(itemEl);
    var q = document.getElementById('okPickQ'), list = document.getElementById('okPickList'), f = document.getElementById('okItemF');
    var incl = document.getElementById('okIncl'), inclL = document.getElementById('okInclL'), desc = document.getElementById('okItemD');
    var type = 'service', timer = null, seq = 0, cache = {};
    var colors = ['blue', 'teal', 'orange', 'purple', 'green', 'red', 'indigo', 'yellow'];
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function word() { return type === 'part' ? 'spare part' : 'service'; }
    function money(n) { return '&#8377;' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function setIncl(on) { incl.checked = !!on; f.tax_inclusive.value = on ? '1' : '0'; inclL.textContent = on ? 'Inclusive of tax' : 'Exclusive of tax'; }
    incl.addEventListener('change', function () { setIncl(incl.checked); });

    function render(items) {
        if (!items.length) { list.innerHTML = '<p class="text-muted p-3 mb-0">No data found. Tap <b>+ ' + (type === 'part' ? 'Spare part' : 'Service') + '</b> to add “' + esc(q.value) + '”.</p>'; return; }
        list.innerHTML = items.map(function (it, i) {
            var c = colors[(it.name.charCodeAt(0) || 0) % colors.length];
            var price = it.rate === null ? '<span class="text-muted small">price on job</span>' : money(it.rate);
            var sub = type === 'part' ? (it.code ? esc(it.code) : '') : (it.category ? esc(it.category) : 'Service');
            return '<button type="button" class="ok-pick-item" data-i="' + i + '"><span class="am-ico am-c-' + c + '">' + esc((it.name || '?').charAt(0).toUpperCase()) + '</span>'
                + '<span class="ok-pn">' + esc(it.name) + (sub ? '<br><span class="ok-pc">' + sub + '</span>' : '') + '</span><span class="ok-pp">' + price + '</span></button>';
        }).join('');
        list._items = items;
    }
    function search() {
        var key = type + '|' + q.value.trim();
        if (cache[key]) { render(cache[key]); return; }
        var my = ++seq;
        list.innerHTML = '<p class="text-muted p-3 mb-0">Loading…</p>';
        fetch(searchUrl + '?type=' + type + '&q=' + encodeURIComponent(q.value.trim()), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (my === seq) { cache[key] = d.items || []; render(cache[key]); } })
            .catch(function () { list.innerHTML = '<p class="text-danger p-3 mb-0">Could not load items. Check the connection.</p>'; });
    }
    q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 200); });

    function openDialog(data, isEdit) {
        f.action = isEdit ? base + '/lines/' + data.id + '/update' : base + '/lines/add';
        f.elements['type'].value = data.type || type;
        f.catalog_item_id.value = data.catalog_item_id || '';
        f.elements['name'].value = data.name || '';
        f.description.value = data.description || '';
        f.description_edit.value = data.description || '';
        desc.textContent = data.description || '';
        desc.hidden = !data.description;
        f.rate.value = data.rate === null || data.rate === undefined ? '' : data.rate;
        f.qty.value = data.qty || 1;
        f.discount_pct.value = data.discount_pct && Number(data.discount_pct) > 0 ? data.discount_pct : '';
        f.tax_pct.value = data.tax_pct === null || data.tax_pct === undefined ? '' : data.tax_pct;
        setIncl(data.tax_inclusive === undefined || data.tax_inclusive === null ? true : Number(data.tax_inclusive) === 1);
        if (f.technician_id) { f.technician_id.value = data.technician_id || ''; }
        if (f.approval) { f.approval.value = data.approval || 'approved'; }
        var w = (data.type || type) === 'part' ? 'spare part' : 'service';
        document.getElementById('okItemT').textContent = (isEdit ? 'Change ' + w : 'Add ' + w + ' to ' + noun);
        document.getElementById('okItemGo').textContent = isEdit ? 'Save' : 'Add ' + w + ' to ' + noun;
        pick.hide();
        dlg.show();
        setTimeout(function () { (f.rate.value === '' ? f.rate : f.qty).focus(); }, 350);
    }
    f.description_edit.addEventListener('input', function () { f.description.value = f.description_edit.value; });

    list.addEventListener('click', function (e) {
        var b = e.target.closest('.ok-pick-item'); if (!b) { return; }
        var it = list._items[+b.getAttribute('data-i')];
        openDialog({ type: type, catalog_item_id: it.id, name: it.name, description: it.description || '', rate: it.rate, tax_pct: it.tax_pct, tax_inclusive: it.tax_inclusive, qty: 1 }, false);
    });
    document.getElementById('okPickNew').addEventListener('click', function () {
        openDialog({ type: type, name: q.value.trim(), rate: '', tax_pct: 18, tax_inclusive: 1, qty: 1 }, false);
        setTimeout(function () { f.elements['name'].focus(); }, 380);
    });
    document.querySelectorAll('[data-ok-pick]').forEach(function (b) {
        b.addEventListener('click', function () {
            type = b.getAttribute('data-ok-pick') === 'part' ? 'part' : 'service';
            document.getElementById('okPickNewL').textContent = type === 'part' ? 'Spare part' : 'Service';
            q.value = '';
            search();
            pick.show();
        });
    });
    pickEl.addEventListener('shown.bs.modal', function () { if (window.matchMedia('(min-width: 768px)').matches) { q.focus(); } });
    document.querySelectorAll('[data-ok-edit]').forEach(function (b) {
        b.addEventListener('click', function (e) { e.preventDefault(); openDialog(JSON.parse(b.getAttribute('data-ok-edit')), true); });
    });
    f.addEventListener('submit', function () { var g = document.getElementById('okItemGo'); g.disabled = true; g.textContent = 'Saving…'; });
});
</script>
