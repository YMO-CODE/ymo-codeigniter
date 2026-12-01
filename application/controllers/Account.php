<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Authenticated customer area: profile + booking history.
 */
class Account extends Customer_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('booking_model', 'user_model', 'booking_invoice_model'));
    }

    public function index()
    {
        $this->load->library('referral_service');
        $referral_code = $this->referral_service->ensure_user_code($this->user['id']);
        $referral_stats = $this->referral_service->stats_for_user($this->user['id']);
        $referrer_credit = (float) $this->config->item('referral_credit_referrer');
        $referred_credit = (float) $this->config->item('referral_credit_referred');

        $recent = $this->booking_model->for_user($this->user['id'], 5);
        $this->render('account/index', array(
            'title'           => 'My account',
            'recent'          => $recent,
            'referral_code'   => $referral_code,
            'referral_stats'  => $referral_stats,
            'referrer_credit' => $referrer_credit,
            'referred_credit' => $referred_credit,
        ));
    }

    public function profile()
    {
        if ($this->input->method() === 'post') {
            $this->form_validation->set_rules('name', 'Name', 'trim|required|min_length[2]|max_length[120]');
            $this->form_validation->set_rules('area', 'Area', 'trim|required|max_length[120]');
            $this->form_validation->set_rules('city', 'City', 'trim|required|max_length[80]');
            if ($this->form_validation->run()) {
                $this->user_model->update($this->user['id'], array(
                    'name' => $this->input->post('name'),
                    'area' => $this->input->post('area'),
                    'city' => $this->input->post('city'),
                ));
                $fresh = $this->user_model->find($this->user['id']);
                unset($fresh['password_hash']);
                $this->session->set_userdata('user', $fresh);
                $this->flash('success', 'Profile updated.');
                redirect(site_url('account/profile'));
            }
        }
        $this->render('account/profile', array('title' => 'My profile'));
    }

    public function bookings()
    {
        $perPage = (int) $this->config->item('booking_per_page');
        $page    = max(1, (int) $this->input->get('page'));
        $offset  = ($page - 1) * $perPage;

        $rows  = $this->booking_model->for_user($this->user['id'], $perPage, $offset);
        $total = $this->booking_model->count_for_user($this->user['id']);

        $this->render('account/bookings', array(
            'title'    => 'My bookings',
            'rows'     => $rows,
            'page'     => $page,
            'pages'    => max(1, (int) ceil($total / $perPage)),
            'total'    => $total,
        ));
    }

    public function booking_view($id)
    {
        $booking = $this->booking_model->find_detailed($id);
        if (!$booking || (int) $booking['user_id'] !== (int) $this->user['id']) {
            show_404();
        }
        // Prefer the snapshot taken at booking time so admin edits don't rewrite history.
        $features = array();
        if (!empty($booking['package_snapshot'])) {
            $snap = json_decode($booking['package_snapshot'], TRUE);
            if (is_array($snap) && !empty($snap['features'])) {
                $features = $snap['features'];
            }
        }
        $invoices = $this->booking_invoice_model->for_booking($id);
        $this->render('account/booking_view', array(
            'title'    => 'Booking '.$booking['reference'],
            'booking'  => $booking,
            'features' => $features,
            'invoices' => $invoices,
            'job'      => $this->_job_progress($booking),
        ));
    }

    /**
     * What the workshop has done on this booking, from the CRM job card:
     * stage, estimate waiting for approval, check-in report link, invoices with pay links.
     * Never breaks the page: returns NULL when there is no job card or the CRM tables are missing.
     */
    protected function _job_progress(array $booking)
    {
        try {
            if (!$this->db->table_exists('crm_work_orders')) {
                return NULL;
            }
            $this->load->model('crm_work_order_model');
            $open = $this->crm_work_order_model->find_open_for_booking((int) $booking['id']);
            if (!$open) {
                return NULL;
            }
            $wo = $this->crm_work_order_model->find((int) $open['id']);
            if (!$wo || (int) $wo['user_id'] !== (int) $this->user['id']) {
                return NULL;
            }
            $stages = array(
                'draft'       => array('Car received', 'Your car is with us and the job card is being prepared.'),
                'in_progress' => array('Work in progress', 'Our technicians are working on your car.'),
                'on_hold'     => array('On hold', 'Work is paused, usually while we wait for your approval or a part.'),
                'ready'       => array('Ready', 'Your car is ready. We will contact you for delivery or pick-up.'),
                'delivered'   => array('Delivered', 'Your car has been delivered.'),
                'returned'    => array('Returned', 'Your car was returned without the work being done.'),
            );
            $st = isset($stages[$wo['status']]) ? $stages[$wo['status']] : array(ucfirst(str_replace('_', ' ', $wo['status'])), '');
            $out = array(
                'ro_number'   => $wo['ro_number'],
                'status'      => $wo['status'],
                'label'       => $st[0],
                'hint'        => $st[1],
                'expected_at' => ($wo['status'] !== 'delivered' && !empty($wo['expected_delivery_at'])) ? $wo['expected_delivery_at'] : NULL,
                'step'        => array_search($wo['status'], array('draft', 'in_progress', 'ready', 'delivered'), TRUE),
                'estimate'    => NULL,
                'check_url'   => '',
                'invoices'    => array(),
            );
            if ($wo['status'] === 'on_hold') {
                $out['step'] = 1;
            }

            $est = $this->crm_work_order_model->estimates((int) $wo['id']);
            if ($est && $est[0]['status'] === 'sent') {
                $out['estimate'] = array('amount' => (float) $est[0]['amount'], 'sent_at' => $est[0]['sent_at']);
            }

            $this->load->model('crm_inspection_model');
            $insp = $this->crm_inspection_model->for_work_order((int) $wo['id']);
            if ($insp && $insp['status'] === 'done' && !empty($insp['token'])) {
                $out['check_url'] = function_exists('ymo_marketing_url') ? ymo_marketing_url('check/'.$insp['token']) : base_url('check/'.$insp['token']);
            }

            $this->load->model('crm_billing_model');
            if ($this->crm_billing_model->ensure_schema()) {
                foreach ($this->crm_billing_model->all_for_work_order((int) $wo['id']) as $inv) {
                    if ($inv['status'] === 'cancelled') {
                        continue;
                    }
                    $out['invoices'][] = array(
                        'number'  => $inv['invoice_number'],
                        'date'    => $inv['invoice_date'] ?? $inv['created_at'],
                        'total'   => (float) $inv['grand_total'],
                        'balance' => (float) $inv['balance'],
                        'status'  => $inv['status'],
                        'url'     => function_exists('ymo_marketing_url') ? ymo_marketing_url('pay/'.$inv['pay_token']) : base_url('pay/'.$inv['pay_token']),
                    );
                }
            }
            return $out;
        } catch (Throwable $e) {
            log_message('error', '[account] job progress failed for booking '.(int) $booking['id'].': '.$e->getMessage());
            return NULL;
        }
    }

    public function download_invoice($booking_id, $invoice_id)
    {
        $invoice = $this->booking_invoice_model->find_for_booking_user(
            $invoice_id,
            $booking_id,
            $this->user['id']
        );
        if (!$invoice) {
            show_404();
        }
        if (empty($invoice['pdf_path'])) {
            show_error('Invoice PDF not found.', 404);
        }
        $filename = preg_replace('/[^A-Za-z0-9\-]/', '', $invoice['invoice_number']).'.pdf';
        ymo_media_send($invoice['pdf_path'], 'application/pdf', $filename);
    }
}
