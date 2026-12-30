<?php defined('BASEPATH') OR exit('No direct script access allowed');
/*
 * Work order, OkMechanic style: one scrolling page and one stage button at the bottom.
 * Status → Supervisor / Assigned to → tags → customer & car (pencils) → Inspection / Estimate / … circles
 * → Assets → Issues → Services → Spare parts → Payment → Photos → Workshop instruction → Activity.
 */
$S = Crm_work_order_model::STATUSES;
$st = $wo['status'];
$base = admin_url('job-cards/'.(int) $wo['id']);
$moves = Crm_work_order_model::MOVES[$st] ?? array();
$closed = in_array($st, array('delivered', 'returned'), TRUE);
$can = !empty($can_edit);
$edit = $can && !$closed;
$tech_ids = array_map('intval', array_column($techs, 'id'));
$mobile = substr(preg_replace('/\D/', '', (string) $wo['customer_mobile']), -10);
$money = function ($v) { return '&#8377;'.number_format((float) $v, 2); };
$num = function ($v) { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); };
$when = function ($t) { return $t ? date('D - d M Y \A\T h:i A', strtotime($t)) : ''; };
$by_type = array('service' => array(), 'part' => array());
foreach ($lines as $l) { $by_type[$l['type']][] = $l; }
$wsname = ($wo['workshop'] !== '' && isset($workshops[$wo['workshop']])) ? $workshops[$wo['workshop']]['label'] : '';
$st_view = array(
    'draft'       => array('radio_button_unchecked', '#5f6368'),
    'in_progress' => array('hourglass_top', '#d49b00'),
    'on_hold'     => array('pause_circle', '#e53935'),
    'ready'       => array('check_circle', '#1565c0'),
    'delivered'   => array('task_alt', '#2e7d32'),
    'returned'    => array('undo', '#8e24aa'),
);
$assets = Crm_work_order_model::split_list($wo['assets'] ?? '');
$issues = Crm_work_order_model::split_list($wo['issues'] ?? '');
$wtags = Crm_work_order_model::split_tags($wo['tags'] ?? '');
$car = implode(' • ', array_filter(array($wo['vehicle_number'], 'Car', $wo['vehicle_make'], $wo['vehicle_variant'], ucfirst((string) ($wo['fuel_type'] ?? '')), strtoupper((string) ($wo['transmission'] ?? ''))), 'strlen'));
$due = max(0, round(($invoice ? round((float) $wo['grand_total']) : (float) $wo['grand_total']) - (float) $received, 2));
$last_est = $es_list ? $es_list[0] : NULL;
$this->load->library('job_invoice_service');
$ifmt = function ($n) { return Work_order_customer_money::fmt($n); };
$tlico = function ($e) use ($S) {
    if ($e['type'] === 'created') { return array('radio_button_unchecked', '#5f6368', 'Work order created'); }
    if ($e['type'] === 'invoice') { return array('receipt_long', '#8e24aa', 'Invoice'); }
    if ($e['type'] === 'payment') { return array('payments', '#2e7d32', 'Payment'); }
    if ($e['type'] === 'estimate') { return array('calculate', '#e53935', 'Estimate'); }
    $pos = mb_strrpos((string) $e['detail'], '→');
    $to = $pos === FALSE ? '' : trim(mb_substr((string) $e['detail'], $pos + 1));
    $to = preg_replace('/\s*\(.*$/', '', $to);
    $map = array('In progress' => array('hourglass_top', '#d49b00', 'Work order in progress'), 'In process' => array('hourglass_top', '#d49b00', 'Work order in process'), 'On hold' => array('pause', '#e53935', 'On hold'),
        'Ready' => array('check', '#1565c0', 'Car ready to delivery'), 'Delivered' => array('task_alt', '#2e7d32', 'Delivered'),
        'Returned' => array('undo', '#8e24aa', 'Returned'), 'Draft' => array('radio_button_unchecked', '#5f6368', 'Draft'));
    return $map[$to] ?? array('swap_horiz', '#5f6368', 'Status');
};
?>
<div class="okw">
<div class="okw-top">
    <a class="okw-icon" href="<?= admin_url('job-cards'); ?>" aria-label="All work orders"><span class="mi">arrow_back</span></a>
    <h2><?= html_escape($wo['ro_number']); ?></h2>
    <div class="okw-act">
        <a class="okw-icon" href="<?= $base.'/print'; ?>" target="_blank" title="Print work order"><span class="mi">assignment</span></a>
        <div class="dropdown">
            <button class="okw-icon" type="button" data-bs-toggle="dropdown" aria-label="More"><span class="mi">more_vert</span></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#dlgTimeline"><span class="mi mi-sm mi-leading">timeline</span>Status timeline</button></li>
                <?php if ($can): ?><li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#dlgJob"><span class="mi mi-sm mi-leading">tune</span>Job details</button></li><?php endif; ?>
                <?php if ($can): ?><li><?= form_open($base.'/send-pdf', array('onsubmit' => "return confirm('Send the work order PDF to ".html_escape($wo['customer_mobile'])." from the YMO WhatsApp number?');")); ?><button class="dropdown-item"><span class="mi mi-sm mi-leading text-success">send</span>Send on WhatsApp (YMO number)</button><?= form_close(); ?></li><?php endif; ?>
                <li><a class="dropdown-item" href="#" data-share-pdf="<?= $base.'/pdf'; ?>" data-name="<?= html_escape($wo['ro_number']); ?>.pdf"><span class="mi mi-sm mi-leading">ios_share</span>Share PDF</a></li>
                <li><a class="dropdown-item" href="<?= $base.'/pdf?dl=1'; ?>"><span class="mi mi-sm mi-leading">download</span>Download PDF</a></li>
                <li><a class="dropdown-item" href="<?= $base.'/print'; ?>" target="_blank"><span class="mi mi-sm mi-leading">print</span>Print work order</a></li>
                <?php if ($can && in_array('returned', $moves, TRUE)): ?><li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#dlgReturned"><span class="mi mi-sm mi-leading">undo</span>Returned (car left without work)</button></li><?php endif; ?>
                <?php if ($can): ?><li><hr class="dropdown-divider"></li><li><?= form_open($base.'/delete', array('onsubmit' => "return confirm('Delete work order ".html_escape($wo['ro_number'])."? It will disappear from all lists.".($invoice ? " Its invoice must be cancelled first." : "")."');")); ?><button class="dropdown-item text-danger"><span class="mi mi-sm mi-leading">delete</span>Delete work order</button><?= form_close(); ?></li><?php endif; ?>
            </ul>
        </div>
    </div>
</div>

<?php $this->load->view('admin/partials/doc_delivery', array('ds' => $doc_send ?? NULL, 'label' => 'This job card')); ?>
<?php if (!empty($invoice)) { $this->load->view('admin/partials/doc_delivery', array('ds' => $inv_send ?? NULL, 'label' => 'Invoice '.$invoice['invoice_number'])); } ?>

<?php foreach (($est_pending ?? array()) as $ep):
    $ep_st = array('draft' => 'not sent yet', 'sent' => 'sent, waiting for approval', 'approved' => 'approved, not copied yet', 'converted' => 'changed after it was copied'); ?>
<div class="alert alert-warning small py-2 px-3 mb-2 d-flex gap-2 align-items-start">
    <span class="mi mi-sm">pending_actions</span>
    <div><strong><?= (int) $ep['n']; ?> item<?= (int) $ep['n'] > 1 ? 's' : ''; ?> from estimate <?= html_escape($ep['es_number']); ?> <?= (int) $ep['n'] > 1 ? 'are' : 'is'; ?> not on this work order yet</strong> (estimate <?= $ep_st[$ep['status']] ?? $ep['status']; ?>).
        <a href="<?= admin_url('estimates/'.(int) $ep['id']); ?>">Open the estimate</a> and tap <em><?= $ep['status'] === 'approved' || $ep['status'] === 'converted' ? 'Copy to work order' : 'Approved'; ?></em> once the customer agrees.</div>
