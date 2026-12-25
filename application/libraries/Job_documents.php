<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * PDFs of estimates (ES) and work orders (RO), and sending them to the customer from the
 * business WhatsApp number (Cloud API), not from the advisor's own WhatsApp.
 *
 *  - Estimate: template estimate_sent (PDF + Approve / Call me), with the estimate link in the text.
 *    Approve / Call me taps come back through the webhook (Work_order_customer::handle_reply).
 *  - Work order: template work_order_sent (PDF). Until Meta approves that template the PDF still
 *    goes out as a normal document when the customer has messaged us in the last 24 hours.
 * Invoices keep their own sender (Job_invoice_service::send_whatsapp).
 */
class Job_documents
{
    protected $CI;
    protected $last_error = '';
    /** Raw WhatsApp error of the last failed send (for the delivery tracker). */
    protected $last_raw_error = '';

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->model(array('crm_work_order_model', 'crm_estimate_model'));
        $this->CI->load->helper(array('crm', 'review'));
    }

    public function last_error()
    {
        return $this->last_error;
    }

    // ---- PDFs ----------------------------------------------------------------

    public function estimate_pdf(array $est)
    {
        $lines = array_values(array_filter($this->CI->crm_estimate_model->lines($est['id']), function ($l) { return (int) $l['selected'] === 1; }));
        return $this->_render('pdf/estimate', array(
            'est'   => $est,
            'lines' => $lines,
            'link'  => self::estimate_link($est),
        ) + $this->_common($est['workshop'], array_sum(array_column($lines, 'amount'))));
    }

    public function work_order_pdf(array $wo)
    {
        $lines = $this->CI->crm_work_order_model->lines($wo['id']);
        $total = array_sum(array_map(function ($l) { return $l['approval'] === 'declined' ? 0 : (float) $l['amount']; }, $lines));
        return $this->_render('pdf/work_order', array(
            'wo'    => $wo,
            'lines' => $lines,
            'techs' => $this->CI->crm_work_order_model->technicians($wo['id']),
        ) + $this->_common($wo['workshop'], $total));
    }

    public static function estimate_link(array $est)
    {
        return function_exists('ymo_marketing_url') ? ymo_marketing_url('estimate/'.$est['token']) : base_url('estimate/'.$est['token']);
    }

    // ---- WhatsApp --------------------------------------------------------------

    /** @return array [ok, message] */
    public function send_estimate(array $est, $admin_id, array $opts = array())
    {
        $retry_row = (int) ($opts['retry_row'] ?? 0);
        if (!$this->CI->crm_estimate_model->lines($est['id'])) {
            return array(FALSE, 'Add services or spare parts first.');
        }
        list($phone, $err) = $this->_phone($est['customer_mobile']);
        if ($err !== '') {
            return array(FALSE, $err);
        }
        $pdf = $this->estimate_pdf($est);
        if ($pdf === NULL) {
            return array(FALSE, 'Could not make the PDF: '.$this->last_error);
        }
        $this->CI->load->library('work_order_customer');
        $ref = $est['es_number'].($est['vehicle_number'] ? ' ('.$est['vehicle_number'].')' : '');
        $msg = 'Total '.Work_order_customer::rupees($est['grand_total']).'. See the items and approve online: '.self::estimate_link($est);
        list($ok, $mid, $via) = $this->_send_doc($phone, 'estimate_sent', array('ref' => $ref, 'msg' => $msg), $pdf, $est['es_number'].'.pdf',
            'Estimate '.$ref.'. '.$msg, (int) $admin_id, 'admin.estimate_send');
        $row = $this->_track('estimate', $est['id'], 'estimate', $admin_id, $ok ? $mid : NULL, $retry_row);
        if (!$ok) {
            return array(FALSE, $this->_fail_note('WhatsApp did not accept it: '.$this->last_error, $row));
        }
        $upd = array('wa_message_id' => $mid, 'sent_at' => date('Y-m-d H:i:s'));
        if ($est['status'] === 'draft') {
            $upd['status'] = 'sent';
        }
        $this->CI->crm_estimate_model->update($est['id'], $upd);
        if ($est['work_order_id']) {
            $this->CI->crm_work_order_model->log($est['work_order_id'], (int) $admin_id, 'wa', 'Estimate '.$est['es_number'].' sent on WhatsApp ('.Work_order_customer::rupees($est['grand_total']).')');
        }
        // Office copy (its Approve / Call me buttons do nothing: replies are matched to the customer's message).
        // Not again on an automatic resend: the office already has it.
        $copy = $retry_row ? NULL : $this->send_office_copy('estimate_sent', array('ref' => $ref, 'msg' => $msg), $pdf, $est['es_number'].'.pdf',
            'Estimate '.$ref.' for '.trim($est['customer_name'].' '.$est['customer_mobile']).'. '.$msg, (int) $admin_id, 'admin.estimate_send', $phone);
        return array(TRUE, 'Estimate '.$est['es_number'].' sent from the YMO WhatsApp number'.($via === 'template' ? ' with Approve / Call me buttons.' : ' (as a document; the customer replied in the last 24 hours).').self::copy_note($copy));
    }

    /** @return array [ok, message] */
    public function send_work_order(array $wo, $admin_id, array $opts = array())
    {
        $retry_row = (int) ($opts['retry_row'] ?? 0);
        list($phone, $err) = $this->_phone($wo['customer_mobile']);
        if ($err !== '') {
            return array(FALSE, $err);
        }
        $pdf = $this->work_order_pdf($wo);
        if ($pdf === NULL) {
            return array(FALSE, 'Could not make the PDF: '.$this->last_error);
        }
        $ref = $wo['ro_number'].($wo['vehicle_number'] ? ' ('.$wo['vehicle_number'].')' : '');
        $msg = $wo['expected_delivery_at'] ? 'Expected delivery: '.date('d M, h:i A', strtotime($wo['expected_delivery_at'])).'.' : 'We will keep you posted here.';
        list($ok, $mid, $via) = $this->_send_doc($phone, 'work_order_sent', array('ref' => $ref, 'msg' => $msg), $pdf, $wo['ro_number'].'.pdf',
            'Work order '.$ref.'. '.$msg, (int) $admin_id, 'admin.work_order_send');
        $row = $this->_track('work_order', $wo['id'], 'work_order', $admin_id, $ok ? $mid : NULL, $retry_row);
        if (!$ok) {
            return array(FALSE, $this->_fail_note('Not sent: '.$this->last_error, $row));
        }
        $this->CI->crm_work_order_model->log($wo['id'], (int) $admin_id, 'wa', 'Work order PDF sent on WhatsApp');
        $copy = $retry_row ? NULL : $this->send_office_copy('work_order_sent', array('ref' => $ref, 'msg' => $msg), $pdf, $wo['ro_number'].'.pdf',
            'Work order '.$ref.' for '.trim($wo['customer_name'].' '.$wo['customer_mobile']).'. '.$msg, (int) $admin_id, 'admin.work_order_send', $phone);
        return array(TRUE, 'Work order '.$wo['ro_number'].' sent from the YMO WhatsApp number.'.self::copy_note($copy));
    }

    /**
     * Office copy of a work order / invoice: the same template + PDF to the office number
     * (config ymo.php crm_doc_copy_whatsapp). Never blocks the customer's send.
     * @return bool|null NULL when no copy number is set (or it is the customer's own number)
     */
    public function send_office_copy($event, array $vars, $pdf, $file_name, $caption, $admin_id, $context, $customer_phone = '')
    {
        $copy = crm_whatsapp_e164((string) $this->CI->config->item('crm_doc_copy_whatsapp'));
        if (strlen($copy) < 12 || $copy === (string) $customer_phone) {
            return NULL;
        }
        $keep = $this->last_error;
        list($ok) = $this->_send_doc($copy, $event, $vars, $pdf, $file_name, 'Office copy: '.$caption, (int) $admin_id, $context.'_office_copy');
        if (!$ok) {
            log_message('error', '[office copy] '.$event.' to '.$copy.' failed: '.$this->last_error);
        }
        $this->last_error = $keep;
        return (bool) $ok;
    }

    /** Text added to the "sent" flash message about the office copy. */
    public static function copy_note($copy)
    {
        if ($copy === NULL) {
            return '';
        }
        return $copy ? ' Office copy sent too.' : ' The office copy could not be sent (WhatsApp refused it).';
    }

    /** "Page 1 of 2" at the bottom centre of every page (call after render()). */
    public static function page_numbers($d)
    {
        $c = $d->getCanvas();
        $font = $d->getFontMetrics()->getFont('DejaVu Sans');
        $c->page_text($c->get_width() / 2 - 20, $c->get_height() - 20, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 6.5, array(0.6, 0.6, 0.6));
    }

    // ---- internals -------------------------------------------------------------

    /**
     * Template with a document header; if that fails (template not approved yet), a plain document
     * message, which WhatsApp accepts only inside the 24-hour window.
     * @return array [ok, message id, 'template'|'document']
     */
    protected function _send_doc($phone, $event, array $vars, $pdf, $file_name, $caption, $admin_id, $context)
    {
        $this->last_raw_error = '';
        $this->CI->load->library(array('customer_notifier', 'crm_messaging', 'booking_status_service'));
        $tmp = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($tmp, $pdf);
        $n = $this->CI->customer_notifier;
        $ok = $n->notify($phone, $event, $vars, array('document' => $tmp, 'document_name' => $file_name, 'admin_id' => $admin_id,
            'force_whatsapp' => TRUE, 'sms_fallback' => FALSE, 'context' => $context));
        if ($ok) {
            @unlink($tmp);
            return array(TRUE, $n->last_message_id(), 'template');
        }
        $tpl_error = (string) $n->last_error();
        $this->last_raw_error = $tpl_error;
        $m = $this->CI->crm_messaging;
        $media = $m->upload_whatsapp_media($tmp, 'application/pdf');
        @unlink($tmp);
        $res = $media ? $m->send_whatsapp_media($phone, 'document', $media, mb_substr($caption, 0, 1000), $file_name) : array('ok' => FALSE);
        $this->CI->load->model('crm_wa_message_model');
        $this->CI->crm_wa_message_model->log(array(
            'wa_message_id' => $res['message_id'] ?? NULL, 'phone' => $phone, 'direction' => 'out', 'kind' => 'document',
            'body' => mb_substr($caption, 0, 1000), 'status' => !empty($res['ok']) ? 'sent' : 'failed',
            'error' => !empty($res['ok']) ? NULL : $m->last_error(),
        ));
        if (!empty($res['ok'])) {
            return array(TRUE, $res['message_id'] ?? NULL, 'document');
        }
        if ($this->last_raw_error === '') {
            $this->last_raw_error = (string) $m->last_error();
        }
        $this->last_error = $this->CI->booking_status_service->friendly_send_error($tpl_error !== '' ? $tpl_error : (string) $m->last_error());
        if ($tpl_error === '' || stripos($tpl_error, 'not enabled') !== FALSE) {
            $this->last_error = 'the "'.$event.'" WhatsApp template is not approved yet and the customer has not messaged us in the last 24 hours. Create it on the WhatsApp templates page, or download the PDF and share it.';
        }
        return array(FALSE, NULL, '');
    }

    /** Delivery tracker row for a customer send (see Crm_doc_send_model). */
    protected function _track($type, $id, $kind, $admin_id, $mid, $retry_row)
    {
        $this->CI->load->model('crm_doc_send_model');
        return $this->CI->crm_doc_send_model->record($type, (int) $id, $kind, (int) $admin_id ?: NULL, $mid,
            $mid ? '' : ($this->last_raw_error !== '' ? $this->last_raw_error : $this->last_error), $retry_row);
    }

    /** "WhatsApp is busy, it will be resent automatically" when the tracker queued a resend. */
    public static function retry_note(array $row = NULL)
    {
        if (!$row || $row['status'] !== 'retry' || empty($row['next_retry_at'])) {
            return '';
        }
        return ' WhatsApp is limiting messages from the YMO number right now, so the CRM will resend it by itself at '
            .date('h:i A', strtotime($row['next_retry_at'])).'.';
    }

    protected function _fail_note($msg, $row_id)
    {
        if (!$row_id) {
            return $msg;
        }
        $row = $this->CI->db->get_where(Crm_doc_send_model::TABLE, array('id' => (int) $row_id))->row_array();
        return $msg.self::retry_note($row);
    }

    protected function _phone($mobile)
    {
        $phone = crm_whatsapp_e164($mobile);
        if (strlen($phone) < 12) {
            return array('', 'The customer has no valid mobile number.');
        }
        $this->CI->load->library('crm_messaging');
        if (!$this->CI->crm_messaging->can_send_whatsapp()) {
            return array('', 'WhatsApp is not set up in the CRM.');
        }
        return array($phone, '');
    }

    /** Seller (same details as the invoice), SAC / HSN defaults, amount in words, the standing offer. */
    protected function _common($workshop, $total)
    {
        $this->CI->load->model('crm_billing_model');
        $this->CI->load->library('job_invoice_service');
        $this->CI->crm_billing_model->ensure_schema();
        $s = $this->CI->crm_billing_model->settings();
        $f = APPPATH.'config/marketing_business.php';
        $biz = is_file($f) ? (require $f) : array();
        $offer = is_array($biz) && !empty($biz['standing_offer']['show']) ? (string) $biz['standing_offer']['text'].'.' : '';
        return array(
            'seller' => $this->CI->crm_billing_model->seller_for((string) $workshop),
            'sac'    => $s['bill_sac_service'],
            'hsn'    => $s['bill_hsn_part'],
            'words'  => Job_invoice_service::rupees_in_words(round((float) $total)),
            'offer'  => $offer,
        );
    }

    protected function _render($view, array $data)
    {
        foreach (array(dirname(FCPATH).'/vendor/autoload.php', FCPATH.'vendor/autoload.php', FCPATH.'../vendor/autoload.php') as $a) {
            if (is_file($a)) {
                require_once $a;
                break;
            }
        }
        if (!class_exists('Dompdf\\Dompdf')) {
            $this->last_error = 'dompdf is not installed (composer install).';
            return NULL;
        }
        try {
            $d = new \Dompdf\Dompdf(array('isRemoteEnabled' => FALSE, 'isHtml5ParserEnabled' => TRUE));
            $d->loadHtml($this->CI->load->view($view, $data, TRUE));
            $d->setPaper('A4', 'portrait');
            $d->render();
            self::page_numbers($d);
            return $d->output();
        } catch (Exception $e) {
            $this->last_error = $e->getMessage();
            log_message('error', '[job_documents] '.$e->getMessage());
            return NULL;
        }
    }
}
