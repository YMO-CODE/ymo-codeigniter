<?php defined('BASEPATH') OR exit('No direct script access allowed');
$S = Crm_estimate_model::STATUSES;
$base = admin_url('estimates/'.(int) $est['id']);
$edit = !empty($can_edit);
$mobile = substr(preg_replace('/\D/', '', (string) $est['customer_mobile']), -10);
$money = function ($v) { return '&#8377;'.number_format((float) $v, 2); };
$num = function ($v) { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); };
$by_type = array('service' => array(), 'part' => array());
foreach ($lines as $l) { $by_type[$l['type']][] = $l; }
$st = $est['status'];
$st_view = array(
    'draft'     => array('more_horiz', 'Pending', '#e6a100'),
    'sent'      => array('send', 'Estimate sent', '#1565c0'),
    'refused'   => array('thumb_down', 'Refused', '#e53935'),
    'approved'  => array('thumb_up', 'Approved', '#2e7d32'),
    'converted' => array('task_alt', 'Converted', '#00897b'),
);
$sv = $st_view[$st];
$st_at = $st === 'converted' ? $est['converted_at'] : (in_array($st, array('approved', 'refused'), TRUE) ? $est['responded_at'] : ($st === 'sent' ? $est['sent_at'] : $est['created_at']));
$car = trim($est['vehicle_number'].' • '.$est['vehicle_make'].' • '.$est['vehicle_variant'], ' •');
$wa_text = 'Hello '.$est['customer_name'].', here is the estimate '.$est['es_number'].' for your car '.$est['vehicle_number'].': '.Work_order_customer::rupees($est['grand_total']).'. Please open the link to see the details and approve: '.$link;
$fuel_txt = $est['fuel_pct'] !== NULL ? (int) $est['fuel_pct'].'%' : '--';
$workshops = (array) ($workshops ?? array());
$wsname = ($est['workshop'] !== '' && isset($workshops[$est['workshop']])) ? $workshops[$est['workshop']]['label'] : '';
?>
<div class="okw">
<div class="okw-top">
    <a class="okw-icon" href="<?= $est['work_order_id'] ? admin_url('job-cards/'.(int) $est['work_order_id']) : admin_url('estimates'); ?>" aria-label="Back"><span class="mi">arrow_back</span></a>
    <h2><?= html_escape($est['es_number']); ?></h2>
    <div class="okw-act">
        <a class="okw-icon" href="<?= $base.'/pdf'; ?>" target="_blank" title="Estimate PDF"><span class="mi">print</span></a>
        <?php if ($edit && in_array($st, array('approved', 'converted'), TRUE)): ?>
        <button class="okw-icon" type="button" data-bs-toggle="modal" data-bs-target="#esCopy" title="Copy to work order"><span class="mi">content_copy</span></button>
        <?php endif; ?>
        <?php if ($edit): ?>
        <div class="dropdown">
            <button class="okw-icon" type="button" data-bs-toggle="dropdown" aria-label="More"><span class="mi">more_vert</span></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <?php if ($st !== 'draft' && $st !== 'converted'): ?><li><?= form_open($base.'/status'); ?><input type="hidden" name="to" value="draft"><button class="dropdown-item">Back to draft</button><?= form_close(); ?></li><?php endif; ?>
                <li><?= form_open($base.'/delete', array('onsubmit' => "return confirm('Delete this estimate?".($st === 'converted' ? " Items already copied to the work order stay there." : "")."');")); ?><button class="dropdown-item text-danger"><span class="mi mi-sm mi-leading">delete</span>Delete estimate</button><?= form_close(); ?></li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($est['ro_number'])): ?>
<div class="text-end mb-2"><a class="ok-rochip" href="<?= admin_url('job-cards/'.(int) $est['work_order_id']); ?>"><span class="mi">assignment</span><?= html_escape($est['ro_number']); ?></a></div>
<?php endif; ?>

<?php $this->load->view('admin/partials/doc_delivery', array('ds' => $doc_send ?? NULL, 'label' => 'This estimate')); ?>

<div class="okc">
    <div class="ok-status">
        <span class="mi ok-sico" style="color:<?= $sv[2]; ?>"><?= $sv[0]; ?></span>
        <div><div class="ok-sl" style="color:<?= $sv[2]; ?>"><?= $sv[1]; ?></div><div class="ok-sd"><?= html_escape(date('D - d M Y h:i A', strtotime($st_at ?: $est['created_at']))); ?><?= $est['response_via'] === 'link' ? ' · by the customer' : ''; ?></div></div>
    </div>