</div>
<?php endforeach; ?>

<!-- Status (+ invoice) -->
<div class="okc p-0 ok-stcard">
    <div class="ok-status p-3">
        <span class="mi ok-sico" style="color:<?= $st_view[$st][1]; ?>"><?= $st_view[$st][0]; ?></span>
        <div class="flex-grow-1">
            <div class="ok-sl" style="color:<?= $st_view[$st][1]; ?>"><?= $S[$st]; ?></div>
            <div class="ok-sd"><?= html_escape($when($wo['status_changed_at'] ?: $wo['created_at'])); ?></div>
            <?php if (!empty($wo['expected_delivery_at']) && !$closed): ?><div class="ok-sd <?= strtotime($wo['expected_delivery_at']) < time() ? 'text-danger' : ''; ?>">Expected delivery <?= html_escape(date('d M, h:i A', strtotime($wo['expected_delivery_at']))); ?></div><?php endif; ?>
        </div>
        <button class="okw-icon" type="button" data-bs-toggle="modal" data-bs-target="#dlgTimeline" aria-label="Status timeline"><span class="mi">more_vert</span></button>
    </div>
    <?php if ($invoice): ?>
    <div class="ok-inv m-0 rounded-0" style="background:#dfe8f6">
        <span class="mi">receipt_long</span>
        <div class="flex-grow-1"><div class="ok-sl" style="font-size:1.1rem"><?= html_escape($invoice['invoice_number']); ?></div><div class="ok-sd"><?= html_escape(date('D - d M Y', strtotime($invoice['invoice_date']))); ?> · <?= Crm_billing_model::STATUS[$invoice['status']] ?? $invoice['status']; ?></div></div>
        <a class="okw-icon" href="<?= admin_url('invoices/'.(int) $invoice['id']); ?>" title="Open invoice"><span class="mi" style="color:#1f4fbf">visibility</span></a>
        <div class="dropdown">
            <button class="okw-icon" type="button" data-bs-toggle="dropdown" aria-label="Invoice options"><span class="mi">more_vert</span></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <?php if ($can): ?><li><?= form_open(admin_url('invoices/'.(int) $invoice['id'].'/send'), array('onsubmit' => "return confirm('Send the invoice to the customer from the YMO WhatsApp number?');")); ?><input type="hidden" name="kind" value="invoice"><input type="hidden" name="back" value="job"><button class="dropdown-item"><span class="mi mi-sm mi-leading text-success">send</span>Send on WhatsApp (YMO number)</button><?= form_close(); ?></li><?php endif; ?>
                <li><a class="dropdown-item" href="#" data-share-pdf="<?= admin_url('invoices/'.(int) $invoice['id'].'/pdf'); ?>" data-name="<?= html_escape($invoice['invoice_number']); ?>.pdf"><span class="mi mi-sm mi-leading">ios_share</span>Share PDF</a></li>
                <li><a class="dropdown-item" href="<?= admin_url('invoices/'.(int) $invoice['id'].'/pdf'); ?>" target="_blank"><span class="mi mi-sm mi-leading">picture_as_pdf</span>Invoice PDF</a></li>
            </ul>
        </div>
    </div>
    <?php if (isset($invoice['workshop']) && (string) $invoice['workshop'] !== (string) $wo['workshop']): ?>
        <div class="alert alert-warning small py-2 px-3 m-0 rounded-0">The workshop was changed after this invoice was made, so the invoice still shows <?= html_escape($workshops[$invoice['workshop']]['label'] ?? 'the old workshop'); ?>. Cancel it on the invoice page and generate it again.</div>
    <?php endif; ?>
    <?php if (abs((float) $invoice['grand_total'] - round((float) $wo['grand_total'])) >= 1): ?>
        <div class="alert alert-warning small py-2 px-3 m-0 rounded-0">The work order total (<?= $ifmt($wo['grand_total']); ?>) changed after this invoice. Cancel it on the invoice page and generate it again if the bill should change.</div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Supervisor / Assigned to: can be changed at any stage -->
<div class="ok-sel">
    <div class="ok-out">
        <label for="woAdvisor">Supervisor</label>
        <select id="woAdvisor" <?= $can ? '' : 'disabled'; ?>>
            <option value="">—</option>
            <?php foreach ($admins as $a): ?><option value="<?= (int) $a['id']; ?>" <?= (int) $wo['advisor_id'] === (int) $a['id'] ? 'selected' : ''; ?>><?= html_escape($a['name']); ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="ok-out">
        <?php if ($techs): ?><label>Assigned to</label><?php endif; ?>
        <button type="button" class="ok-out-btn text-truncate" <?= $can ? 'data-bs-toggle="modal" data-bs-target="#dlgTechs"' : 'disabled'; ?>><?= $techs ? html_escape(implode(', ', array_column($techs, 'name'))) : '<span style="color:#3c4043">Assigned to</span>'; ?></button>
    </div>
</div>

<div class="ok-tagrow">
    <span class="ok-tagtxt"><?php if ($wtags): ?><span class="am-tags m-0"><?php foreach ($wtags as $t): ?><span class="am-tag am-tag-<?= abs(crc32(mb_strtolower($t))) % 8; ?>"><?= html_escape($t); ?></span><?php endforeach; ?></span><?php else: ?>Tap to add work order tag<?php endif; ?></span>
    <?php if ($can): ?><button class="okw-icon" type="button" data-bs-toggle="modal" data-bs-target="#dlgTags" aria-label="Tags" style="color:#1f4fbf"><span class="mi">new_label</span></button><?php endif; ?>
</div>

