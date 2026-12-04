<?php defined('BASEPATH') OR exit('No direct script access allowed');
$S = Crm_work_order_model::STATUSES;
$billable = array_values(array_filter($lines, function ($l) { return $l['approval'] !== 'declined'; }));
$assets = Crm_work_order_model::split_list($wo['assets'] ?? '');
$issues = Crm_work_order_model::split_list($wo['issues'] ?? ''); ?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><?php $this->load->view('pdf/_style'); ?></head>
<body>
<?php $this->load->view('pdf/_head', array('biz' => $biz, 'workshop' => $workshop, 'doc_kind' => 'WORK ORDER', 'doc_no' => $wo['ro_number'],
    'doc_date' => date('d M Y, h:i A', strtotime($wo['created_at'])), 'doc_extra' => 'Status: '.($S[$wo['status']] ?? $wo['status']))); ?>
<table class="grid" cellpadding="0" cellspacing="0">
  <tr><td class="label">Customer</td><td><strong><?= html_escape($wo['customer_name']); ?></strong> · <?= html_escape($wo['customer_mobile']); ?></td>
      <td class="label">Car</td><td><strong><?= html_escape($wo['vehicle_number']); ?></strong> · <?= html_escape(trim($wo['vehicle_make'].' '.$wo['vehicle_variant'].' '.ucfirst((string) ($wo['fuel_type'] ?? '')).' '.strtoupper((string) ($wo['transmission'] ?? '')))); ?></td></tr>
  <tr><td class="label">Odometer</td><td><?= $wo['odometer_km'] !== NULL ? number_format((int) $wo['odometer_km']).' km' : '-'; ?> · Fuel <?= $wo['fuel_pct'] !== NULL ? (int) $wo['fuel_pct'].'%' : '-'; ?></td>
      <td class="label">Supervisor</td><td><?= html_escape($wo['advisor_name'] ?: '-'); ?></td></tr>
  <tr><td class="label">Expected by</td><td><?= $wo['expected_delivery_at'] ? html_escape(date('d M Y, h:i A', strtotime($wo['expected_delivery_at']))) : '-'; ?></td>
      <td class="label">Technicians</td><td><?= html_escape($techs ? implode(', ', array_column($techs, 'name')) : '-'); ?></td></tr>
  <?php if ($wo['lpo_number'] !== ''): ?><tr><td class="label">LPO</td><td colspan="3"><?= html_escape($wo['lpo_number']); ?><?= $wo['lpo_date'] ? ' · '.html_escape(date('d M Y', strtotime($wo['lpo_date']))) : ''; ?></td></tr><?php endif; ?>
</table>
<?php if (trim((string) $wo['complaint']) !== ''): ?><div class="box"><span class="muted">Customer remark:</span> <?= html_escape($wo['complaint']); ?></div><?php endif; ?>
<?php if ($issues): ?><div class="box"><span class="muted">Issues:</span> <?= html_escape(implode(' · ', $issues)); ?></div><?php endif; ?>
<?php if ($assets): ?><div class="box"><span class="muted">Belongings in the car:</span> <?= html_escape(implode(' · ', $assets)); ?></div><?php endif; ?>
<?php if ($billable): $this->load->view('pdf/_lines', array('lines' => $billable, 'total_label' => 'Estimated total', 'show_done' => TRUE)); endif; ?>
<div class="foot">This work order is not a tax invoice. Any extra work found during service is done only after your approval.</div>
<table class="sign" cellpadding="0" cellspacing="0"><tr><td>Customer signature</td><td style="border-left:24px solid #fff">Service advisor</td></tr></table>
</body></html>