</div>

<div class="okc">
    <div class="ok-cust">
        <div class="ok-av"><?= html_escape(mb_strtoupper(mb_substr(trim($est['customer_name']) ?: '?', 0, 1))); ?></div>
        <div class="flex-grow-1">
            <div class="ok-cn"><?= html_escape($est['customer_name']); ?></div>
            <div class="ok-cc"><?= html_escape($car); ?></div>
        </div>
        <?php if ($edit): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#esCust" aria-label="Change customer and car"><span class="mi">edit</span></button><?php endif; ?>
    </div>
    <?php if ($mobile !== ''): ?>
    <div class="ok-chips">
        <a class="c-call" href="tel:+91<?= $mobile; ?>"><span class="mi">call</span>Call</a>
        <a class="c-sms" href="sms:+91<?= $mobile; ?>"><span class="mi">sms</span>SMS</a>
        <a class="c-wa" href="https://wa.me/91<?= $mobile; ?>" target="_blank" rel="noopener"><span class="mi">chat</span>WhatsApp</a>
    </div>
    <?php endif; ?>
    <div class="ok-kv">
        <div class="ok-kvg"><div><div class="k">Workshop</div><div class="v"><?= $wsname !== '' ? html_escape($wsname) : '--'; ?></div></div></div>
        <?php if ($edit): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#esDetails" aria-label="Change workshop"><span class="mi">edit</span></button><?php endif; ?>
    </div>
    <div class="ok-kv">
        <div class="ok-kvg"><div><div class="k">Odometer</div><div class="v"><?= $est['odometer_km'] !== NULL ? number_format((int) $est['odometer_km']).' KMs' : '--'; ?></div></div><div><div class="k">Fuel indicator</div><div class="v"><?= $fuel_txt; ?></div></div></div>
        <?php if ($edit): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#esDetails" aria-label="Change"><span class="mi">edit</span></button><?php endif; ?>
    </div>
    <div class="ok-kv">
        <div class="ok-kvg"><div><div class="k">Customer remark</div><div class="v"><?= html_escape((string) $est['remark']) ?: '--'; ?></div></div></div>
        <?php if ($edit): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#esDetails" aria-label="Change"><span class="mi">edit</span></button><?php endif; ?>
    </div>
</div>

<div class="ok-out mb-3">
    <label for="esAdvisor">Supervisor</label>
    <select id="esAdvisor" <?= $edit ? '' : 'disabled'; ?> data-url="<?= $base.'/update'; ?>">
        <option value="">—</option>
        <?php foreach ($admins as $a): ?><option value="<?= (int) $a['id']; ?>" <?= (int) $est['advisor_id'] === (int) $a['id'] ? 'selected' : ''; ?>><?= html_escape($a['name']); ?></option><?php endforeach; ?>
    </select>
</div>

<div class="ok-link">
    <span class="mi">calculate</span>
    <div class="flex-grow-1"><div class="ok-lk-t">Estimate link</div><div class="ok-lk-s">Share it with the customer to get approval.</div></div>
    <button class="okw-icon" type="button" id="esCopyLink" title="Copy link"><span class="mi">content_copy</span></button>
    <div class="dropdown">
        <button class="okw-icon" type="button" data-bs-toggle="dropdown" aria-label="Share" title="Share"><span class="mi">share</span></button>
        <ul class="dropdown-menu dropdown-menu-end">
            <?php if ($edit): ?><li><?= form_open($base.'/send', array('onsubmit' => "return confirm('Send ".html_escape($est['es_number'])." to ".html_escape($est['customer_mobile'])." from the YMO WhatsApp number? They get the PDF with Approve / Call me buttons.');")); ?><button class="dropdown-item"><span class="mi mi-sm mi-leading text-success">send</span>Send on WhatsApp (YMO number)</button><?= form_close(); ?></li><?php endif; ?>
            <li><a class="dropdown-item" href="#" data-share-pdf="<?= $base.'/pdf'; ?>" data-name="<?= html_escape($est['es_number']); ?>.pdf"><span class="mi mi-sm mi-leading">ios_share</span>Share PDF</a></li>
            <li><a class="dropdown-item" href="<?= $base.'/pdf?dl=1'; ?>"><span class="mi mi-sm mi-leading">download</span>Download PDF</a></li>
        </ul>
    </div>