<!-- Customer & car -->
<div class="okc">
    <div class="ok-cust">
        <div class="ok-av"><?= html_escape(mb_strtoupper(mb_substr(trim($wo['customer_name']) ?: '?', 0, 1))); ?></div>
        <div class="flex-grow-1" style="min-width:0">
            <div class="ok-cn"><?= html_escape($wo['customer_name']); ?></div>
            <div class="ok-cc"><?= html_escape($car); ?></div>
            <?php if (trim((string) ($wo['customer_address'] ?? '')) !== ''): ?><div class="ok-cc ymo-muted small"><span class="mi mi-sm" aria-hidden="true">home</span> <?= html_escape($wo['customer_address']); ?></div><?php elseif ($can): ?><div class="ok-cc small"><a href="#" data-bs-toggle="modal" data-bs-target="#dlgAddr">+ Add address</a></div><?php endif; ?>
            <?php if ($wsname !== '' || !empty($wo['booking_id'])): ?><div class="ok-cc ymo-muted small"><?= html_escape($wsname); ?><?php if (!empty($wo['booking_id'])): ?> · <?php if (crm_can('bookings.manage')): ?><a href="<?= admin_url('bookings/'.(int) $wo['booking_id']); ?>">Booking <?= html_escape($wo['booking_reference']); ?></a><?php else: ?>Booking <?= html_escape($wo['booking_reference']); ?><?php endif; ?><?php endif; ?></div><?php endif; ?>
        </div>
        <?php if ($can): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#dlgCust" aria-label="Change customer and car"><span class="mi">edit</span></button><?php endif; ?>
        <div class="dropdown">
            <button class="ok-more" type="button" data-bs-toggle="dropdown" aria-label="Customer options"><span class="mi">more_vert</span></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <?php if ($can): ?><li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#dlgCust">Customer &amp; car details</button></li><?php endif; ?>
                <?php if (crm_can('contacts.view')): ?><li><a class="dropdown-item" href="<?= admin_url('customers?q='.rawurlencode($mobile)); ?>">Customer</a></li><?php endif; ?>
                <?php if ($can): ?><li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#dlgAddr">Customer address</button></li><?php endif; ?>
                <li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#dlgHistory">This car's earlier work orders</button></li>
            </ul>
        </div>
    </div>
    <?php if ($mobile !== ''): ?>
    <div class="ok-chips">
        <a class="c-call" href="tel:+91<?= $mobile; ?>"><span class="mi">call</span>Call</a>
        <a class="c-sms" href="sms:+91<?= $mobile; ?>"><span class="mi">sms</span>SMS</a>
        <a class="c-wa" href="https://wa.me/91<?= $mobile; ?>" target="_blank" rel="noopener"><span class="mi">chat</span>WhatsApp</a>
    </div>
    <?php endif; ?>
    <div class="ok-kv">
        <div class="ok-kvg">
            <div><div class="k">Workshop</div><div class="v"><?= $wsname !== '' ? html_escape($wsname) : '--'; ?></div></div>
            <div><div class="k">Booking type</div><div class="v"><?= html_escape(array('workshop' => 'Walk-in', 'pickup' => 'Our pick-up', 'doorstep' => 'Doorstep')[$wo['booking_type']] ?? '--'); ?></div></div>
        </div>
        <?php if ($can): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#dlgJob" aria-label="Change workshop and job details"><span class="mi">edit</span></button><?php endif; ?>
    </div>
    <div class="ok-kv">
        <div class="ok-kvg">
            <div><div class="k">Odometer</div><div class="v"><?= $wo['odometer_km'] !== NULL ? number_format((int) $wo['odometer_km']).' KMs' : '--'; ?></div></div>
            <div><div class="k">Fuel indicator</div><div class="v"><?= $wo['fuel_pct'] !== NULL ? (int) $wo['fuel_pct'].'%' : '--'; ?></div></div>
        </div>
        <?php if ($can): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#dlgOdo" aria-label="Change odometer and fuel"><span class="mi">edit</span></button><?php endif; ?>
    </div>
    <div class="ok-kv">
        <div class="ok-kvg">
            <div><div class="k">LPO number</div><div class="v"><?= $wo['lpo_number'] !== '' ? html_escape($wo['lpo_number']) : '--'; ?></div></div>
            <div><div class="k">LPO date</div><div class="v"><?= $wo['lpo_date'] ? html_escape(date('d M Y', strtotime($wo['lpo_date']))) : '--'; ?></div></div>
            <div><div class="k">LPO Amount</div><div class="v"><?= $money($wo['lpo_amount']); ?></div></div>
        </div>
        <?php if ($can): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#dlgLpo" aria-label="Change LPO"><span class="mi">edit</span></button><?php endif; ?>
    </div>
    <div class="ok-kv">
        <div class="ok-kvg"><div><div class="k">Customer remark</div><div class="v"><?= trim((string) $wo['complaint']) !== '' ? html_escape($wo['complaint']) : '--'; ?></div></div></div>
        <?php if ($can): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#dlgRemark" aria-label="Change customer remark"><span class="mi">edit</span></button><?php endif; ?>
    </div>
</div>

<!-- Inspection · Estimate · Photos · Invoice · Timeline -->
<div class="ok-circles">
    <a href="<?= $base.'/inspection'; ?>"><span class="am-ico am-c-yellow"><span class="mi">fact_check</span></span>Inspection<span class="ok-cnt"><?= !empty($inspection) ? ($inspection['status'] === 'done' ? 'Done' : 'Started') : '--'; ?></span></a>
    <?php if ($last_est): ?>
        <a href="<?= admin_url('estimates/'.(int) $last_est['id']); ?>"><span class="am-ico am-c-red"><span class="mi">calculate</span></span>Estimate<span class="ok-cnt"><?= html_escape($last_est['es_number']); ?></span></a>
    <?php elseif ($can): ?>
        <a href="#" data-bs-toggle="modal" data-bs-target="#dlgNewEst"><span class="am-ico am-c-red"><span class="mi">calculate</span></span>Estimate<span class="ok-cnt">--</span></a>
    <?php else: ?>
        <a href="#"><span class="am-ico am-c-red"><span class="mi">calculate</span></span>Estimate<span class="ok-cnt">--</span></a>
    <?php endif; ?>
    <a href="#photos"><span class="am-ico am-c-blue"><span class="mi">photo_camera</span></span>Photos<span class="ok-cnt"><?= count($photos) ?: '--'; ?></span></a>
    <a href="<?= $invoice ? admin_url('invoices/'.(int) $invoice['id']) : '#payment'; ?>"><span class="am-ico am-c-purple"><span class="mi">receipt_long</span></span>Invoice<span class="ok-cnt"><?= $invoice ? html_escape($invoice['invoice_number']) : '--'; ?></span></a>
    <a href="#" data-bs-toggle="modal" data-bs-target="#dlgTimeline"><span class="am-ico am-c-green"><span class="mi">timeline</span></span>Timeline<span class="ok-cnt"><?= count($status_log); ?></span></a>
</div>

<!-- Assets / Issues: plain text -->
<?php foreach (array('assets' => array('Assets', 'Customer belongings, or documents.', $assets, 'inventory_2', 'e.g. Spare wheel, jack, RC copy, umbrella'), 'issues' => array('Issues', 'Observations during test drive or diagnosis.', $issues, 'check_circle', 'e.g. Brake noise from front left, AC not cooling')) as $k => $c): ?>
<div class="okc" id="<?= $k; ?>">
    <div class="okc-h">
        <div><div class="okc-t"><?= $c[0]; ?></div><div class="okc-s"><?= $c[1]; ?></div></div>
        <?php if ($can): ?><button class="ok-pill" type="button" data-bs-toggle="modal" data-bs-target="#dlgList" data-kind="<?= $k; ?>" data-title="<?= $c[0] === 'Assets' ? 'Add asset' : 'Add issue'; ?>" data-ph="<?= html_escape($c[4]); ?>"><span class="mi">add</span>Add</button><?php endif; ?>
    </div>
    <?php if ($c[2]): ?>
    <ul class="ok-list">
        <?php $idone = $k === 'issues' ? Crm_work_order_model::issues_done($wo) : array(); ?>
        <?php foreach ($c[2] as $i => $t): ?>
        <?php if ($k === 'issues'): $isd = in_array($t, $idone, TRUE); ?>
        <li class="<?= $isd ? 'ok-idone' : ''; ?>">
            <?php if ($can): ?><?= form_open($base.'/items/done', array('class' => 'm-0')); ?><input type="hidden" name="i" value="<?= (int) $i; ?>"><button class="ok-chk ok-ichk" title="<?= $isd ? 'Mark not done' : 'Mark done'; ?>" aria-pressed="<?= $isd ? 'true' : 'false'; ?>"><span class="mi"><?= $isd ? 'check_box' : 'check_box_outline_blank'; ?></span></button><?= form_close(); ?>
            <?php else: ?><span class="ok-chk ok-ichk"><span class="mi"><?= $isd ? 'check_box' : 'check_box_outline_blank'; ?></span></span><?php endif; ?>
            <span><?= html_escape($t); ?></span>
        <?php else: ?>
        <li><span class="mi"><?= $c[3]; ?></span><span><?= html_escape($t); ?></span>
        <?php endif; ?>
            <?php if ($can): ?><?= form_open($base.'/items/remove', array('onsubmit' => "return confirm('Remove this?');")); ?><input type="hidden" name="kind" value="<?= $k; ?>"><input type="hidden" name="i" value="<?= (int) $i; ?>"><button class="ok-x" aria-label="Remove"><span class="mi">close</span></button><?= form_close(); ?><?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<!-- Services / Spare parts -->
