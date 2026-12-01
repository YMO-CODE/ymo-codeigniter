<?php defined('BASEPATH') OR exit('No direct script access allowed');
$S = Crm_work_order_model::STATUSES;
$badge = array('draft' => 'bg-secondary', 'in_progress' => 'bg-primary', 'on_hold' => 'bg-warning text-dark', 'ready' => 'bg-info text-dark', 'delivered' => 'bg-success', 'returned' => 'bg-dark');
$moves = Crm_work_order_model::MOVES[$wo['status']] ?? array();
$move_label = array(
    'in_progress' => in_array($wo['status'], array('delivered', 'returned'), TRUE) ? 'Reopen' : ($wo['status'] === 'draft' ? 'Start work' : ($wo['status'] === 'ready' ? 'Back to work' : 'Resume work')),
    'on_hold'     => 'Put on hold',
    'ready'       => 'Ready for delivery',
    'delivered'   => 'Delivered',
    'returned'    => 'Returned',
);
$move_icon = array('in_progress' => 'play_arrow', 'on_hold' => 'pause', 'ready' => 'task_alt', 'delivered' => 'directions_car', 'returned' => 'undo');
$closed = in_array($wo['status'], array('delivered', 'returned'), TRUE);
$edit = !empty($can_edit) && !$closed;
$tech_ids = array_map('intval', array_column($techs, 'id'));
$mobile = preg_replace('/\D/', '', (string) $wo['customer_mobile']);
$money = function ($v) { return '&#8377; '.number_format((float) $v, 2); };
$num = function ($v) { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); };
$by_type = array('service' => array(), 'part' => array());
foreach ($lines as $l) { $by_type[$l['type']][] = $l; }
$fuel = array('' => '—', 0 => 'Empty', 25 => '1/4', 50 => '1/2', 75 => '3/4', 100 => 'Full');
$wsname = ($wo['workshop'] !== '' && isset($workshops[$wo['workshop']])) ? $workshops[$wo['workshop']]['label'] : '';
?>
<style>
.wo-line-done .wo-line-name { text-decoration: line-through; opacity: .6; }
.wo-pick { position: relative; }
.wo-pick-list { position: absolute; z-index: 20; left: 0; right: 0; top: 100%; max-height: 18rem; overflow: auto; background: #fff; border: 1px solid #dee2e6; border-radius: .5rem; box-shadow: 0 .5rem 1rem rgba(0,0,0,.12); }
.wo-pick-list button { display: block; width: 100%; text-align: left; border: 0; background: none; padding: .45rem .75rem; font-size: .9rem; }
.wo-pick-list button:hover, .wo-pick-list button.active { background: #eef5f0; }
.wo-sum td { padding: .2rem .5rem; }
.wo-photo { position: relative; width: 112px; }
.wo-photo img { width: 112px; height: 84px; object-fit: cover; border-radius: .4rem; background: #eef1ef; display: block; }
.wo-photo form { position: absolute; top: 2px; right: 2px; }
.wo-photo-x { border: 0; background: rgba(0,0,0,.55); color: #fff; border-radius: 50%; width: 22px; height: 22px; font-size: 11px; line-height: 22px; padding: 0; }
.wo-photo-by { font-size: .7rem; color: #6c757d; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wo-line-pending td { background: #fffbeb; }
.wo-line-declined .wo-line-name, .wo-line-declined td.text-end { text-decoration: line-through; color: #8a8f8c; }
.wo-pick-photo { position: relative; cursor: pointer; }
.wo-pick-photo img { width: 84px; height: 63px; object-fit: cover; border-radius: .35rem; display: block; border: 2px solid transparent; }
.wo-pick-photo input { position: absolute; top: 4px; left: 4px; }
.wo-pick-photo input:checked + img { border-color: #198754; }
.wo-note { background: #fff8e1; border-radius: .3rem; padding: .15rem .35rem; }
</style>

<a href="<?= admin_url('job-cards'); ?>" class="small"><span class="mi mi-sm mi-leading">arrow_back</span>All work orders</a>

<!-- Header -->
<div class="ymo-card mt-2 mb-3">
    <div class="d-flex flex-wrap justify-content-between gap-2">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h2 class="h4 mb-0"><?= html_escape($wo['ro_number']); ?></h2>
                <span class="badge <?= $badge[$wo['status']]; ?>"><?= $S[$wo['status']]; ?></span>
                <?php if ($wsname !== ''): ?><span class="badge bg-light text-dark border"><?= html_escape($wsname); ?></span><?php endif; ?>
                <?php if (!empty($wo['booking_id'])): ?><?php if (crm_can('bookings.manage')): ?><a class="badge bg-light text-dark border text-decoration-none" href="<?= admin_url('bookings/'.(int) $wo['booking_id']); ?>">Booking <?= html_escape($wo['booking_reference']); ?></a><?php else: ?><span class="badge bg-light text-dark border">Booking <?= html_escape($wo['booking_reference']); ?></span><?php endif; ?><?php endif; ?>
            </div>
            <div class="mt-2">
                <strong><?= html_escape($wo['customer_name']); ?></strong>
                <?php if ($mobile !== ''): ?>
                    · <a href="tel:+91<?= substr($mobile, -10); ?>"><?= html_escape($wo['customer_mobile']); ?></a>
                    <span class="d-none d-md-inline">· <a href="https://wa.me/91<?= substr($mobile, -10); ?>" target="_blank" rel="noopener">WhatsApp</a></span>
                <?php endif; ?>
                <br><span class="fw-semibold"><?= html_escape($wo['vehicle_number']); ?></span> · <?= html_escape(trim($wo['vehicle_make'].' '.$wo['vehicle_variant'])); ?>
                <?php if ($wo['odometer_km'] !== NULL): ?> · <?= number_format((int) $wo['odometer_km']); ?> km<?php endif; ?>
                <?php if ($wo['fuel_pct'] !== NULL): ?> · fuel <?= (int) $wo['fuel_pct']; ?>%<?php endif; ?>
                <?php if (!empty($wo['fuel_type']) || !empty($wo['transmission'])): ?> · <?= html_escape(trim(ucfirst((string) ($wo['fuel_type'] ?? '')).' '.strtoupper((string) ($wo['transmission'] ?? '')))); ?><?php endif; ?>
            </div>
            <div class="small ymo-muted mt-1">
                Opened <?= html_escape(date('d M Y, H:i', strtotime($wo['created_at']))); ?>
                <?php if (!empty($wo['advisor_name'])): ?> · Advisor <?= html_escape($wo['advisor_name']); ?><?php endif; ?>
                <?php if ($techs): ?> · Technicians <?= html_escape(implode(', ', array_column($techs, 'name'))); ?><?php endif; ?>
                <?php if (!empty($wo['expected_delivery_at']) && !$closed): ?> · <span class="<?= strtotime($wo['expected_delivery_at']) < time() ? 'text-danger' : ''; ?>">Due <?= html_escape(date('d M, H:i', strtotime($wo['expected_delivery_at']))); ?></span><?php endif; ?>
                <?php if ($closed && !empty($wo['delivered_at']) && $wo['status'] === 'delivered'): ?> · Delivered <?= html_escape(date('d M Y, H:i', strtotime($wo['delivered_at']))); ?><?php endif; ?>
            </div>
        </div>
        <div class="text-end d-none d-md-block">
            <div class="h4 mb-1"><?= $money($wo['grand_total']); ?></div>
            <a class="btn btn-sm btn-outline-secondary" href="<?= admin_url('job-cards/'.(int) $wo['id'].'/print'); ?>" target="_blank"><span class="mi mi-sm mi-leading">print</span>Work order</a>
        </div>
    </div>
    <?php $wtags = Crm_work_order_model::split_tags($wo['tags'] ?? ''); if ($wtags): ?>
    <div class="am-tags"><?php foreach ($wtags as $t): ?><span class="am-tag am-tag-<?= abs(crc32(mb_strtolower($t))) % 8; ?>"><?= html_escape($t); ?></span><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($mobile !== ''): ?>
    <div class="am-contact">
        <a class="am-call" href="tel:+91<?= substr($mobile, -10); ?>"><span class="mi" aria-hidden="true">call</span>Call</a>
        <a class="am-wa" href="https://wa.me/91<?= substr($mobile, -10); ?>" target="_blank" rel="noopener"><span class="mi" aria-hidden="true">chat</span>WhatsApp</a>
        <a class="am-sms" href="sms:+91<?= substr($mobile, -10); ?>"><span class="mi" aria-hidden="true">sms</span>SMS</a>
    </div>
    <?php endif; ?>
    <?php $wo_due = max(0, round(($invoice ? round((float) $wo['grand_total']) : (float) $wo['grand_total']) - (float) $received, 2)); ?>
    <div class="am-strip mt-3">
        <div><div class="am-k">Total amount</div><div class="am-v"><?= crm_inr($wo['grand_total'], TRUE); ?></div></div>
        <div><div class="am-k">Received</div><div class="am-v am-green"><?= crm_inr($received, TRUE); ?></div></div>
        <div><div class="am-k">Outstanding</div><div class="am-v <?= $wo_due > 0.5 ? 'am-red' : 'am-green'; ?>"><?= $wo_due > 0.5 ? crm_inr($wo_due, TRUE) : 'Nil'; ?></div></div>
    </div>

    <?php if (!empty($can_edit) && $moves): ?>
    <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top am-status-row">
        <?php foreach ($moves as $to): ?>
            <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/status'), array('class' => 'd-inline wo-status-form', 'data-to' => $to)); ?>
                <input type="hidden" name="to" value="<?= $to; ?>">
                <input type="hidden" name="note" value="">
                <button class="btn btn-sm <?= in_array($to, array('ready', 'delivered'), TRUE) || ($to === 'in_progress' && $wo['status'] === 'draft') ? 'btn-primary' : 'btn-outline-secondary'; ?>">
                    <span class="mi mi-sm mi-leading"><?= $move_icon[$to]; ?></span><?= $move_label[$to]; ?>
                </button>
            <?= form_close(); ?>
        <?php endforeach; ?>
        <?php if ($wo['status'] === 'draft'): ?>
            <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/delete'), array('class' => 'd-inline ms-auto', 'onsubmit' => "return confirm('Remove this draft work order?');")); ?>
                <button class="btn btn-sm btn-link text-danger">Remove draft</button>
            <?= form_close(); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<nav class="am-wo-jump" aria-label="Sections">
    <a href="#inspection">Inspection</a><a href="#lines">Services &amp; parts</a><a href="#invoice">Invoice &amp; payment</a><a href="#approval">Estimate</a><a href="#photos">Photos (<?= count($photos); ?>)</a><a href="#details">Details</a><a href="#activity">Activity</a>
    <a href="<?= admin_url('job-cards/'.(int) $wo['id'].'/print'); ?>" target="_blank">Print</a>
</nav>

<div class="row g-3">
<div class="col-lg-8">
    <!-- Check-in inspection -->
    <div class="ymo-card mb-3" id="inspection">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h3 class="h6 mb-0"><span class="mi mi-sm mi-leading">fact_check</span>Check-in inspection</h3>
            <?php if (!empty($inspection)): $ic = $insp_counts; ?>
                <span class="badge <?= $inspection['status'] === 'done' ? 'bg-success' : 'bg-secondary'; ?>"><?= $inspection['status'] === 'done' ? 'Completed' : 'In progress'; ?></span>
                <?php if (!empty($inspection['sent_at'])): ?><span class="small ymo-muted">sent to customer</span><?php endif; ?>
            <?php endif; ?>
            <?php if (!empty($inspection) || !empty($can_edit)): ?>
                <a class="btn btn-sm <?= empty($inspection) ? 'btn-primary' : 'btn-outline-secondary'; ?> ms-auto" href="<?= admin_url('job-cards/'.(int) $wo['id'].'/inspection'); ?>"><?= empty($inspection) ? 'Start inspection' : ($inspection['status'] === 'done' ? 'Open report' : 'Continue'); ?></a>
            <?php endif; ?>
        </div>
        <?php if (!empty($inspection)): ?>
            <div class="small mt-2">
                <span class="badge rounded-pill" style="background:#d1fae5;color:#065f46"><?= (int) $ic['ok']; ?> OK</span>
                <span class="badge rounded-pill" style="background:#fef3c7;color:#92400e"><?= (int) $ic['soon']; ?> soon</span>
                <span class="badge rounded-pill" style="background:#fee2e2;color:#991b1b"><?= (int) $ic['now']; ?> now</span>
                <?php if ($ic['unchecked']): ?><span class="ymo-muted"><?= (int) $ic['unchecked']; ?> of <?= (int) $ic['total']; ?> not checked</span><?php endif; ?>
            </div>
        <?php else: ?>
            <div class="small ymo-muted mt-1">Not done yet. Check the car at pick-up / check-in and send the customer the report.</div>
        <?php endif; ?>
    </div>

    <!-- Lines -->
    <div class="ymo-card p-0 mb-3" id="lines">
        <?php foreach (array('service' => 'Services', 'part' => 'Spare parts') as $type => $title): ?>
        <div class="px-3 pt-3 d-flex justify-content-between align-items-center">
            <h3 class="h6 mb-0"><?= $title; ?> <span class="ymo-muted fw-normal">(<?= count($by_type[$type]); ?>)</span></h3>
        </div>
        <?php if (!$by_type[$type]): ?>
            <p class="small ymo-muted px-3 py-2 mb-0">None yet.</p>
        <?php else: ?>
        <div class="table-responsive">
        <table class="ymo-table mb-0 wo-lines" data-am-keep>
            <tbody>
            <?php foreach ($by_type[$type] as $l): $done = !empty($l['done_at']); ?>
                <tr class="<?= $done ? 'wo-line-done' : ''; ?> <?= $l['approval'] !== 'approved' ? 'wo-line-'.$l['approval'] : ''; ?>">
                    <td style="width:2.2rem">
                        <?php if (!empty($can_edit)): ?>
                        <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/lines/'.(int) $l['id'].'/done'), array('class' => 'd-inline')); ?>
                            <button class="btn btn-sm p-0 border-0 bg-transparent" title="<?= $done ? 'Mark not done' : 'Mark done'; ?>"><span class="mi"><?= $done ? 'check_box' : 'check_box_outline_blank'; ?></span></button>
                        <?= form_close(); ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="wo-line-name fw-semibold"><?= html_escape($l['name']); ?>
                            <?php if ($l['approval'] === 'pending'): ?><span class="badge bg-warning text-dark ms-1">Waiting for customer OK</span><?php elseif ($l['approval'] === 'declined'): ?><span class="badge bg-secondary ms-1">Customer said no · not billed</span><?php endif; ?>
                        </div>
                        <?php if (!empty($l['description'])): ?><div class="small ymo-muted" style="max-width:34rem"><?= html_escape(mb_strimwidth($l['description'], 0, 160, '…')); ?></div><?php endif; ?>
                        <div class="small ymo-muted">
                            <?= $num($l['qty']); ?> × <?= $money($l['rate']); ?>
                            <?php if ((float) $l['discount_pct'] > 0): ?> · <?= $num($l['discount_pct']); ?>% off<?php endif; ?>
                            <?php if ((float) $l['tax_pct'] > 0): ?> · <?= $num($l['tax_pct']); ?>% GST <?= (int) $l['tax_inclusive'] ? 'incl.' : 'extra'; ?><?php endif; ?>
                            <?php if (!empty($l['technician_name'])): ?> · <?= html_escape($l['technician_name']); ?><?php endif; ?>
                            <?php if ($done && !empty($l['done_by_tech_name'])): ?> · <span class="text-success">done by <?= html_escape($l['done_by_tech_name']); ?></span><?php endif; ?>
                        </div>
                    </td>
                    <td class="text-end text-nowrap"><?= $money($l['amount']); ?></td>
                    <td class="text-end text-nowrap" style="width:1%">
                        <?php if ($edit): ?>
                        <button type="button" class="btn btn-sm btn-link px-1" data-bs-toggle="collapse" data-bs-target="#line-edit-<?= (int) $l['id']; ?>" title="Change">Edit</button>
                        <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/lines/'.(int) $l['id'].'/delete'), array('class' => 'd-inline', 'onsubmit' => "return confirm('Remove this line?');")); ?>
                            <button class="btn btn-sm btn-link text-danger px-1" title="Remove">✕</button>
                        <?= form_close(); ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if ($edit): ?>
                <tr class="collapse" id="line-edit-<?= (int) $l['id']; ?>"><td></td><td colspan="3">
                    <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/lines/'.(int) $l['id'].'/update'), array('class' => 'row g-2 align-items-end py-1')); ?>
                        <div class="col-12"><input class="form-control form-control-sm" name="name" value="<?= html_escape($l['name']); ?>" maxlength="255"></div>
                        <div class="col-3 col-md-2"><label class="small ymo-muted">Qty</label><input class="form-control form-control-sm" type="number" step="0.01" min="0.01" name="qty" value="<?= $num($l['qty']); ?>"></div>
                        <div class="col-5 col-md-2"><label class="small ymo-muted">Rate &#8377;</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="rate" value="<?= $num($l['rate']); ?>"></div>
                        <div class="col-4 col-md-2"><label class="small ymo-muted">Disc %</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" max="100" name="discount_pct" value="<?= $num($l['discount_pct']); ?>"></div>
                        <div class="col-4 col-md-2"><label class="small ymo-muted">GST %</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" max="28" name="tax_pct" value="<?= $num($l['tax_pct']); ?>"></div>
                        <div class="col-8 col-md-4"><label class="small ymo-muted">GST</label>
                            <select class="form-select form-select-sm" name="tax_inclusive"><option value="1" <?= (int) $l['tax_inclusive'] ? 'selected' : ''; ?>>Included in rate</option><option value="0" <?= (int) $l['tax_inclusive'] ? '' : 'selected'; ?>>Added on top</option></select></div>
                        <div class="col-8 col-md-6"><label class="small ymo-muted">Technician</label>
                            <select class="form-select form-select-sm" name="technician_id"><option value="">—</option>
                                <?php foreach ($tech_list as $a): ?><option value="<?= (int) $a['id']; ?>" <?= (int) $l['technician_id'] === (int) $a['id'] ? 'selected' : ''; ?>><?= html_escape($a['name']); ?></option><?php endforeach; ?>
                            </select></div>
                        <div class="col-8 col-md-4"><label class="small ymo-muted">Customer approval</label>
                            <select class="form-select form-select-sm" name="approval"><?php foreach (Crm_work_order_model::APPROVAL as $ak => $al): ?><option value="<?= $ak; ?>" <?= $l['approval'] === $ak ? 'selected' : ''; ?>><?= $al; ?></option><?php endforeach; ?></select></div>
                        <div class="col-4 col-md-2 text-end"><button class="btn btn-sm btn-primary">Save</button></div>
                    <?= form_close(); ?>
                </td></tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
        <?php endforeach; ?>

        <div class="px-3 py-2 border-top">
            <table class="ms-auto wo-sum small">
                <tr><td class="ymo-muted">Taxable value</td><td class="text-end"><?= $money($wo['subtotal']); ?></td></tr>
                <tr><td class="ymo-muted">GST</td><td class="text-end"><?= $money($wo['tax_total']); ?></td></tr>
                <tr class="fw-semibold" style="font-size:1rem"><td>Total</td><td class="text-end"><?= $money($wo['grand_total']); ?></td></tr>
            </table>
        </div>

        <?php if ($edit): ?>
        <div class="px-3 pb-3 pt-2 border-top bg-light" style="border-radius:0 0 12px 12px">
            <h3 class="h6 mt-2">Add a line</h3>
            <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/lines/add'), array('class' => 'row g-2 align-items-end', 'id' => 'wo-add', 'autocomplete' => 'off')); ?>
                <input type="hidden" name="catalog_item_id" id="wo_item_id" value="">
                <div class="col-12 col-md-3">
                    <div class="btn-group btn-group-sm w-100" role="group">
                        <input type="radio" class="btn-check" name="type" id="wo_t_s" value="service" checked><label class="btn btn-outline-secondary" for="wo_t_s">Service</label>
                        <input type="radio" class="btn-check" name="type" id="wo_t_p" value="part"><label class="btn btn-outline-secondary" for="wo_t_p">Part</label>
                    </div>
                </div>
                <div class="col-12 col-md-9 wo-pick">
                    <input class="form-control form-control-sm" name="name" id="wo_item_name" maxlength="255" placeholder="Search items, or type a new item…" required>
                    <div class="wo-pick-list" id="wo_pick" hidden></div>
                </div>
                <div class="col-3 col-md-2"><label class="small ymo-muted">Qty</label><input class="form-control form-control-sm" type="number" step="0.01" min="0.01" name="qty" value="1"></div>
                <div class="col-5 col-md-2"><label class="small ymo-muted">Rate &#8377;</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="rate" id="wo_rate" required></div>
                <div class="col-4 col-md-2"><label class="small ymo-muted">Disc %</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" max="100" name="discount_pct" value="0"></div>
                <div class="col-4 col-md-2"><label class="small ymo-muted">GST %</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" max="28" name="tax_pct" id="wo_tax" value="18"></div>
                <div class="col-8 col-md-4"><label class="small ymo-muted">GST</label>
                    <select class="form-select form-select-sm" name="tax_inclusive" id="wo_incl"><option value="1">Included in rate</option><option value="0">Added on top</option></select></div>
                <div class="col-8 col-md-6"><label class="small ymo-muted">Technician</label>
                    <select class="form-select form-select-sm" name="technician_id"><option value="">—</option>
                        <?php foreach ($tech_list as $a): ?><option value="<?= (int) $a['id']; ?>" <?= count($tech_ids) === 1 && $tech_ids[0] === (int) $a['id'] ? 'selected' : ''; ?>><?= html_escape($a['name']); ?></option><?php endforeach; ?>
                    </select></div>
                <div class="col-4 col-md-6 text-end"><button class="btn btn-sm btn-primary"><span class="mi mi-sm mi-leading">add</span>Add</button></div>
                <div class="col-12"><label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="ask_customer" value="1" <?= $wo['status'] !== 'draft' ? 'checked' : ''; ?>> <span class="form-check-label">Ask customer first <span class="ymo-muted">— technicians see it as "waiting for customer OK" until approved; send the estimate below</span></span></label></div>
            <?= form_close(); ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Customer approval -->
    <?php
    $pending = array_values(array_filter($lines, function ($l) { return $l['approval'] === 'pending'; }));
    $pending_amt = array_sum(array_map(function ($l) { return (float) $l['amount']; }, $pending));
    $est_badge = array('sent' => 'bg-info text-dark', 'approved' => 'bg-success', 'call_requested' => 'bg-warning text-dark', 'declined' => 'bg-secondary', 'superseded' => 'bg-light text-dark border', 'failed' => 'bg-danger');
    $share_photos = array_values(array_filter($photos, function ($p) { return in_array($p['kind'], array('damage', 'part', 'before'), TRUE); }));
    ?>
    <div class="ymo-card mb-3" id="approval">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <h3 class="h6 mb-0">Customer approval</h3>
            <?php if ($pending): ?><span class="badge bg-warning text-dark"><?= count($pending); ?> item<?= count($pending) > 1 ? 's' : ''; ?> waiting · <?= $money($pending_amt); ?></span><?php endif; ?>
        </div>
        <?php if (!$pending && !$estimates): ?>
            <p class="small ymo-muted mb-2">Extra work found during the job? Add it with <strong>Ask customer first</strong> ticked, then send the estimate here. The customer gets a PDF on WhatsApp with <strong>Approve</strong> and <strong>Call me</strong> buttons; tapping Approve marks the work approved here and on the technicians' phones.</p>
        <?php endif; ?>
        <?php if ($edit && ($pending || $lines)): ?>
        <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/estimate'), array('class' => 'border rounded p-2 mb-2', 'onsubmit' => "return confirm('Send this estimate to the customer on WhatsApp?');")); ?>
            <div class="d-flex flex-wrap gap-3 small mb-2">
                <?php if ($pending): ?><label class="form-check mb-0"><input class="form-check-input" type="radio" name="scope" value="pending" checked> <span class="form-check-label">Waiting items only (<?= $money($pending_amt); ?>)</span></label><?php endif; ?>
                <label class="form-check mb-0"><input class="form-check-input" type="radio" name="scope" value="all" <?= $pending ? '' : 'checked'; ?>> <span class="form-check-label">Whole job (<?= $money($wo['grand_total']); ?>)</span></label>
            </div>
            <input class="form-control form-control-sm mb-2" name="note" maxlength="300" placeholder="Short note for the customer (optional), e.g. Front brake pads are down to 2 mm">
            <?php if ($share_photos): ?>
            <div class="small ymo-muted mb-1">Send photos with it (max 3):</div>
            <div class="d-flex flex-wrap gap-2 mb-2">
                <?php foreach (array_slice($share_photos, 0, 9) as $i => $p): ?>
                <label class="wo-pick-photo"><input type="checkbox" name="photo_ids[]" value="<?= (int) $p['id']; ?>" <?= $p['kind'] === 'damage' && $i < 3 ? 'checked' : ''; ?>><img src="<?= admin_url('job-cards/photo/'.(int) $p['id']).'?t=1'; ?>" alt="" loading="lazy"></label>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <button class="btn btn-sm btn-success"><span class="mi mi-sm mi-leading">send</span>Send estimate on WhatsApp</button>
                <span class="small ymo-muted">to <?= html_escape($wo['customer_mobile']); ?></span>
            </div>
        <?= form_close(); ?>
        <?php if ($pending): ?>
        <div class="d-flex flex-wrap gap-2 align-items-center small mb-2">
            <span class="ymo-muted">Customer answered on a call?</span>
            <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/approval'), array('class' => 'd-inline')); ?><input type="hidden" name="action" value="approve"><button class="btn btn-sm btn-outline-success">Mark approved</button><?= form_close(); ?>
            <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/approval'), array('class' => 'd-inline', 'onsubmit' => "return confirm('Customer said no to the waiting items? They will not be billed.');")); ?><input type="hidden" name="action" value="decline"><button class="btn btn-sm btn-outline-secondary">Customer said no</button><?= form_close(); ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
        <?php if ($estimates): ?>
        <ul class="list-unstyled small mb-0">
            <?php foreach ($estimates as $e): ?>
            <li class="py-1 border-top d-flex flex-wrap align-items-center gap-2">
                <strong>Estimate #<?= (int) $e['number']; ?></strong>
                <span><?= $money($e['amount']); ?></span>
                <span class="badge <?= $est_badge[$e['status']] ?? 'bg-light'; ?>"><?= Crm_work_order_model::EST_STATUS[$e['status']] ?? $e['status']; ?><?= $e['response_via'] === 'whatsapp' ? ' on WhatsApp' : ($e['response_via'] === 'advisor' ? ' (advisor)' : ''); ?></span>
                <span class="ymo-muted"><?= html_escape(date('d M, H:i', strtotime($e['sent_at']))); ?><?= $e['sent_by_name'] ? ' · '.html_escape($e['sent_by_name']) : ''; ?><?= $e['responded_at'] ? ' · answered '.html_escape(date('d M, H:i', strtotime($e['responded_at']))) : ''; ?></span>
                <?php if ($e['pdf_object'] !== ''): ?><a href="<?= admin_url('job-cards/'.(int) $wo['id'].'/estimates/'.(int) $e['id'].'/pdf'); ?>" target="_blank">PDF</a><?php endif; ?>
                <?php if ($e['status'] === 'failed' && $e['error'] !== ''): ?><span class="text-danger"><?= html_escape(mb_strimwidth($e['error'], 0, 140, '…')); ?></span><?php endif; ?>
                <?php if ($edit && in_array($e['status'], array('sent', 'call_requested'), TRUE)): ?>
                <span class="ms-auto d-flex gap-1">
                    <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/estimates/'.(int) $e['id'].'/respond'), array('class' => 'd-inline')); ?><input type="hidden" name="action" value="approve"><button class="btn btn-sm btn-link p-0 text-success">Approved on call</button><?= form_close(); ?>
                    ·
                    <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/estimates/'.(int) $e['id'].'/respond'), array('class' => 'd-inline')); ?><input type="hidden" name="action" value="decline"><button class="btn btn-sm btn-link p-0 text-secondary">Declined</button><?= form_close(); ?>
                </span>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>

    <!-- Photos -->
    <div class="ymo-card mb-3" id="photos">
        <div class="d-flex align-items-center mb-2">
            <h3 class="h6 mb-0">Photos <span class="ymo-muted">(<?= count($photos); ?>)</span></h3>
        </div>
        <?php if (!$photos): ?><p class="small ymo-muted">No photos yet. Technicians add them from their phone; you can add them here too.</p><?php endif; ?>
        <?php
        $by_kind = array();
        foreach ($photos as $p) { $by_kind[$p['kind']][] = $p; }
        foreach (Crm_work_order_model::PHOTO_KINDS as $k => $klabel): if (empty($by_kind[$k])) { continue; } ?>
            <div class="small fw-semibold mt-2 mb-1"><?= $klabel; ?></div>
            <div class="d-flex flex-wrap gap-2">
            <?php foreach ($by_kind[$k] as $p): ?>
                <div class="wo-photo">
                    <a href="<?= admin_url('job-cards/photo/'.(int) $p['id']); ?>" target="_blank" title="<?= html_escape(date('d M, H:i', strtotime($p['created_at'])).' · '.($p['tech_name'] ?: $p['admin_name'] ?: '')); ?>">
                        <img src="<?= admin_url('job-cards/photo/'.(int) $p['id']).'?t=1'; ?>" alt="<?= html_escape($klabel); ?>" loading="lazy" width="112" height="84">
                    </a>
                    <?php if ($edit): ?>
                    <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/photos/'.(int) $p['id'].'/delete'), array('onsubmit' => "return confirm('Remove this photo?');")); ?>
                        <button class="wo-photo-x" title="Remove">✕</button>
                    <?= form_close(); ?>
                    <?php endif; ?>
                    <div class="wo-photo-by"><?= html_escape($p['tech_name'] ?: $p['admin_name'] ?: ''); ?>
                        <?php if (!empty($can_edit)): ?> · <a href="#" class="wo-photo-send" data-url="<?= admin_url('job-cards/'.(int) $wo['id'].'/photos/'.(int) $p['id'].'/send'); ?>" title="Send to the customer on WhatsApp">Send</a><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <?php if (!empty($can_edit)): ?>
        <?= form_open_multipart(admin_url('job-cards/'.(int) $wo['id'].'/photos'), array('class' => 'row g-2 align-items-end mt-2')); ?>
            <div class="col-sm-4"><label class="small ymo-muted">Kind</label>
                <select class="form-select form-select-sm" name="kind"><?php foreach (Crm_work_order_model::PHOTO_KINDS as $k => $klabel): ?><option value="<?= $k; ?>"><?= $klabel; ?></option><?php endforeach; ?></select></div>
            <div class="col-sm-5"><label class="small ymo-muted">Photos</label><input class="form-control form-control-sm" type="file" name="photos[]" accept="image/*" multiple required></div>
            <div class="col-sm-3"><button class="btn btn-sm btn-outline-primary w-100 text-nowrap">Upload</button></div>
        <?= form_close(); ?>
        <?php endif; ?>
    </div>

    <!-- Activity -->
    <div class="ymo-card mb-3" id="activity">
        <h3 class="h6">Activity</h3>
        <?php if (!empty($can_edit)): ?>
        <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/note'), array('class' => 'd-flex gap-2 mb-2')); ?>
            <input class="form-control form-control-sm" name="note" maxlength="500" placeholder="Add a note for the team (technicians see it on their phone)" required>
            <button class="btn btn-sm btn-outline-secondary">Add</button>
        <?= form_close(); ?>
        <?php endif; ?>
        <?php if (!$events): ?><p class="small ymo-muted mb-0">Nothing yet.</p><?php endif; ?>
        <ul class="list-unstyled small mb-0">
            <?php foreach ($events as $e): $is_note = in_array($e['type'], array('note', 'tech_note'), TRUE); ?>
                <li class="mb-1 <?= $is_note ? 'wo-note' : ''; ?>"><span class="ymo-muted"><?= html_escape(date('d M, H:i', strtotime($e['created_at']))); ?></span> · <?php if ($e['type'] === 'tech_note'): ?><span class="badge bg-warning text-dark">From workshop</span> <?php endif; ?><?= html_escape($e['detail']); ?><?php if (!empty($e['tech_name'])): ?> <span class="ymo-muted">— <?= html_escape($e['tech_name']); ?> (technician)</span><?php elseif (!empty($e['admin_name'])): ?> <span class="ymo-muted">— <?= html_escape($e['admin_name']); ?></span><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<div class="col-lg-4">
    <!-- Invoice & payment -->
    <?php $this->load->library('job_invoice_service'); $ifmt = function ($n) { return Work_order_customer_money::fmt($n); }; ?>
    <div class="ymo-card mb-3" id="invoice">
        <h3 class="h6">Invoice &amp; payment</h3>
        <?php if ($invoice): $ib = array('unpaid' => 'bg-danger', 'partly_paid' => 'bg-warning text-dark', 'paid' => 'bg-success'); ?>
            <div class="d-flex justify-content-between align-items-start">
                <div><a class="fw-semibold" href="<?= admin_url('invoices/'.(int) $invoice['id']); ?>"><?= html_escape($invoice['invoice_number']); ?></a>
                    <span class="badge <?= $ib[$invoice['status']] ?? 'bg-light'; ?>"><?= Crm_billing_model::STATUS[$invoice['status']]; ?></span>
                    <div class="small ymo-muted"><?= html_escape(date('d M Y', strtotime($invoice['invoice_date']))); ?><?= $invoice['sent_at'] ? ' · sent on WhatsApp' : ''; ?></div></div>
                <div class="text-end"><div class="fw-semibold"><?= $ifmt($invoice['grand_total']); ?></div>
                    <?php if ((float) $invoice['balance'] > 0): ?><div class="small text-danger"><?= $ifmt($invoice['balance']); ?> due</div><?php else: ?><div class="small text-success">Paid</div><?php endif; ?></div>
            </div>
            <?php if (abs((float) $invoice['grand_total'] - round((float) $wo['grand_total'])) >= 1): ?>
                <div class="alert alert-warning small py-1 px-2 mt-2 mb-0">The work order total (<?= $ifmt($wo['grand_total']); ?>) changed after this invoice. Cancel and raise it again if the bill should change.</div>
            <?php endif; ?>
            <?php if (!empty($can_edit)): ?>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <a class="btn btn-sm btn-outline-secondary" href="<?= admin_url('invoices/'.(int) $invoice['id'].'/pdf'); ?>" target="_blank">PDF</a>
                <?= form_open(admin_url('invoices/'.(int) $invoice['id'].'/send'), array('class' => 'd-inline', 'onsubmit' => "return confirm('Send the invoice to the customer on WhatsApp?');")); ?><input type="hidden" name="kind" value="invoice"><input type="hidden" name="back" value="job"><button class="btn btn-sm btn-success">Send on WhatsApp</button><?= form_close(); ?>
            </div>
            <?php if ((float) $invoice['balance'] > 0): ?><div class="mt-2"><?php $this->load->view('admin/billing/_payment_form', array('inv' => $invoice, 'accounts' => $pay_accounts, 'back' => 'job')); ?></div><?php endif; ?>
            <?php endif; ?>
        <?php elseif (!empty($can_edit) && $wo['status'] !== 'draft' && $wo['status'] !== 'returned'): ?>
            <?php if (trim((string) ($billing['bill_gstin'] ?? '')) === ''): ?>
                <p class="small text-danger mb-2">Add the GSTIN in <a href="<?= admin_url('billing-setup'); ?>">Billing setup</a> before raising invoices.</p>
            <?php endif; ?>
            <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/invoice'), array('onsubmit' => "return confirm('Raise the invoice now? Its number is final.');")); ?>
                <div class="row g-2">
                    <div class="col-6"><label class="small ymo-muted">Invoice date</label><input class="form-control form-control-sm" type="date" name="invoice_date" value="<?= date('Y-m-d'); ?>"></div>
                    <div class="col-6"><label class="small ymo-muted">GST</label><select class="form-select form-select-sm" name="gst_type"><option value="intra">CGST + SGST</option><option value="inter">IGST (other state)</option></select></div>
                    <div class="col-12"><a class="small" data-bs-toggle="collapse" href="#wo-b2b">Company bill (customer GSTIN / name / address)</a>
                        <div class="collapse" id="wo-b2b"><div class="row g-2 mt-1">
                            <div class="col-12"><input class="form-control form-control-sm" name="bill_name" maxlength="160" placeholder="Bill to name (default: <?= html_escape($wo['customer_name']); ?>)"></div>
                            <div class="col-12"><input class="form-control form-control-sm text-uppercase" name="bill_gstin" maxlength="15" placeholder="Customer GSTIN"></div>
                            <div class="col-12"><textarea class="form-control form-control-sm" name="bill_address" rows="2" maxlength="400" placeholder="Billing address"></textarea></div>
                        </div></div></div>
                </div>
                <button class="btn btn-sm btn-primary mt-2"><span class="mi mi-sm mi-leading">receipt_long</span>Raise invoice (<?= $ifmt(round((float) $wo['grand_total'])); ?>)</button>
            <?= form_close(); ?>
        <?php else: ?>
            <p class="small ymo-muted mb-0"><?= $wo['status'] === 'draft' ? 'Start the work first; raise the invoice when the car is ready.' : 'No invoice.'; ?></p>
        <?php endif; ?>
        <?php $old = array_filter($invoices, function ($x) { return $x['status'] === 'cancelled'; }); if ($old): ?>
            <div class="small ymo-muted mt-2">Cancelled: <?php foreach ($old as $i => $x): ?><?= $i ? ', ' : ''; ?><a class="ymo-muted" href="<?= admin_url('invoices/'.(int) $x['id']); ?>"><?= html_escape($x['invoice_number']); ?></a><?php endforeach; ?></div>
        <?php endif; ?>
    </div>

    <!-- Details -->
    <div class="ymo-card mb-3" id="details">
        <h3 class="h6">Job details</h3>
        <?= form_open(admin_url('job-cards/'.(int) $wo['id'].'/update')); ?>
        <fieldset <?= empty($can_edit) ? 'disabled' : ''; ?>>
            <div class="row g-2">
                <div class="col-6"><label class="small ymo-muted">Workshop</label>
                    <select class="form-select form-select-sm" name="workshop"><?php foreach ($workshops as $slug => $w): ?><option value="<?= html_escape($slug); ?>" <?= $wo['workshop'] === $slug ? 'selected' : ''; ?>><?= html_escape($w['label']); ?></option><?php endforeach; ?></select></div>
                <div class="col-6"><label class="small ymo-muted">Car came by</label>
                    <select class="form-select form-select-sm" name="booking_type">
                        <?php foreach (array('workshop' => 'Drive-in', 'pickup' => 'Our pick-up', 'doorstep' => 'Doorstep') as $k => $lbl): ?><option value="<?= $k; ?>" <?= $wo['booking_type'] === $k ? 'selected' : ''; ?>><?= $lbl; ?></option><?php endforeach; ?>
                    </select></div>
                <div class="col-6"><label class="small ymo-muted">Odometer (km)</label><input class="form-control form-control-sm" type="number" min="0" name="odometer_km" value="<?= html_escape((string) $wo['odometer_km']); ?>"></div>
                <div class="col-6"><label class="small ymo-muted">Fuel type</label>
                    <select class="form-select form-select-sm" name="fuel_type"><option value="">—</option><?php foreach (array('petrol' => 'Petrol', 'diesel' => 'Diesel', 'cng' => 'CNG', 'electric' => 'Electric', 'hybrid' => 'Hybrid', 'lpg' => 'LPG') as $k => $lbl): ?><option value="<?= $k; ?>" <?= ($wo['fuel_type'] ?? '') === $k ? 'selected' : ''; ?>><?= $lbl; ?></option><?php endforeach; ?></select></div>
                <div class="col-6"><label class="small ymo-muted">Transmission</label>
                    <select class="form-select form-select-sm" name="transmission"><option value="">—</option><?php foreach (array('mt' => 'MT', 'at' => 'AT', 'amt' => 'AMT', 'cvt' => 'CVT', 'dct' => 'DCT') as $k => $lbl): ?><option value="<?= $k; ?>" <?= ($wo['transmission'] ?? '') === $k ? 'selected' : ''; ?>><?= $lbl; ?></option><?php endforeach; ?></select></div>
                <div class="col-12"><?php $this->load->view('admin/work_orders/_fuel_gauge', array('value' => $wo['fuel_pct'], 'id' => 'wo_fuel_edit')); ?></div>
                <div class="col-6"><label class="small ymo-muted">Service advisor</label>
                    <select class="form-select form-select-sm" name="advisor_id"><option value="">—</option><?php foreach ($admins as $a): ?><option value="<?= (int) $a['id']; ?>" <?= (int) $wo['advisor_id'] === (int) $a['id'] ? 'selected' : ''; ?>><?= html_escape($a['name']); ?></option><?php endforeach; ?></select></div>
                <div class="col-6"><label class="small ymo-muted">Bay</label><input class="form-control form-control-sm" name="bay" maxlength="20" value="<?= html_escape($wo['bay']); ?>"></div>
                <div class="col-12"><label class="small ymo-muted">Technicians</label>
                    <div class="border rounded p-2" style="max-height:9rem;overflow:auto">
                        <?php foreach ($tech_list as $a): ?>
                            <label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="technicians[]" value="<?= (int) $a['id']; ?>" <?= in_array((int) $a['id'], $tech_ids, TRUE) ? 'checked' : ''; ?>> <span class="form-check-label"><?= html_escape($a['name']); ?><?php if ($a['workshop'] !== '' && isset($workshops[$a['workshop']])): ?> <span class="ymo-muted">· <?= html_escape($workshops[$a['workshop']]['label']); ?></span><?php endif; ?></span></label>
                        <?php endforeach; ?>
                        <?php if (!$tech_list): ?><span class="small ymo-muted">No technicians yet.<?php if (crm_can('technicians.manage')): ?> <a href="<?= admin_url('technicians'); ?>">Add them</a> so they can use the phone screen.<?php endif; ?></span><?php endif; ?>
                    </div></div>
                <div class="col-12"><label class="small ymo-muted">Expected delivery</label><input class="form-control form-control-sm" type="datetime-local" name="expected_delivery_at" value="<?= $wo['expected_delivery_at'] ? date('Y-m-d\TH:i', strtotime($wo['expected_delivery_at'])) : ''; ?>"></div>
                <div class="col-12"><label class="small ymo-muted">Customer complaint</label><textarea class="form-control form-control-sm" name="complaint" rows="2" maxlength="3000"><?= html_escape((string) $wo['complaint']); ?></textarea></div>
                <div class="col-12"><label class="small ymo-muted">Workshop instructions</label><textarea class="form-control form-control-sm" name="instructions" rows="2" maxlength="3000" placeholder="For the technicians, e.g. keep old parts in the boot"><?= html_escape((string) $wo['instructions']); ?></textarea></div>
                <div class="col-12">
                    <a class="small" data-bs-toggle="collapse" href="#wo-lpo" role="button">Company / insurance LPO<?= $wo['lpo_number'] !== '' ? ': '.html_escape($wo['lpo_number']) : ''; ?></a>
                    <div class="collapse <?= $wo['lpo_number'] !== '' ? 'show' : ''; ?>" id="wo-lpo"><div class="row g-2 mt-1">
                        <div class="col-12"><input class="form-control form-control-sm" name="lpo_number" maxlength="40" placeholder="LPO number" value="<?= html_escape($wo['lpo_number']); ?>"></div>
                        <div class="col-6"><input class="form-control form-control-sm" type="date" name="lpo_date" value="<?= html_escape((string) $wo['lpo_date']); ?>"></div>
                        <div class="col-6"><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="lpo_amount" placeholder="Amount" value="<?= html_escape((string) $wo['lpo_amount']); ?>"></div>
                    </div></div>
                </div>
                <div class="col-12"><label class="small ymo-muted" for="wo_tags">Tags <span class="ymo-muted">(comma separated, e.g. PUNE G1, REPEAT)</span></label>
                    <input class="form-control form-control-sm" id="wo_tags" name="tags" maxlength="255" list="wo_tag_list" value="<?= html_escape((string) ($wo['tags'] ?? '')); ?>" autocomplete="off">
                    <datalist id="wo_tag_list"><?php foreach ($tag_list as $t): ?><option value="<?= html_escape($t); ?>"></option><?php endforeach; ?></datalist>
                    <?php if ($tag_list): ?><div class="d-flex flex-wrap gap-1 mt-1"><?php foreach (array_slice($tag_list, 0, 10) as $t): ?><button type="button" class="btn btn-sm btn-light border py-0 px-2 wo-tag-add" style="min-height:0;font-size:.75rem" data-tag="<?= html_escape($t); ?>">+ <?= html_escape($t); ?></button><?php endforeach; ?></div><?php endif; ?>
                </div>
            </div>
            <label class="form-check small mt-2 mb-0"><input class="form-check-input" type="checkbox" name="notify_customer" value="1" <?= (int) $wo['notify_customer'] ? 'checked' : ''; ?>> <span class="form-check-label">WhatsApp the customer when work starts, the car is ready and when delivered</span></label>
            <?php if (!empty($can_edit)): ?><button class="btn btn-sm btn-primary mt-3">Save details</button><?php endif; ?>
        </fieldset>
        <?= form_close(); ?>
    </div>

    <!-- Car history -->
    <div class="ymo-card mb-3">
        <h3 class="h6">This car's earlier work orders</h3>
        <?php if (!$history): ?><p class="small ymo-muted mb-0">None in the CRM yet.</p><?php endif; ?>
        <ul class="list-unstyled small mb-0">
            <?php foreach ($history as $h): ?>
                <li class="mb-1"><a href="<?= admin_url('job-cards/'.(int) $h['id']); ?>"><?= html_escape($h['ro_number']); ?></a> · <?= html_escape(date('d M Y', strtotime($h['created_at']))); ?> · <?= $S[$h['status']] ?? $h['status']; ?> · <?= $money($h['grand_total']); ?><?= $h['odometer_km'] !== NULL ? ' · '.number_format((int) $h['odometer_km']).' km' : ''; ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
</div>

<script>
(function () {
    // Quick tag buttons add a tag to the Tags box.
    document.querySelectorAll('.wo-tag-add').forEach(function (b) {
        b.addEventListener('click', function () {
            var box = document.getElementById('wo_tags'), t = b.getAttribute('data-tag');
            var have = box.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean);
            if (have.map(function (x) { return x.toLowerCase(); }).indexOf(t.toLowerCase()) === -1) { have.push(t); }
            box.value = have.join(', ');
        });
    });
    // Status buttons: a reason for Returned / On hold; a confirm for Delivered.
    document.querySelectorAll('.wo-status-form').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            var to = f.getAttribute('data-to');
            if (to === 'returned' || to === 'on_hold') {
                var why = window.prompt(to === 'returned' ? 'Why is the car going back without work?' : 'Why is the job on hold? (e.g. waiting for parts, customer approval)');
                if (why === null) { e.preventDefault(); return; }
                f.querySelector('[name=note]').value = why;
            } else if (to === 'delivered') {
                if (!window.confirm(<?= json_encode(!empty($wo['booking_id']) ? 'Mark as delivered? The booking is marked Completed and the customer gets the usual message.' : 'Mark as delivered?'); ?>)) { e.preventDefault(); }
            }
        });
    });

    // Catalogue picker for "Add a line".
    var form = document.getElementById('wo-add');
    if (!form) { return; }
    var input = document.getElementById('wo_item_name'), list = document.getElementById('wo_pick'), itemId = document.getElementById('wo_item_id');
    var rate = document.getElementById('wo_rate'), tax = document.getElementById('wo_tax'), incl = document.getElementById('wo_incl');
    var url = <?= json_encode(admin_url('job-cards/catalog-search')); ?>, timer = null, items = [], active = -1;
    function type() { return form.querySelector('[name=type]:checked').value; }
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function render() {
        if (!items.length) { list.hidden = true; return; }
        list.innerHTML = items.map(function (it, i) {
            var price = it.rate === null ? '<span class="text-muted">price on job</span>' : '&#8377; ' + it.rate.toLocaleString('en-IN');
            return '<button type="button" data-i="' + i + '" class="' + (i === active ? 'active' : '') + '"><strong>' + esc(it.name) + '</strong> <span class="float-end small">' + price + '</span>' + (it.code ? '<br><span class="small text-muted">' + esc(it.code) + '</span>' : '') + '</button>';
        }).join('');
        list.hidden = false;
    }
    function choose(i) {
        var it = items[i]; if (!it) { return; }
        input.value = it.name; itemId.value = it.id;
        if (it.rate !== null) { rate.value = it.rate; } else { rate.value = ''; rate.focus(); }
        if (it.tax_pct !== null) { tax.value = it.tax_pct; }
        incl.value = String(it.tax_inclusive);
        items = []; render();
        if (it.rate !== null) { form.querySelector('[name=qty]').focus(); }
    }
    function search() {
        var q = input.value.trim(); itemId.value = '';
        if (q.length < 2) { items = []; render(); return; }
        fetch(url + '?type=' + type() + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); }).then(function (d) { items = d.items || []; active = -1; render(); }).catch(function () {});
    }
    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 200); });
    input.addEventListener('keydown', function (e) {
        if (list.hidden) { return; }
        if (e.key === 'ArrowDown') { active = Math.min(items.length - 1, active + 1); render(); e.preventDefault(); }
        else if (e.key === 'ArrowUp') { active = Math.max(0, active - 1); render(); e.preventDefault(); }
        else if (e.key === 'Enter' && active >= 0) { choose(active); e.preventDefault(); }
        else if (e.key === 'Escape') { items = []; render(); }
    });
    list.addEventListener('mousedown', function (e) { var b = e.target.closest('button'); if (b) { e.preventDefault(); choose(+b.getAttribute('data-i')); } });
    input.addEventListener('blur', function () { setTimeout(function () { items = []; render(); }, 150); });
    form.querySelectorAll('[name=type]').forEach(function (r) { r.addEventListener('change', function () { itemId.value = ''; search(); }); });
})();
(function () {
    var csrfName = <?= json_encode($this->security->get_csrf_token_name()); ?>, csrfHash = <?= json_encode($this->security->get_csrf_hash()); ?>;
    Array.prototype.forEach.call(document.querySelectorAll('.wo-photo-send'), function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var text = prompt('Send this photo to the customer on WhatsApp. Message with it (they get Approve / Call me buttons):', 'Photo from the workshop');
            if (text === null) { return; }
            var f = document.createElement('form'); f.method = 'post'; f.action = a.getAttribute('data-url');
            [[csrfName, csrfHash], ['text', text]].forEach(function (kv) { var i = document.createElement('input'); i.type = 'hidden'; i.name = kv[0]; i.value = kv[1]; f.appendChild(i); });
            document.body.appendChild(f); f.submit();
        });
    });
})();
</script>