</div>
<?php if (!empty($est['wa_message_id']) && $est['sent_at']): ?><div class="small ymo-muted mb-3" style="margin-top:-.4rem">Sent on WhatsApp <?= html_escape(date('d M, h:i A', strtotime($est['sent_at']))); ?>. Approve / Call me taps update this estimate.</div><?php endif; ?>

<?php foreach (array('service' => array('Services', 'Action • Deed • Effort'), 'part' => array('Spare parts', 'Spare parts • Electrical • Lubricants')) as $type => $hd):
    $sub = 0.0; foreach ($by_type[$type] as $l) { if ((int) $l['selected']) { $sub += (float) $l['amount']; } } ?>
<div class="okc" id="<?= $type; ?>s">
    <div class="okc-h">
        <div><div class="okc-t"><?= $hd[0]; ?></div><div class="okc-s"><?= $hd[1]; ?></div></div>
        <?php if ($edit): ?><button type="button" class="ok-pill ok-fill" data-ok-pick="<?= $type; ?>"><span class="mi">add</span>Add</button><?php endif; ?>
    </div>
    <?php if ($by_type[$type]): ?>
    <div class="mt-2">
        <?php foreach ($by_type[$type] as $i => $l): $on = (int) $l['selected'] === 1; ?>
        <div class="ok-line <?= $on ? '' : 'ok-off ok-hidden-off d-none'; ?>">
            <?php if ($edit): ?>
            <?= form_open($base.'/lines/'.(int) $l['id'].'/toggle', array('class' => 'm-0')); ?><button class="ok-chk" title="<?= $on ? 'Leave out' : 'Include'; ?>"><span class="mi"><?= $on ? 'check_box' : 'check_box_outline_blank'; ?></span></button><?= form_close(); ?>
            <?php else: ?><span class="ok-chk"><?= $i + 1; ?></span><?php endif; ?>
            <div class="ok-ln">
                <div class="ok-lt"><b><?= html_escape($l['name']); ?></b><span><?= $money($l['amount']); ?></span></div>
                <div class="ok-ls"><?= $money($l['rate']); ?> * <?= $num($l['qty']); ?><?= (float) $l['discount_pct'] > 0 ? ' • '.$num($l['discount_pct']).'% off' : ''; ?><?= (float) $l['tax_pct'] > 0 ? ' • '.$num($l['tax_pct']).'% Tax '.((int) $l['tax_inclusive'] ? 'Incl.' : 'Excl.') : ''; ?></div>
                <?php if ($l['wo_line_id'] && !empty($est['ro_number'])): ?><div class="ok-tag text-success">on <?= html_escape($est['ro_number']); ?></div><?php endif; ?>
            </div>
            <?php if ($edit): ?>
            <div class="dropdown">
                <button class="ok-more" type="button" data-bs-toggle="dropdown" aria-label="More"><span class="mi">more_vert</span></button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="#" data-ok-edit="<?= html_escape(json_encode(array('id' => (int) $l['id'], 'type' => $l['type'], 'name' => $l['name'], 'description' => (string) $l['description'], 'rate' => (float) $l['rate'], 'qty' => (float) $l['qty'], 'discount_pct' => (float) $l['discount_pct'], 'tax_pct' => (float) $l['tax_pct'], 'tax_inclusive' => (int) $l['tax_inclusive']))); ?>">Edit</a></li>
                    <li><?= form_open($base.'/lines/'.(int) $l['id'].'/delete', array('onsubmit' => "return confirm('Remove this item?');")); ?><button class="dropdown-item text-danger">Remove</button><?= form_close(); ?></li>
                </ul>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php $n_off = count(array_filter($by_type[$type], function ($l) { return !(int) $l['selected']; })); if ($n_off && $edit): ?>
        <button type="button" class="btn btn-link btn-sm px-0 ymo-muted" data-es-show-off><span class="mi mi-sm mi-leading">visibility</span>Show <?= $n_off; ?> left-out item<?= $n_off > 1 ? 's' : ''; ?></button>
        <?php endif; ?>
    </div>
    <div class="ok-sub"><span>Subtotal</span><span><?= $money($sub); ?></span></div>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<div class="okc"><div class="ok-total"><span>Estimated amount</span><span class="v"><?= $money($est['grand_total']); ?></span></div>
    <?php if (count(array_filter($lines, function ($l) { return !(int) $l['selected']; }))): ?><div class="small ymo-muted mt-1">Left-out (unticked) items are hidden, not in the total and not copied to the work order.</div><?php endif; ?>