<?php foreach (array('service' => array('Services', 'Action • Deed • Effort', 'services'), 'part' => array('Spare parts', 'Spare parts • Electrical • Lubricants', 'parts')) as $type => $hd):
    $sub = 0.0; foreach ($by_type[$type] as $l) { if ($l['approval'] !== 'declined') { $sub += (float) $l['amount']; } } ?>
<div class="okc" id="<?= $type === 'part' ? 'parts' : 'services'; ?>">
    <span id="<?= $type; ?>s"></span>
    <div class="okc-h">
        <div><div class="okc-t"><?= $hd[0]; ?></div><div class="okc-s"><?= $hd[1]; ?></div></div>
        <?php if ($edit): ?><button type="button" class="ok-pill ok-fill" data-ok-pick="<?= $type; ?>"><span class="mi">add</span>Add</button><?php endif; ?>
    </div>
    <?php if ($by_type[$type]): ?>
    <div class="mt-2">
        <?php foreach ($by_type[$type] as $l): $done = !empty($l['done_at']); ?>
        <div class="ok-line <?= $done ? 'ok-done' : ''; ?> <?= $l['approval'] === 'declined' ? 'ok-off' : ''; ?>">
            <?php if ($can): ?>
            <?= form_open($base.'/lines/'.(int) $l['id'].'/done', array('class' => 'm-0')); ?><button class="ok-chk" title="<?= $done ? 'Mark not done' : 'Mark done'; ?>"><span class="mi"><?= $done ? 'check_box' : 'check_box_outline_blank'; ?></span></button><?= form_close(); ?>
            <?php else: ?><span class="ok-chk"><span class="mi"><?= $done ? 'check_box' : 'check_box_outline_blank'; ?></span></span><?php endif; ?>
            <div class="ok-ln">
                <div class="ok-lt"><b><?= html_escape($l['name']); ?></b><span><?= $money($l['amount']); ?></span></div>
                <div class="ok-ls"><?= $money($l['rate']); ?> * <?= $num($l['qty']); ?><?= (float) $l['discount_pct'] > 0 ? ' • '.$num($l['discount_pct']).'% off' : ''; ?><?= (float) $l['tax_pct'] > 0 ? ' • '.$num($l['tax_pct']).'% Tax '.((int) $l['tax_inclusive'] ? 'Incl.' : 'Excl.') : ''; ?><?= !empty($l['technician_name']) ? ' • '.html_escape($l['technician_name']) : ''; ?></div>
                <?php if ($type === 'part'): ?><div class="ok-tag text-success">issued</div><?php endif; ?>
                <?php if ($l['approval'] === 'pending'): ?><div class="ok-tag" style="color:#b26a00">Waiting for customer OK</div><?php elseif ($l['approval'] === 'declined'): ?><div class="ok-tag text-secondary">Customer said no · not billed</div><?php endif; ?>
                <?php if ($done && !empty($l['done_by_tech_name'])): ?><div class="ok-tag text-success">done by <?= html_escape($l['done_by_tech_name']); ?></div><?php endif; ?>
            </div>
            <?php if ($edit): ?>
            <div class="dropdown">
                <button class="ok-more" type="button" data-bs-toggle="dropdown" aria-label="More"><span class="mi">more_vert</span></button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="#" data-ok-edit="<?= html_escape(json_encode(array('id' => (int) $l['id'], 'type' => $l['type'], 'name' => $l['name'], 'description' => (string) $l['description'], 'rate' => (float) $l['rate'], 'qty' => (float) $l['qty'], 'discount_pct' => (float) $l['discount_pct'], 'tax_pct' => (float) $l['tax_pct'], 'tax_inclusive' => (int) $l['tax_inclusive'], 'technician_id' => (int) $l['technician_id'], 'approval' => $l['approval']))); ?>">Edit</a></li>
                    <li><?= form_open($base.'/lines/'.(int) $l['id'].'/delete', array('onsubmit' => "return confirm('Remove this item?');")); ?><button class="dropdown-item text-danger">Remove</button><?= form_close(); ?></li>
                </ul>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="ok-sub"><span>Subtotal</span><span><?= $money($sub); ?></span></div>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<?php
// Older WhatsApp approval flow (items added as "waiting for customer OK"). Shown only when it is in use.
$pending = array_values(array_filter($lines, function ($l) { return $l['approval'] === 'pending'; }));
if ($pending || $estimates):
    $pending_amt = array_sum(array_map(function ($l) { return (float) $l['amount']; }, $pending));
    $est_badge = array('sent' => 'bg-info text-dark', 'approved' => 'bg-success', 'call_requested' => 'bg-warning text-dark', 'declined' => 'bg-secondary', 'superseded' => 'bg-light text-dark border', 'failed' => 'bg-danger');
?>
<div class="okc" id="approval">
    <div class="okc-h"><div><div class="okc-t">Waiting for customer OK</div><div class="okc-s"><?= $pending ? count($pending).' item'.(count($pending) > 1 ? 's' : '').' · '.$money($pending_amt) : 'Earlier WhatsApp estimates'; ?></div></div></div>
    <?php if ($edit && $pending): ?>
    <?= form_open($base.'/estimate', array('class' => 'mt-2', 'onsubmit' => "return confirm('Send these items to the customer on WhatsApp for approval?');")); ?>
        <input type="hidden" name="scope" value="pending">
        <input class="form-control form-control-sm mb-2" name="note" maxlength="300" placeholder="Short note for the customer (optional)">
        <button class="btn btn-sm btn-success"><span class="mi mi-sm mi-leading">send</span>Send on WhatsApp (Approve / Call me)</button>
    <?= form_close(); ?>
    <div class="d-flex flex-wrap gap-2 mt-2">
        <?= form_open($base.'/approval'); ?><input type="hidden" name="action" value="approve"><button class="btn btn-sm btn-outline-success">Customer approved on call</button><?= form_close(); ?>
        <?= form_open($base.'/approval', array('onsubmit' => "return confirm('Customer said no? Those items will not be billed.');")); ?><input type="hidden" name="action" value="decline"><button class="btn btn-sm btn-outline-secondary">Customer said no</button><?= form_close(); ?>
    </div>
    <?php endif; ?>
    <?php if ($estimates): ?>
    <ul class="list-unstyled small mb-0 mt-2">
        <?php foreach ($estimates as $e): ?>
        <li class="py-1 border-top d-flex flex-wrap align-items-center gap-2">
            <strong>#<?= (int) $e['number']; ?></strong> <span><?= $money($e['amount']); ?></span>
            <span class="badge <?= $est_badge[$e['status']] ?? 'bg-light'; ?>"><?= Crm_work_order_model::EST_STATUS[$e['status']] ?? $e['status']; ?></span>
            <span class="ymo-muted"><?= html_escape(date('d M, H:i', strtotime($e['sent_at']))); ?></span>
            <?php if ($e['pdf_object'] !== ''): ?><a href="<?= $base.'/estimates/'.(int) $e['id'].'/pdf'; ?>" target="_blank">PDF</a><?php endif; ?>
            <?php if ($edit && in_array($e['status'], array('sent', 'call_requested'), TRUE)): ?>
                <?= form_open($base.'/estimates/'.(int) $e['id'].'/respond', array('class' => 'd-inline')); ?><input type="hidden" name="action" value="approve"><button class="btn btn-sm btn-link p-0 text-success">Approved on call</button><?= form_close(); ?>
                <?= form_open($base.'/estimates/'.(int) $e['id'].'/respond', array('class' => 'd-inline')); ?><input type="hidden" name="action" value="decline"><button class="btn btn-sm btn-link p-0 text-secondary">Declined</button><?= form_close(); ?>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Payment -->
