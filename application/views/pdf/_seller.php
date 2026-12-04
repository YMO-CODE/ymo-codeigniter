<?php defined('BASEPATH') OR exit('No direct script access allowed');
/* Seller block for PDFs that are not given one: the billing setup details (same as on job card invoices). */
$CI =& get_instance();
$CI->load->model('crm_billing_model');
if ($CI->crm_billing_model->ensure_schema()) {
    $GLOBALS['ymo_pdf_seller'] = $CI->crm_billing_model->seller_for(isset($ws) ? (string) $ws : '');
    $GLOBALS['ymo_pdf_settings'] = $CI->crm_billing_model->settings();
} else {
    $GLOBALS['ymo_pdf_seller'] = array('brand' => 'Your Mechanic Online', 'phone' => '+91 75587 83868', 'email' => 'contactus@yourmechaniconline.com');
    $GLOBALS['ymo_pdf_settings'] = array('bill_sac_service' => '998714', 'bill_hsn_part' => '8708', 'bill_bank_text' => '', 'bill_terms' => '');
}