</div>

<?php if ($edit): ?>
<div class="ok-bar">
    <?php if ($st !== 'converted'): ?>
        <?php if ($st !== 'refused'): ?>
        <?= form_open($base.'/status', array('style' => 'flex:0 0 3.1rem', 'onsubmit' => "return confirm('Customer refused this estimate?');")); ?><input type="hidden" name="to" value="refused"><button class="ok-btn ok-round" title="Refused"><span class="mi">thumb_down</span></button><?= form_close(); ?>
        <?php endif; ?>
        <?php if ($st === 'approved'): ?>
        <button type="button" class="ok-btn ok-fill flex-grow-1" data-bs-toggle="modal" data-bs-target="#esCopy"><span class="mi">move_down</span>Copy to work order</button>
        <?php else: ?>
        <button type="button" class="ok-btn ok-fill flex-grow-1" data-bs-toggle="modal" data-bs-target="#esApprove"><span class="mi">thumb_up</span>Approved</button>
        <?php endif; ?>
    <?php else: ?>
        <a class="ok-btn flex-grow-1" href="<?= admin_url('job-cards/'.(int) $est['work_order_id']); ?>"><span class="mi">assignment</span>Open <?= html_escape($est['ro_number'] ?: 'work order'); ?></a>
        <button type="button" class="ok-btn ok-fill flex-grow-1" data-bs-toggle="modal" data-bs-target="#esCopy"><span class="mi">sync</span>Copy changes</button>
    <?php endif; ?>
</div>

<!-- Estimate approved? -->
<div class="modal fade ok-dlg" id="esApprove" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header pb-1"><h5 class="modal-title">Estimate approved?</h5></div>
    <div class="modal-body pt-1">The customer approved: the ticked items are copied to <?= !empty($est['ro_number']) ? html_escape($est['ro_number']) : 'a work order (the car\'s open one, or a new one)'; ?> so the work can start.</div>
    <div class="modal-footer flex-column align-items-stretch gap-1 pt-0">
        <?= form_open($base.'/approve'); ?><input type="hidden" name="convert" value="1"><button class="btn btn-primary w-100"><span class="mi mi-sm mi-leading">move_down</span>Approve &amp; copy to <?= !empty($est['ro_number']) ? html_escape($est['ro_number']) : 'work order'; ?></button><?= form_close(); ?>
        <?= form_open($base.'/approve'); ?><button class="btn btn-link btn-sm ymo-muted">Approve only (copy later)</button><?= form_close(); ?>
        <button type="button" class="btn btn-link btn-sm" data-bs-dismiss="modal">Cancel</button>
    </div>
</div></div></div>

<!-- Copy to work order? -->
<div class="modal fade ok-dlg" id="esCopy" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header pb-1"><h5 class="modal-title"><span class="mi mi-leading">content_copy</span>Copy to work order?</h5></div>
    <div class="modal-body pt-1">Latest changes (services and spare parts) will be copied to <?= !empty($est['ro_number']) ? 'the linked work order '.html_escape($est['ro_number']) : 'the car\'s open work order, or a new one'; ?>. Unticked items that were copied before are taken off (unless already done).</div>
    <div class="modal-footer pt-0">
        <button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancel</button>
        <?= form_open($base.'/copy'); ?><button class="btn btn-link">Copy to work order</button><?= form_close(); ?>
    </div>
</div></div></div>

<!-- Odometer / fuel / remark -->
<div class="modal fade ok-dlg" id="esDetails" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <?= form_open($base.'/update'); ?>
    <div class="modal-header pb-1"><h5 class="modal-title">Vehicle details</h5></div>
    <div class="modal-body pt-2">
        <div class="ok-fld"><label>Workshop</label><select name="workshop"><option value="">—</option><?php foreach ($workshops as $slug => $w): ?><option value="<?= html_escape($slug); ?>" <?= $est['workshop'] === $slug ? 'selected' : ''; ?>><?= html_escape($w['label']); ?></option><?php endforeach; ?></select></div>
        <div class="ok-grid2"><div class="ok-fld"><label>Odometer (KMs)</label><input type="number" min="0" name="odometer_km" value="<?= html_escape((string) $est['odometer_km']); ?>"></div>
        <div class="ok-fld"><label>Fuel %</label><input type="number" min="0" max="100" name="fuel_pct" value="<?= html_escape((string) $est['fuel_pct']); ?>"></div></div>
        <div class="ok-fld"><label>Customer remark</label><textarea name="remark" rows="3" maxlength="3000"><?= html_escape((string) $est['remark']); ?></textarea></div>
    </div>
    <div class="modal-footer pt-0"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancel</button><button class="btn btn-link">Save</button></div>
    <?= form_close(); ?>