<div class="okc" id="payment">
    <div class="okc-h">
        <div><div class="okc-t">Payment details</div><div class="okc-s">Payment received by the customer.</div></div>
        <?php if ($can): ?>
        <div class="dropdown">
            <button class="ok-more" type="button" data-bs-toggle="dropdown" aria-label="Payment options"><span class="mi">more_vert</span></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <?php if ($invoice && (float) $invoice['balance'] > 0): ?><li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#dlgPay">Record payment</button></li><?php endif; ?>
                <?php if (!$invoice && !in_array($st, array('draft', 'returned'), TRUE)): ?><li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#dlgInvoice">Generate invoice</button></li><?php endif; ?>
                <?php if ($invoice): ?><li><a class="dropdown-item" href="<?= admin_url('invoices/'.(int) $invoice['id']); ?>">Open invoice <?= html_escape($invoice['invoice_number']); ?></a></li><?php endif; ?>
                <li><a class="dropdown-item" href="<?= admin_url('payments'); ?>">All payments</a></li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
    <div class="ok-pay">
        <div><div class="k">Total amount</div><div class="v"><?= $money($wo['grand_total']); ?></div></div>
        <div><div class="k">Received</div><div class="v am-green"><?= $money($received); ?></div></div>
        <div><div class="k">Outstanding</div><div class="v <?= $due > 0.5 ? 'am-red' : 'am-green'; ?>"><?= $money($due); ?></div></div>
    </div>
    <?php $old = array_filter($invoices, function ($x) { return $x['status'] === 'cancelled'; }); if ($old): ?>
        <div class="small ymo-muted mt-2">Cancelled: <?php foreach (array_values($old) as $i => $x): ?><?= $i ? ', ' : ''; ?><a class="ymo-muted" href="<?= admin_url('invoices/'.(int) $x['id']); ?>"><?= html_escape($x['invoice_number']); ?></a><?php endforeach; ?></div>
    <?php endif; ?>
</div>

<!-- Photos -->
<div class="okc" id="photos">
    <div class="ok-photos">
        <?php if ($can): ?><label class="ok-addimg" data-bs-toggle="modal" data-bs-target="#dlgPhoto" title="Add photos"><span class="mi">add_photo_alternate</span></label><?php endif; ?>
        <?php foreach ($photos as $p): $k = Crm_work_order_model::PHOTO_KINDS[$p['kind']] ?? ''; ?>
        <div class="text-center" style="flex:0 0 auto">
            <a href="<?= admin_url('job-cards/photo/'.(int) $p['id']); ?>" target="_blank" title="<?= html_escape($k.' · '.date('d M, H:i', strtotime($p['created_at'])).' · '.($p['tech_name'] ?: $p['admin_name'] ?: '')); ?>"><img src="<?= admin_url('job-cards/photo/'.(int) $p['id']).'?t=1'; ?>" alt="<?= html_escape($k); ?>" loading="lazy"></a>
            <div class="small ymo-muted" style="font-size:.7rem"><?= html_escape($k); ?>
                <?php if ($can): ?> · <a href="#" class="wo-photo-send" data-url="<?= $base.'/photos/'.(int) $p['id'].'/send'; ?>">Send</a><?php endif; ?>
                <?php if ($edit): ?> · <?= form_open($base.'/photos/'.(int) $p['id'].'/delete', array('class' => 'd-inline', 'onsubmit' => "return confirm('Remove this photo?');")); ?><button class="btn btn-link p-0 text-danger" style="font-size:.7rem;min-height:0">✕</button><?= form_close(); ?><?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Workshop instruction -->
<div class="okc">
    <div class="ok-kv p-0">
        <div class="ok-kvg"><div><div class="k">Workshop instruction</div><div class="v"><?= trim((string) $wo['instructions']) !== '' ? html_escape($wo['instructions']) : '--'; ?></div></div></div>
        <?php if ($can): ?><button class="ok-pen" type="button" data-bs-toggle="modal" data-bs-target="#dlgInstr" aria-label="Change workshop instruction"><span class="mi">edit</span></button><?php endif; ?>
        <a class="ok-pen" href="#activity" aria-label="History"><span class="mi">history</span></a>
    </div>
</div>

<!-- Activity -->
<div class="okc" id="activity">
    <div class="okc-t mb-2" style="font-size:1.05rem">Activity</div>
    <?php if ($can): ?>
    <?= form_open($base.'/note', array('class' => 'd-flex gap-2 mb-2')); ?>
        <input class="form-control form-control-sm" name="note" maxlength="500" placeholder="Note for the team (technicians see it)" required>
        <button class="btn btn-sm btn-outline-secondary text-nowrap">Add</button>
    <?= form_close(); ?>
    <?php endif; ?>
    <?php if (!$events): ?><p class="small ymo-muted mb-0">Nothing yet.</p><?php endif; ?>
    <ul class="list-unstyled small mb-0">
        <?php foreach ($events as $i => $e): $is_note = in_array($e['type'], array('note', 'tech_note'), TRUE); ?>
            <li class="mb-1 <?= $is_note ? 'wo-note' : ''; ?> <?= $i >= 8 ? 'd-none ok-more-ev' : ''; ?>" <?= $is_note ? 'style="background:#fff8e1;border-radius:.3rem;padding:.15rem .35rem"' : ''; ?>><span class="ymo-muted"><?= html_escape(date('d M, H:i', strtotime($e['created_at']))); ?></span> · <?php if ($e['type'] === 'tech_note'): ?><span class="badge bg-warning text-dark">From workshop</span> <?php endif; ?><?= html_escape($e['detail']); ?><?php if (!empty($e['tech_name'])): ?> <span class="ymo-muted">— <?= html_escape($e['tech_name']); ?> (technician)</span><?php elseif (!empty($e['admin_name'])): ?> <span class="ymo-muted">— <?= html_escape($e['admin_name']); ?></span><?php endif; ?></li>
        <?php endforeach; ?>
    </ul>
    <?php if (count($events) > 8): ?><button class="btn btn-link btn-sm p-0" type="button" onclick="document.querySelectorAll('.ok-more-ev').forEach(function(x){x.classList.remove('d-none')});this.remove()">Show all</button><?php endif; ?>
</div>

<!-- Stage button -->
<?php if ($can): ?>
<div class="ok-bar">
    <?php if ($st === 'draft'): ?>
        <?php if (!$lines): ?>
            <button type="button" class="ok-btn flex-grow-1" data-bs-toggle="modal" data-bs-target="#dlgReturned"><span class="mi">arrow_back</span>Returned</button>
        <?php else: ?>
            <button type="button" class="ok-btn ok-fill flex-grow-1" data-bs-toggle="modal" data-bs-target="#dlgStart"><span class="mi">play_arrow</span>Start</button>
        <?php endif; ?>
    <?php elseif ($st === 'in_progress'): ?>
        <button type="button" class="ok-btn ok-fill flex-grow-1" data-bs-toggle="modal" data-bs-target="#dlgReady"><span class="mi">check</span>Ready</button>
    <?php elseif ($st === 'on_hold'): ?>
        <button type="button" class="ok-btn flex-grow-1" data-bs-toggle="modal" data-bs-target="#dlgReturned"><span class="mi">arrow_back</span>Returned</button>
        <?= form_open($base.'/status', array('class' => 'flex-grow-1')); ?><input type="hidden" name="to" value="in_progress"><button class="ok-btn ok-fill"><span class="mi">play_arrow</span>Resume</button><?= form_close(); ?>
    <?php elseif ($st === 'ready' && !$invoice): ?>
        <?= form_open($base.'/status', array('class' => 'flex-grow-1', 'onsubmit' => "return confirm('Back to work?');")); ?><input type="hidden" name="to" value="in_progress"><button class="ok-btn"><span class="mi">replay</span>Back to work</button><?= form_close(); ?>
        <button type="button" class="ok-btn ok-fill flex-grow-1" data-bs-toggle="modal" data-bs-target="#dlgInvoice">Generate invoice</button>
    <?php elseif ($st === 'ready'): ?>
        <button type="button" class="ok-btn ok-fill flex-grow-1" data-bs-toggle="modal" data-bs-target="#dlgDelivered"><span class="mi">done_all</span>Delivered</button>
    <?php else: ?>
        <button type="button" class="ok-btn flex-grow-1" data-bs-toggle="modal" data-bs-target="#dlgReopen"><span class="mi">lock_open</span>Reopen</button>
    <?php endif; ?>
