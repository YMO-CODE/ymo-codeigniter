<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><?php $this->load->view('pdf/_style'); ?></head>
<body>
<?php $this->load->view('pdf/_head', array('biz' => $biz, 'workshop' => $workshop, 'doc_kind' => 'ESTIMATE', 'doc_no' => $est['es_number'],
    'doc_date' => date('d M Y', strtotime($est['created_at'])), 'doc_extra' => !empty($est['ro_number']) ? 'Work order '.$est['ro_number'] : '')); ?>
<table class="grid" cellpadding="0" cellspacing="0">
  <tr><td class="label">Customer</td><td><strong><?= html_escape($est['customer_name']); ?></strong> · <?= html_escape($est['customer_mobile']); ?></td>
      <td class="label">Car</td><td><strong><?= html_escape($est['vehicle_number']); ?></strong> · <?= html_escape(trim($est['vehicle_make'].' '.$est['vehicle_variant'])); ?></td></tr>
  <tr><td class="label">Odometer</td><td><?= $est['odometer_km'] !== NULL ? number_format((int) $est['odometer_km']).' km' : '-'; ?></td>
      <td class="label">Advisor</td><td><?= html_escape($est['advisor_name'] ?: '-'); ?></td></tr>
</table>
<?php if (trim((string) $est['remark']) !== ''): ?><div class="box"><span class="muted">Your remark:</span> <?= html_escape($est['remark']); ?></div><?php endif; ?>
<?php $this->load->view('pdf/_lines', array('lines' => $lines, 'total_label' => 'Estimated total')); ?>
<div class="how"><strong>To approve:</strong> tap <strong>Approve</strong> under this message on WhatsApp, or open <?= html_escape($link); ?> to choose items and approve. Tap <strong>Call me</strong> and our service advisor will explain each item.</div>
<div class="foot">This is an estimate, not a tax invoice. Prices of parts can change slightly with availability; we will tell you before any change. Free wheel alignment or wiper blades with every service.</div>
</body></html>
