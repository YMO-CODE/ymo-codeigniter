<?php defined('BASEPATH') OR exit('No direct script access allowed');
/* Booking service invoice (bookings module), in the shared OkMechanic-style layout. */
$inv = $invoice;
$this->load->view('pdf/_seller');
$seller = $GLOBALS['ymo_pdf_seller'];
$settings = $GLOBALS['ymo_pdf_settings'];
$rate = (float) $inv['gst_rate'];
$inter = $inv['gst_type'] === 'inter';
$lines = array();
foreach ($inv['lines'] as $l) {
    $base = (float) $l['amount'];
    $tax = $rate > 0 && $inv['gst_type'] !== 'none' ? $base * $rate / 100 : 0;
    $lines[] = array('type' => 'service', 'name' => $l['description'], 'qty' => 1, 'rate' => $base, 'tax_pct' => $tax > 0 ? $rate : 0,
        'taxable' => $base, 'tax_amount' => $tax, 'amount' => $base + $tax);
}
$rows = array(array('Sub Total', $inv['subtotal'], ''));
if ($inter) {
    $rows[] = array('IGST', $inv['igst_amount'], '');
} elseif ($rate > 0) {
    $rows[] = array('CGST', $inv['cgst_amount'], '');
    $rows[] = array('SGST/UGST', $inv['sgst_amount'], '');
}
$rows[] = array('Grand Total', $inv['grand_total'], 'g');
$left = '';
if (class_exists('Job_invoice_service') || is_file(APPPATH.'libraries/Job_invoice_service.php')) {
    $this->load->library('job_invoice_service');
    $left .= '<div class="h" style="margin-top:0">Amount in words</div><div class="b">'.html_escape(Job_invoice_service::rupees_in_words(round((float) $inv['grand_total']))).'</div>';
}
if (trim((string) ($settings['bill_bank_text'] ?? '')) !== '') {
    $left .= '<div class="h">Bank Details</div><div>'.nl2br(html_escape(trim($settings['bill_bank_text']))).'</div>';
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title><?= html_escape($inv['invoice_number']); ?></title><?php $this->load->view('pdf/_style'); ?></head>
<body>
<?php $this->load->view('pdf/_head', array(
    'seller' => $seller, 'title' => 'INVOICE', 'no_label' => 'Invoice No.', 'no' => $inv['invoice_number'], 'date' => date('d-m-Y', strtotime($inv['created_at'])),
    'meta'   => array('Booking' => $inv['booking_reference'] ?? '', 'Package' => $inv['package_name'] ?? ''),
    'party'  => array('name' => $inv['user_name'], 'mobile' => $inv['user_mobile']),
    'car'    => array('plate' => $inv['vehicle_number'], 'line' => trim(($inv['vehicle_make'] ?? '').' • '.($inv['vehicle_variant'] ?? ''), ' •')),
)); ?>
<?php $this->load->view('pdf/_lines', array('lines' => $lines, 'inter' => $inter, 'sac' => $settings['bill_sac_service'] ?? '998714', 'hsn' => $settings['bill_hsn_part'] ?? '')); ?>
<?php $this->load->view('pdf/_totals', array('left' => $left, 'rows' => $rows)); ?>
<div class="terms">
  <?php if (!empty($inv['notes'])): ?><div><b>Notes:</b> <?= nl2br(html_escape($inv['notes'])); ?></div><?php endif; ?>
  <?php if (trim((string) ($settings['bill_terms'] ?? '')) !== ''): ?><div><b>Terms:</b> <?= nl2br(html_escape(trim($settings['bill_terms']))); ?></div><?php endif; ?>
  <div>Prepared by <?= html_escape($inv['created_by_name'] ?? ''); ?>. This is a computer-generated invoice.</div>
</div>
</body></html>