</div>
<?php endif; ?>
</div>

<?php if ($can): ?>
<!-- ===== Dialogs ===== -->
<?php
$dlg_open = function ($id, $title, $action = NULL, $attrs = array()) {
    $h = '<div class="modal fade ok-dlg" id="'.$id.'" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">';
    if ($action) { $h .= form_open($action, $attrs); }
    return $h.'<div class="modal-header pb-1"><h5 class="modal-title">'.$title.'</h5></div><div class="modal-body pt-2">';
};
$dlg_close = function ($ok = 'Save', $has_form = TRUE) {
    return '</div><div class="modal-footer pt-0"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancel</button>'
        .($has_form ? '<button class="btn btn-link">'.$ok.'</button>' : '').'</div>'.($has_form ? form_close() : '').'</div></div></div>';
};
$ro = html_escape($wo['ro_number']);
?>
<?= $dlg_open('dlgStart', 'Start working?', $base.'/status'); ?>
    <input type="hidden" name="to" value="in_progress">
    <p><?= $ro; ?> will be marked as In progress for your account and all synced devices.</p>
    <div class="ok-fld mb-0"><label>Expected delivery (optional) <a href="#" class="small fw-normal ms-1" onclick="var i=this.closest('.ok-fld,.okf').querySelector('input');i.value='';i.dispatchEvent(new Event('change',{bubbles:true}));return false;">Clear</a></label><input type="datetime-local" name="expected_delivery_at" value="<?= !empty($wo['expected_delivery_at']) ? date('Y-m-d\TH:i', strtotime($wo['expected_delivery_at'])) : ''; ?>"></div>
<?= $dlg_close('Start working'); ?>

<?= $dlg_open('dlgHold', 'On hold?', $base.'/status'); ?>
    <input type="hidden" name="to" value="on_hold">
    <p><?= $ro; ?> will be marked as On hold.</p>
    <div class="ok-fld mb-0"><label>Reason</label><input name="note" maxlength="200" placeholder="e.g. Waiting for parts, customer approval" required></div>
<?= $dlg_close('On hold'); ?>

<?= $dlg_open('dlgReady', 'Ready to delivery?', $base.'/status'); ?>
    <input type="hidden" name="to" value="ready">
    <p class="mb-0"><?= $ro; ?> will be marked as Ready for your account and all synced devices.<?= (int) $wo['notify_customer'] ? ' The customer gets a WhatsApp message.' : ''; ?></p>
<?= $dlg_close('Ready to delivery'); ?>

<?= $dlg_open('dlgDelivered', 'Delivered?', $base.'/status'); ?>
    <input type="hidden" name="to" value="delivered">
    <p class="mb-0"><?= $ro; ?> will be marked as Delivered.<?= !empty($wo['booking_id']) ? ' The booking is marked Completed and the customer gets the usual message.' : ''; ?><?= $invoice && (float) $invoice['balance'] > 0 ? ' <strong>'.$ifmt($invoice['balance']).' is still due.</strong>' : ''; ?></p>
<?= $dlg_close('Delivered'); ?>

<?= $dlg_open('dlgReturned', 'Returned?', $base.'/status'); ?>
    <input type="hidden" name="to" value="returned">
    <p><?= $ro; ?> will be marked as Returned (the car went back without the work).</p>
    <div class="ok-fld mb-0"><label>Reason</label><input name="note" maxlength="200" required></div>
<?= $dlg_close('Returned'); ?>

<?= $dlg_open('dlgReopen', 'Reopen?', $base.'/status'); ?>
    <input type="hidden" name="to" value="in_progress">
    <p class="mb-0"><?= $ro; ?> goes back to In progress.</p>
<?= $dlg_close('Reopen'); ?>

<?= $dlg_open('dlgInvoice', 'Generate invoice?', admin_url('job-cards/'.(int) $wo['id'].'/invoice')); ?>
    <p>Invoice for <?= $ifmt(round((float) $wo['grand_total'])); ?> will be generated. Its number is final.</p>
    <?php if (trim((string) ($billing['bill_gstin'] ?? '')) === ''): ?><p class="small text-danger">Add the GSTIN in <a href="<?= admin_url('billing-setup'); ?>">Billing setup</a> first.</p><?php endif; ?>
    <div class="ok-grid2"><div class="ok-fld"><label>Invoice date</label><input type="date" name="invoice_date" value="<?= date('Y-m-d'); ?>"></div>
        <div class="ok-fld"><label>GST</label><select name="gst_type"><option value="intra">CGST + SGST</option><option value="inter">IGST (other state)</option></select></div></div>
    <a class="small" data-bs-toggle="collapse" href="#woB2b">Company bill (customer GSTIN / name / address)</a>
    <div class="collapse pt-3" id="woB2b">
        <div class="ok-fld"><label>Bill to name</label><input name="bill_name" maxlength="160" placeholder="<?= html_escape($wo['customer_name']); ?>"></div>
        <div class="ok-fld"><label>Customer GSTIN</label><input name="bill_gstin" maxlength="15" class="text-uppercase"></div>
        <div class="ok-fld"><label>Billing address</label><textarea name="bill_address" rows="2" maxlength="400"><?= html_escape((string) ($wo['customer_address'] ?? '')); ?></textarea></div>
    </div>
<?= $dlg_close('Generate invoice'); ?>

<?php if ($invoice && (float) $invoice['balance'] > 0): ?>
<?= $dlg_open('dlgPay', 'Record payment'); ?>
    <?php $this->load->view('admin/billing/_payment_form', array('inv' => $invoice, 'accounts' => $pay_accounts, 'back' => 'job')); ?>
<?= $dlg_close('', FALSE); ?>
<?php endif; ?>

<?php if ($can): ?>
<?= $dlg_open('dlgAddr', 'Customer address', $base.'/customer-address'); ?>
    <div class="ok-fld"><label>Address</label><textarea name="address" rows="3" maxlength="255" placeholder="Flat / house, society, street, area"><?= html_escape((string) ($wo['customer_address'] ?? '')); ?></textarea></div>
    <p class="small ymo-muted mb-0">Saved on the customer: shown on the work order, estimate and invoice.</p>
<?= $dlg_close('Save'); ?>

