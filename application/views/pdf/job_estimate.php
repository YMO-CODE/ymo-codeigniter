<?php defined('BASEPATH') OR exit('No direct script access allowed');
/* Work order estimate sent on WhatsApp (Approve / Call me), in the shared OkMechanic-style layout. */
$ws = $wo['workshop'];
$this->load->view('pdf/_seller', array('ws' => $ws));
$seller = $GLOBALS['ymo_pdf_seller'];
$settings = $GLOBALS['ymo_pdf_settings'];
$est_ids = array_map('intval', array_column($lines, 'id'));
$others = array_values(array_filter($all, function ($l) use ($est_ids) { return !in_array((int) $l['id'], $est_ids, TRUE); }));
$sum = function (array $ls, $k) { return array_sum(array_map(function ($l) use ($k) { return (float) $l[$k]; }, $ls)); };
$tax = $sum($lines, 'tax_amount');
$this->load->library('job_invoice_service');
$rows = array(array('Sub Total', $sum($lines, 'taxable'), ''), array('CGST', $tax / 2, ''), array('SGST/UGST', $tax / 2, ''),
    array($est['scope'] === 'all' ? 'Estimated Total' : 'This estimate', $sum($lines, 'amount'), 'g'));
if ($others) {
    $rows[] = array('Work already agreed', $sum($others, 'amount'), '');
    $rows[] = array('Job total with this', $sum($all, 'amount'), 'due');
}
$left = '<div class="h" style="margin-top:0">Amount in words</div><div class="b">'.html_escape(Job_invoice_service::rupees_in_words(round($sum($lines, 'amount')))).'</div>'
      .'<div class="h">How to approve</div><div>Tap <b>Approve</b> under this message on WhatsApp. Tap <b>Call me</b> and our service advisor will explain each item.'
      .($est['scope'] === 'all' ? '' : ' This additional work is done only after you approve it.').'</div>';
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><?php $this->load->view('pdf/_style'); ?></head>
<body>
<?php $this->load->view('pdf/_head', array(
    'seller' => $seller, 'title' => 'ESTIMATE', 'no_label' => 'Estimate No.', 'no' => $wo['ro_number'].'/'.(int) $est['number'], 'date' => date('d-m-Y', strtotime($est['sent_at'])),
    'meta'   => array('Work order' => $wo['ro_number'], 'Advisor' => $wo['advisor_name'] ?? ''),
    'party'  => array('name' => $wo['customer_name'], 'mobile' => $wo['customer_mobile'], 'address' => $wo['customer_address'] ?? ''),
    'car'    => array('plate' => $wo['vehicle_number'], 'line' => trim($wo['vehicle_make'].' • '.$wo['vehicle_variant'], ' •'), 'odometer' => $wo['odometer_km']),
)); ?>
<?php if (trim((string) $note) !== ''): ?><div class="note"><?= nl2br(html_escape($note)); ?></div><?php endif; ?>
<?php $this->load->view('pdf/_lines', array('lines' => $lines, 'sac' => $settings['bill_sac_service'] ?? '998714', 'hsn' => $settings['bill_hsn_part'] ?? '')); ?>
<?php $this->load->view('pdf/_totals', array('left' => $left, 'rows' => $rows)); ?>
<div class="terms">This is an estimate, not a tax invoice. Prices of parts can change slightly with availability; we will tell you before any change. Final bill is issued at delivery.</div>
</body></html>