</div></div></div>

<?php if ($edit): ?>
<div class="modal fade ok-dlg" id="esCust" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <?= form_open($base.'/customer-car'); ?>
    <div class="modal-header pb-1"><h5 class="modal-title">Customer &amp; car</h5></div>
    <div class="modal-body pt-2">
        <div class="ok-grid2">
            <div class="ok-fld"><label>Customer name</label><input name="name" maxlength="120" required value="<?= html_escape((string) $est['customer_name']); ?>"></div>
            <div class="ok-fld"><label>Mobile</label><input name="mobile" inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" required value="<?= html_escape($mobile); ?>"></div>
            <div class="ok-fld"><label>Registration number</label><input name="vehicle_number" maxlength="20" required style="text-transform:uppercase" value="<?= html_escape((string) $est['vehicle_number']); ?>"></div>
            <div class="ok-fld"><label>Make</label><select name="make_id"><?php foreach ((array) ($makes ?? array()) as $mk): ?><option value="<?= (int) $mk['id']; ?>" <?= strcasecmp((string) $mk['name'], (string) $est['vehicle_make']) === 0 ? 'selected' : ''; ?>><?= html_escape($mk['name']); ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="ok-fld"><label>Model</label><input name="variant" maxlength="120" required value="<?= html_escape((string) $est['vehicle_variant']); ?>"></div>
        <p class="small ymo-muted mb-0">Saved on the customer and car, so their work orders and invoices show it too.</p>
    </div>
    <div class="modal-footer pt-0"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancel</button><button class="btn btn-link">Save</button></div>
    <?= form_close(); ?>
</div></div></div>
<?php endif; ?>

<?php $this->load->view('admin/work_orders/_item_picker', array('base' => $base, 'noun' => 'Estimate')); ?>
<?php endif; ?>
</div>

<script>
(function () {
    var csrfName = <?= json_encode($this->security->get_csrf_token_name()); ?>;
    function csrf() { var i = document.querySelector('input[name="' + csrfName + '"]'); return i ? i.value : ''; }
    function post(url, data) {
        var fd = new FormData(); fd.append(csrfName, csrf());
        Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (d.csrf) { document.querySelectorAll('input[name="' + csrfName + '"]').forEach(function (i) { i.value = d.csrf; }); } return d; });
    }
    var adv = document.getElementById('esAdvisor');
    if (adv && !adv.disabled) { adv.addEventListener('change', function () { post(adv.getAttribute('data-url'), { advisor_id: adv.value }); }); }
    var link = <?= json_encode($link); ?>, status = <?= json_encode($st); ?>, statusUrl = <?= json_encode($base.'/status'); ?>, canEdit = <?= $edit ? 'true' : 'false'; ?>;
    function markSent() { if (canEdit && status === 'draft') { status = 'sent'; post(statusUrl, { to: 'sent' }); } }
    var c = document.getElementById('esCopyLink');
    if (c) { c.addEventListener('click', function () { (navigator.clipboard ? navigator.clipboard.writeText(link) : Promise.reject()).then(function () { c.querySelector('.mi').textContent = 'check'; }).catch(function () { window.prompt('Copy the link', link); }); markSent(); }); }
})();
</script>
<?php $this->load->view('admin/work_orders/_share_pdf'); ?>
<style>.ok-hidden-off b, .ok-hidden-off .ok-lt span { text-decoration: none !important; }</style>
<script>
document.querySelectorAll('[data-es-show-off]').forEach(function (b) {
    b.addEventListener('click', function () {
        b.closest('.mt-2').querySelectorAll('.ok-hidden-off').forEach(function (l) { l.classList.remove('d-none'); });
        b.remove();
    });
});
</script>