<?= $dlg_open('dlgCust', 'Customer &amp; car', $base.'/customer-car'); ?>
    <div class="ok-grid2">
        <div class="ok-fld"><label>Customer name</label><input name="name" maxlength="120" required value="<?= html_escape((string) $wo['customer_name']); ?>"></div>
        <div class="ok-fld"><label>Mobile</label><input name="mobile" inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" required value="<?= html_escape($mobile); ?>"></div>
        <div class="ok-fld"><label>Registration number</label><input name="vehicle_number" maxlength="20" required style="text-transform:uppercase" value="<?= html_escape((string) $wo['vehicle_number']); ?>"></div>
        <div class="ok-fld"><label>Make</label><select name="make_id"><?php foreach ((array) ($makes ?? array()) as $mk): ?><option value="<?= (int) $mk['id']; ?>" <?= strcasecmp((string) $mk['name'], (string) $wo['vehicle_make']) === 0 ? 'selected' : ''; ?>><?= html_escape($mk['name']); ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="ok-fld"><label>Model</label><input name="variant" maxlength="120" required value="<?= html_escape((string) $wo['vehicle_variant']); ?>"></div>
    <p class="small ymo-muted mb-0">Saved on the customer and car, so their other work orders, estimates and invoices show it too. Fuel type and transmission are under Workshop &rarr; edit.</p>
<?= $dlg_close('Save'); ?>
<?php endif; ?>

<?= $dlg_open('dlgOdo', 'Odometer &amp; fuel', $base.'/field'); ?>
    <div class="ok-fld"><label>Odometer (KMs)</label><input type="number" min="0" name="odometer_km" inputmode="numeric" value="<?= html_escape((string) $wo['odometer_km']); ?>"></div>
    <?php $this->load->view('admin/work_orders/_fuel_gauge', array('value' => $wo['fuel_pct'], 'id' => 'wo_fuel_edit')); ?>
<?= $dlg_close(); ?>

<?= $dlg_open('dlgLpo', 'LPO', $base.'/field'); ?>
    <div class="ok-fld"><label>LPO number</label><input name="lpo_number" maxlength="40" value="<?= html_escape($wo['lpo_number']); ?>"></div>
    <div class="ok-grid2"><div class="ok-fld"><label>LPO date</label><input type="date" name="lpo_date" value="<?= html_escape((string) $wo['lpo_date']); ?>"></div>
        <div class="ok-fld"><label>LPO amount</label><input type="number" step="0.01" min="0" name="lpo_amount" value="<?= html_escape((string) $wo['lpo_amount']); ?>"></div></div>
<?= $dlg_close(); ?>

<?= $dlg_open('dlgRemark', 'Customer remark', $base.'/field'); ?>
    <div class="ok-fld mb-0"><label>Customer remark</label><textarea name="complaint" rows="4" maxlength="3000"><?= html_escape((string) $wo['complaint']); ?></textarea></div>
<?= $dlg_close(); ?>

<?= $dlg_open('dlgInstr', 'Workshop instruction', $base.'/field'); ?>
    <div class="ok-fld mb-0"><label>For the technicians</label><textarea name="instructions" rows="4" maxlength="3000" placeholder="e.g. keep old parts in the boot"><?= html_escape((string) $wo['instructions']); ?></textarea></div>
<?= $dlg_close(); ?>

<?= $dlg_open('dlgTags', 'Work order tags', $base.'/field'); ?>
    <div class="ok-fld"><label>Tags (comma separated)</label><input id="wo_tags" name="tags" maxlength="255" list="wo_tag_list" value="<?= html_escape((string) ($wo['tags'] ?? '')); ?>" autocomplete="off"></div>
    <datalist id="wo_tag_list"><?php foreach ($tag_list as $t): ?><option value="<?= html_escape($t); ?>"></option><?php endforeach; ?></datalist>
    <?php if ($tag_list): ?><div class="d-flex flex-wrap gap-1"><?php foreach (array_slice($tag_list, 0, 12) as $t): ?><button type="button" class="btn btn-sm btn-light border py-0 px-2 wo-tag-add" style="min-height:0;font-size:.78rem" data-tag="<?= html_escape($t); ?>">+ <?= html_escape($t); ?></button><?php endforeach; ?></div><?php endif; ?>
<?= $dlg_close(); ?>

<?= $dlg_open('dlgList', 'Add', $base.'/items/add'); ?>
    <input type="hidden" name="kind" value="assets">
    <div class="ok-fld mb-1"><label>One per line</label><textarea name="text" rows="3" maxlength="2000" required></textarea></div>
    <div class="small ymo-muted">Plain text. Add several at once, one on each line.</div>
<?= $dlg_close('Add'); ?>

<?= $dlg_open('dlgTechs', 'Assigned to', $base.'/assign'); ?>
    <input type="hidden" name="techs_sent" value="1">
    <?php if (!$tech_list): ?><p class="small ymo-muted">No technicians yet.<?php if (crm_can('technicians.manage')): ?> <a href="<?= admin_url('technicians'); ?>">Add them</a>.<?php endif; ?></p><?php endif; ?>
    <?php foreach ($tech_list as $a): ?>
        <label class="d-flex align-items-center gap-3 py-2 border-bottom"><input class="form-check-input m-0" type="checkbox" name="technicians[]" value="<?= (int) $a['id']; ?>" <?= in_array((int) $a['id'], $tech_ids, TRUE) ? 'checked' : ''; ?>><span><?= html_escape($a['name']); ?><?php if ($a['workshop'] !== '' && isset($workshops[$a['workshop']])): ?> <span class="ymo-muted small">· <?= html_escape($workshops[$a['workshop']]['label']); ?></span><?php endif; ?></span></label>
    <?php endforeach; ?>
<?= $dlg_close(); ?>

<?= $dlg_open('dlgPhoto', 'Add photos', $base.'/photos', array('enctype' => 'multipart/form-data')); ?>
    <div class="ok-fld"><label>Kind</label><select name="kind"><?php foreach (Crm_work_order_model::PHOTO_KINDS as $k => $kl): ?><option value="<?= $k; ?>" <?= $k === 'before' && $st === 'draft' ? 'selected' : ''; ?>><?= $kl; ?></option><?php endforeach; ?></select></div>
    <input class="form-control" type="file" name="photos[]" accept="image/*" multiple required>
<?= $dlg_close('Upload'); ?>

<?= $dlg_open('dlgNewEst', 'New estimate?', admin_url('estimates/from-wo/'.(int) $wo['id'])); ?>
    <p class="mb-0">An estimate (next ES number) is made for this car with the services and parts on <?= $ro; ?>. Change it, share the link with the customer, and copy the approved items back here.</p>
<?= $dlg_close('Create estimate'); ?>

<?= $dlg_open('dlgJob', 'Job details', $base.'/field'); ?>
    <input type="hidden" name="notify_sent" value="1">
    <div class="ok-grid2">
        <div class="ok-fld"><label>Workshop</label><select name="workshop"><?php foreach ($workshops as $slug => $w): ?><option value="<?= html_escape($slug); ?>" <?= $wo['workshop'] === $slug ? 'selected' : ''; ?>><?= html_escape($w['label']); ?></option><?php endforeach; ?></select></div>
        <div class="ok-fld"><label>Booking type</label><select name="booking_type"><?php foreach (array('workshop' => 'Walk-in', 'pickup' => 'Our pick-up', 'doorstep' => 'Doorstep') as $k => $lbl): ?><option value="<?= $k; ?>" <?= $wo['booking_type'] === $k ? 'selected' : ''; ?>><?= $lbl; ?></option><?php endforeach; ?></select></div>
        <div class="ok-fld"><label>Fuel type</label><select name="fuel_type"><option value="">—</option><?php foreach (array('petrol' => 'Petrol', 'diesel' => 'Diesel', 'cng' => 'CNG', 'electric' => 'Electric', 'hybrid' => 'Hybrid', 'lpg' => 'LPG') as $k => $lbl): ?><option value="<?= $k; ?>" <?= ($wo['fuel_type'] ?? '') === $k ? 'selected' : ''; ?>><?= $lbl; ?></option><?php endforeach; ?></select></div>
        <div class="ok-fld"><label>Transmission</label><select name="transmission"><option value="">—</option><?php foreach (array('mt' => 'MT', 'at' => 'AT', 'amt' => 'AMT', 'cvt' => 'CVT', 'dct' => 'DCT') as $k => $lbl): ?><option value="<?= $k; ?>" <?= ($wo['transmission'] ?? '') === $k ? 'selected' : ''; ?>><?= $lbl; ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="ok-fld"><label>Expected delivery (optional) <a href="#" class="small fw-normal ms-1" onclick="var i=this.closest('.ok-fld,.okf').querySelector('input');i.value='';i.dispatchEvent(new Event('change',{bubbles:true}));return false;">Clear</a></label><input type="datetime-local" name="expected_delivery_at" value="<?= $wo['expected_delivery_at'] ? date('Y-m-d\TH:i', strtotime($wo['expected_delivery_at'])) : ''; ?>"></div>
    <label class="form-check small"><input class="form-check-input" type="checkbox" name="notify_customer" value="1" <?= (int) $wo['notify_customer'] ? 'checked' : ''; ?>> <span class="form-check-label">WhatsApp the customer when work starts, the car is ready and when delivered</span></label>
