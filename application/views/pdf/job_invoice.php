<?php defined('BASEPATH') OR exit('No direct script access allowed');
/* Tax invoice for a work order, in the shared OkMechanic-style layout (see _head / _lines / _totals). */
$inter = $inv['gst_type'] === 'inter';
$cancelled = $inv['status'] === 'cancelled';
$f2 = function ($n) { return number_format((float) $n, 2); };
$veh = trim((string) $inv['vehicle']);
$plate = preg_replace('/\s.*$/', '', $veh);
$car_line = trim(preg_replace('/^[\s·•,\-]+/u', '', mb_substr($veh, mb_strlen($plate))));
$place = ($seller['state'] ?? '').(!empty($seller['state_code']) ? ' ('.$seller['state_code'].')' : '');

$left = '<div class="h" style="margin-top:0">Amount in words</div><div class="b">'.html_escape($words).'</div>';
if (trim((string) $settings['bill_bank_text']) !== '') {
    $left .= '<div class="h">Bank Details</div><div>'.nl2br(html_escape(trim($settings['bill_bank_text']))).'</div>';
}
if (!$cancelled && (float) $inv['balance'] > 0) {
    $left .= '<div class="h">Pay by UPI</div><table><tr>'
        .($qr_png !== '' ? '<td style="width:104px"><img class="qr" src="'.$qr_png.'" alt=""></td>' : '')
        .'<td style="padding-left:6px">'.($qr_png !== '' ? 'Scan with any UPI app<br>UPI ID: <b>'.html_escape($settings['bill_upi_vpa']).'</b><br>' : '')
        .'Pay online: <span style="color:#1e88e5">'.html_escape(preg_replace('#^https?://#', '', $pay_url)).'</span></td></tr></table>';
}
if ($payments) {
    $left .= '<div class="h">Payments received</div>';
    foreach ($payments as $p) {
        $left .= '<div>&#8377; '.$f2($p['amount']).' by '.html_escape(Crm_billing_model::MODES[$p['mode']] ?? $p['mode']).' on '.html_escape(date('d-m-Y', strtotime($p['paid_at']))).($p['reference'] !== '' ? ' ('.html_escape($p['reference']).')' : '').'</div>';
    }
}
$rows = array(array('Sub Total', $inv['subtotal'], ''));
if ($inter) {
    $rows[] = array('IGST', $inv['igst'], '');
} else {
    $rows[] = array('CGST', $inv['cgst'], '');
    $rows[] = array('SGST/UGST', $inv['sgst'], '');
}
if ((float) $inv['round_off'] != 0) { $rows[] = array('Round off', $inv['round_off'], ''); }
$rows[] = array('Grand Total', $inv['grand_total'], 'g');
$rows[] = array('Paid Amount', $inv['paid'], 'paid');
$rows[] = array('Outstanding', $cancelled ? 0 : $inv['balance'], (float) $inv['balance'] > 0 && !$cancelled ? 'due' : '');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title><?= html_escape($inv['invoice_number']); ?></title><?php $this->load->view('pdf/_style'); ?></head>
<body>
<?php $this->load->view('pdf/_head', array(
    'seller' => $seller, 'title' => 'TAX INVOICE', 'no_label' => 'Invoice No.', 'no' => $inv['invoice_number'], 'date' => date('d-m-Y', strtotime($inv['invoice_date'])),
    'meta'   => array('Work order' => $ro, 'Place of supply' => $place, 'Reverse charge' => 'No'),
    'party'  => array('name' => $inv['bill_name'], 'mobile' => $inv['bill_mobile'], 'address' => $inv['bill_address'], 'gstin' => $inv['bill_gstin']),
    'car'    => array('plate' => $plate, 'line' => $car_line, 'odometer' => $inv['odometer_km']),
    'stamp'  => $cancelled ? 'CANCELLED' : ($inv['status'] === 'paid' ? 'PAID' : ''),
)); ?>
<?php $this->load->view('pdf/_lines', array('lines' => $lines, 'inter' => $inter, 'sac' => $settings['bill_sac_service'], 'hsn' => $settings['bill_hsn_part'])); ?>
<?php $this->load->view('pdf/_totals', array('left' => $left, 'rows' => $rows)); ?>
<div class="terms">
  <?php if (trim((string) $settings['bill_terms']) !== ''): ?><div><b>Terms:</b> <?= nl2br(html_escape(trim($settings['bill_terms']))); ?></div><?php endif; ?>
  <?php if ($inv['notes'] !== ''): ?><div><?= nl2br(html_escape($inv['notes'])); ?></div><?php endif; ?>
  <div>This is a computer-generated invoice.<?= $cancelled ? ' Cancelled on '.html_escape(date('d-m-Y', strtotime($inv['cancelled_at']))).($inv['cancel_reason'] !== '' ? ': '.html_escape($inv['cancel_reason']) : '').'.' : ''; ?></div>
</div>
</body></html>
