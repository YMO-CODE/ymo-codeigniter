<?php defined('BASEPATH') OR exit('No direct script access allowed');
$sum = function ($k) use ($lines) { return array_sum(array_map(function ($l) use ($k) { return (float) $l[$k]; }, $lines)); };
$tax = $sum('tax_amount');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><?php $this->load->view('pdf/_style'); ?></head>
<body>
<?php $this->load->view('pdf/_head', array(
    'seller' => $seller, 'title' => 'ESTIMATE', 'no_label' => 'Estimate No.', 'no' => $est['es_number'], 'date' => date('d-m-Y', strtotime($est['created_at'])),
    'meta'   => array('Work order' => $est['ro_number'] ?? '', 'Valid till' => date('d-m-Y', strtotime($est['created_at'].' +7 days')), 'Advisor' => $est['advisor_name'] ?? ''),
    'party'  => array('name' => $est['customer_name'], 'mobile' => $est['customer_mobile'], 'address' => $est['customer_address'] ?? ''),
    'car'    => array('plate' => $est['vehicle_number'], 'line' => trim($est['vehicle_make'].' • '.$est['vehicle_variant'], ' •'), 'odometer' => $est['odometer_km'], 'extra' => $est['fuel_pct'] !== NULL && $est['fuel_pct'] !== '' ? 'Fuel : '.(int) $est['fuel_pct'].'%' : ''),
)); ?>
<?php if (trim((string) $est['remark']) !== ''): ?><div class="note"><b>Your remark:</b> <?= html_escape($est['remark']); ?></div><?php endif; ?>
<?php $this->load->view('pdf/_lines', array('lines' => $lines, 'sac' => $sac, 'hsn' => $hsn)); ?>
<?php $this->load->view('pdf/_totals', array(
    'left' => '<div class="h" style="margin-top:0">Amount in words</div><div class="b">'.html_escape($words).'</div>'
            .'<div class="h">How to approve</div><div>Tap <b>Approve</b> under our WhatsApp message, or open the link below, untick anything you don\'t want and approve. Tap <b>Call me</b> and our service advisor will explain each item.</div>'
            .'<div style="margin-top:3px;color:#1e88e5">'.html_escape(preg_replace('#^https?://#', '', $link)).'</div>',
    'rows' => array(array('Sub Total', $sum('taxable'), ''), array('CGST', $tax / 2, ''), array('SGST/UGST', $tax / 2, ''), array('Estimated Total', $sum('amount'), 'g')),
)); ?>
<div class="terms">This is an estimate, not a tax invoice. Prices of parts can change slightly with availability; we will tell you before any change. Any extra work found during service is done only after your approval. <?= html_escape($offer); ?></div>
</body></html>