<?= $dlg_close(); ?>

<?php $this->load->view('admin/work_orders/_item_picker', array('base' => $base, 'noun' => 'Work order', 'tech_list' => $tech_list, 'ask' => TRUE)); ?>
<?php endif; ?>

<?php $this->load->view('admin/work_orders/_share_pdf'); ?>

<!-- Status timeline -->
<div class="modal fade" id="dlgTimeline" tabindex="-1"><div class="modal-dialog modal-fullscreen-sm-down modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header border-0"><div><h5 class="modal-title fw-bold mb-0">Status timeline</h5><div class="small">Work order · #<?= html_escape($wo['ro_number']); ?></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body pt-0">
        <ul class="ok-tl">
            <?php
            // One list in time order: work-order events plus the creation of each linked estimate.
            $tl_items = array();
            foreach ($status_log as $i => $e) { $tl_items[] = array('t' => strtotime($e['created_at']), 'i' => $i, 'k' => 'log', 'e' => $e); }
            foreach ($es_list as $i => $e) { $tl_items[] = array('t' => strtotime($e['created_at']), 'i' => 10000 + $i, 'k' => 'es', 'e' => $e); }
            usort($tl_items, function ($x, $y) { return $x['t'] === $y['t'] ? $x['i'] - $y['i'] : $x['t'] - $y['t']; });
            foreach ($tl_items as $it): $e = $it['e']; ?>
            <?php if ($it['k'] === 'log'): $ic = $tlico($e); ?>
            <li><span class="ok-tli" style="background:<?= $ic[1]; ?>"><span class="mi"><?= $ic[0]; ?></span></span>
                <div><div class="ok-tlt"><?= $ic[2]; ?></div><div class="ok-tls"><?= html_escape($e['detail']); ?> · <?= html_escape(date('D - d M Y h:i A', strtotime($e['created_at']))); ?><?= !empty($e['tech_name']) ? ' by '.html_escape($e['tech_name']) : (!empty($e['admin_name']) ? ' by '.html_escape($e['admin_name']) : ''); ?></div></div></li>
            <?php else: ?>
            <li><span class="ok-tli" style="background:#e53935"><span class="mi">calculate</span></span>
                <div><div class="ok-tlt"><a href="<?= admin_url('estimates/'.(int) $e['id']); ?>">Estimate <?= html_escape($e['es_number']); ?> created</a></div><div class="ok-tls">Now <?= html_escape(strtolower(Crm_estimate_model::STATUSES[$e['status']] ?? $e['status'])); ?> · <?= html_escape(date('D - d M Y h:i A', strtotime($e['created_at']))); ?><?= $e['created_by_name'] ? ' by '.html_escape($e['created_by_name']) : ''; ?></div></div></li>
            <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>
</div></div></div>

<!-- Car history -->
<div class="modal fade ok-dlg" id="dlgHistory" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header pb-1"><h5 class="modal-title">This car's earlier work orders</h5></div>
    <div class="modal-body pt-1">
        <?php if (!$history): ?><p class="small ymo-muted mb-0">None in the CRM yet.</p><?php endif; ?>
        <ul class="list-unstyled small mb-0"><?php foreach ($history as $h): ?><li class="py-1 border-bottom"><a href="<?= admin_url('job-cards/'.(int) $h['id']); ?>"><?= html_escape($h['ro_number']); ?></a> · <?= html_escape(date('d M Y', strtotime($h['created_at']))); ?> · <?= $S[$h['status']] ?? $h['status']; ?> · <?= $money($h['grand_total']); ?><?= $h['odometer_km'] !== NULL ? ' · '.number_format((int) $h['odometer_km']).' km' : ''; ?></li><?php endforeach; ?></ul>
    </div>
    <div class="modal-footer pt-0"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Close</button></div>
</div></div></div>

<script>
(function () {
    var csrfName = <?= json_encode($this->security->get_csrf_token_name()); ?>;
    function csrf() { var i = document.querySelector('input[name="' + csrfName + '"]'); return i ? i.value : <?= json_encode($this->security->get_csrf_hash()); ?>; }
    function post(url, data) {
        var fd = new FormData(); fd.append(csrfName, csrf());
        Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (d.csrf) { document.querySelectorAll('input[name="' + csrfName + '"]').forEach(function (i) { i.value = d.csrf; }); } return d; });
    }
    // Supervisor: saved as soon as it changes, at any stage.
    var adv = document.getElementById('woAdvisor');
    if (adv && !adv.disabled) {
        adv.addEventListener('change', function () {
            adv.disabled = true;
            post(<?= json_encode($base.'/assign'); ?>, { advisor_id: adv.value }).then(function () { adv.disabled = false; }).catch(function () { adv.disabled = false; alert('Could not save. Check the connection and try again.'); });
        });
    }
    // Assets / Issues dialog: one dialog, two lists.
    var dl = document.getElementById('dlgList');
    if (dl) {
        dl.addEventListener('show.bs.modal', function (e) {
            var b = e.relatedTarget; if (!b) { return; }
            dl.querySelector('[name=kind]').value = b.getAttribute('data-kind');
            dl.querySelector('.modal-title').textContent = b.getAttribute('data-title');
            dl.querySelector('textarea').placeholder = b.getAttribute('data-ph') || '';
        });
        dl.addEventListener('shown.bs.modal', function () { dl.querySelector('textarea').focus(); });
    }
    document.querySelectorAll('.wo-tag-add').forEach(function (b) {
        b.addEventListener('click', function () {
            var box = document.getElementById('wo_tags'), t = b.getAttribute('data-tag');
            var have = box.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean);
            if (have.map(function (x) { return x.toLowerCase(); }).indexOf(t.toLowerCase()) === -1) { have.push(t); }
            box.value = have.join(', ');
        });
    });
    // Disable dialog buttons after the first tap so a slow network doesn't double-submit.
    document.querySelectorAll('.ok-dlg form').forEach(function (f) {
        f.addEventListener('submit', function (e) { if (e.defaultPrevented) { return; } f.querySelectorAll('button:not([data-bs-dismiss])').forEach(function (b) { b.disabled = true; }); });
    });
    document.querySelectorAll('.wo-photo-send').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var text = prompt('Send this photo to the customer on WhatsApp. Message with it:', 'Photo from the workshop');
            if (text === null) { return; }
            var f = document.createElement('form'); f.method = 'post'; f.action = a.getAttribute('data-url');
            [[csrfName, csrf()], ['text', text]].forEach(function (kv) { var i = document.createElement('input'); i.type = 'hidden'; i.name = kv[0]; i.value = kv[1]; f.appendChild(i); });
            document.body.appendChild(f); f.submit();
        });
    });
})();
</script>
