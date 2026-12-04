<?php defined('BASEPATH') OR exit('No direct script access allowed');
$S = Crm_work_order_model::STATUSES;
$billable = array_values(array_filter($lines, function ($l) { return $l['approval'] !== 'declined'; }));
$assets = Crm_work_order_model::split_list($wo['assets'] ?? '');
$issues = Crm_work_order_model::split_list($wo['issues'] ?? '');
$sum = function ($k) use ($billable) { return array_sum(array_map(function ($l) use ($k) { return (float) $l[$k]; }, $billable)); };
$tax = $sum('tax_amount');
$car_line = trim(implode(' • ', array_filter(array($wo['vehicle_make'], $wo['vehicle_variant'], ucfirst((string) ($wo['fuel_type'] ?? '')), strtoupper((string) ($wo['transmission'] ?? ''))), 'strlen')));
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><?php $this->load->view('pdf/_style'); ?></head>
<body>
<?php $this->load->view('pdf/_head', array(
    'seller' => $seller, 'title' => 'WORK ORDER', 'no_label' => 'Work Order No.', 'no' => $wo['ro_number'], 'date' => date('d-m-Y', strtotime($wo['created_at'])),
    'meta'   => array('Status' => $S[$wo['status']] ?? $wo['status'], 'Expected delivery' => $wo['expected_delivery_at'] ? date('d-m-Y h:i A', strtotime($wo['expected_delivery_at'])) : '',
                      'Supervisor' => $wo['advisor_name'] ?? '', 'Technician' => $techs ? implode(', ', array_column($techs, 'name')) : '', 'LPO' => $wo['lpo_number'] ?? ''),
    'party'  => array('name' => $wo['customer_name'], 'mobile' => $wo['customer_mobile']),
    'car'    => array('plate' => $wo['vehicle_number'], 'line' => $car_line, 'odometer' => $wo['odometer_km'], 'extra' => $wo['fuel_pct'] !== NULL ? 'Fuel : '.(int) $wo['fuel_pct'].'%' : ''),
)); ?>
<?php if (trim((string) $wo['complaint']) !== '' || $issues || $assets): ?>
<div class="note">
  <?php if (trim((string) $wo['complaint']) !== ''): ?><div><b>Customer remark:</b> <?= html_escape($wo['complaint']); ?></div><?php endif; ?>
  <?php if ($issues): ?><div><b>Issues:</b> <?= html_escape(implode('  ·  ', $issues)); ?></div><?php endif; ?>
  <?php if ($assets): ?><div><b>Belongings in the car:</b> <?= html_escape(implode('  ·  ', $assets)); ?></div><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($billable): $this->load->view('pdf/_lines', array('lines' => $billable, 'sac' => $sac, 'hsn' => $hsn, 'show_done' => TRUE)); ?>
<?php $this->load->view('pdf/_totals', array(
    'left' => '<div class="h" style="margin-top:0">Amount in words</div><div class="b">'.html_escape($words).'</div>',
    'rows' => array(array('Sub Total', $sum('taxable'), ''), array('CGST', $tax / 2, ''), array('SGST/UGST', $tax / 2, ''), array('Estimated Total', $sum('amount'), 'g')),
)); ?>
<?php else: ?><div class="note">Services and parts will be added after inspection; we will share the estimate for your approval.</div><?php endif; ?>
<div class="terms">This work order is not a tax invoice. I authorise the work listed above. Any extra work found during service is done only after my approval. Please remove valuables from the car; belongings listed above are noted at check-in. <?= html_escape($offer); ?></div>
</body></html>
