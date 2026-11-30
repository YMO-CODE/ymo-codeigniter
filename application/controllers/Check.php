<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Customer's check-in inspection report: www.yourmechaniconline.com/check/<token>.
 * The 24-character token is the only key (sent to the customer on WhatsApp). Completed reports only.
 */
class Check extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (function_exists('ymo_load_db_settings')) {
            ymo_load_db_settings();
        }
        $this->load->model(array('crm_inspection_model', 'crm_work_order_model'));
    }

    public function show($token = '')
    {
        $insp = $this->crm_inspection_model->find_by_token($token);
        if (!$insp || $insp['status'] !== 'done') {
            show_404();
        }
        $wo = $this->crm_work_order_model->find($insp['work_order_id']);
        if (!$wo) {
            show_404();
        }
        $items = $this->crm_inspection_model->items($insp['id']);
        $biz_file = APPPATH.'config/marketing_business.php';
        $biz = is_file($biz_file) ? (require $biz_file) : array();
        $wa = preg_replace('/\D/', '', (string) ($biz['whatsapp_e164'] ?? ''));
        $this->output->set_header('X-Robots-Tag: noindex, nofollow')->set_header('Cache-Control: no-store')
            ->set_header('Referrer-Policy: no-referrer');
        $this->load->view('check/show', array(
            'insp'     => $insp,
            'wo'       => $wo,
            'items'    => $items,
            'counts'   => Crm_inspection_model::counts($items),
            'brand'    => $biz['brand_name'] ?? 'Your Mechanic Online',
            'phone'    => $biz['phone_display'] ?? '',
            'phone_e164' => $biz['phone_e164'] ?? '',
            'wa_link'  => $wa !== '' ? 'https://wa.me/'.$wa.'?text='.rawurlencode('Hi, I have a question about the inspection report for '.$wo['ro_number'].'.') : '',
        ));
    }
}
