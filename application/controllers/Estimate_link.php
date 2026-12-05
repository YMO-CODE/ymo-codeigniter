<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Customer estimate page: www.yourmechaniconline.com/estimate/<token> (the advisor shares it).
 * The customer sees the services and parts, unticks anything they don't want and taps Approve
 * (or Not now). Approving copies the ticked items to the car's work order, when one is open.
 */
class Estimate_link extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (function_exists('ymo_load_db_settings')) {
            ymo_load_db_settings();
        }
        $this->load->model(array('crm_estimate_model', 'crm_work_order_model'));
        $this->load->helper(array('form', 'review'));
        $this->load->library('work_order_customer');
    }

    public function show($token = '')
    {
        $est = $this->crm_estimate_model->find_by_token($token);
        if (!$est) {
            show_404();
        }
        $biz_file = APPPATH.'config/marketing_business.php';
        $biz = is_file($biz_file) ? (require $biz_file) : array();
        $ws = ymo_review_workshops();
        $this->output->set_header('X-Robots-Tag: noindex, nofollow')->set_header('Cache-Control: no-store')
            ->set_header('Referrer-Policy: no-referrer');
        $this->load->view('estimate_link/show', array(
            'est'      => $est,
            'lines'    => $this->crm_estimate_model->lines($est['id']),
            'biz'      => is_array($biz) ? $biz : array(),
            'workshop' => $est['workshop'] !== '' && isset($ws[$est['workshop']]) ? $ws[$est['workshop']]['label'] : '',
            'done'     => (string) $this->input->get('done'),
        ));
    }

    public function pdf($token = '')
    {
        $est = $this->crm_estimate_model->find_by_token($token);
        if (!$est) {
            show_404();
        }
        $this->load->library('job_documents');
        $bytes = $this->job_documents->estimate_pdf($est);
        if ($bytes === NULL) {
            show_error('The estimate PDF is not available right now.', 503);
        }
        $this->output->set_header('Content-Type: application/pdf')
            ->set_header('Content-Disposition: inline; filename="'.$est['es_number'].'.pdf"')
            ->set_header('X-Robots-Tag: noindex, nofollow')->set_header('Cache-Control: private, no-store')->set_output($bytes);
    }

    /** POST action=approve|refuse, lines[]=ticked line ids. */
    public function respond($token = '')
    {
        $est = $this->crm_estimate_model->find_by_token($token);
        if (!$est || $this->input->method() !== 'post') {
            show_404();
        }
        $back = current_url();
        $back = preg_replace('#/respond$#', '', $back);
        if (!in_array($est['status'], array('draft', 'sent'), TRUE)) {
            redirect($back);
        }
        $action = $this->input->post('action') === 'refuse' ? 'refuse' : 'approve';
        $now = date('Y-m-d H:i:s');
        $wo_id = (int) $est['work_order_id'];
        if ($action === 'refuse') {
            $this->crm_estimate_model->update($est['id'], array('status' => 'refused', 'responded_at' => $now, 'response_via' => 'link'));
            if ($wo_id) {
                $this->crm_work_order_model->log($wo_id, 0, 'estimate', 'Customer said no to estimate '.$est['es_number'].' (link)');
            }
            $this->_task($est, 'said NO to');
            $this->load->library('crm_alerts');
            $this->crm_alerts->estimate($est, '❌ Refused', 'The customer said no on the estimate link. '.$est['customer_mobile'], 'refused');
            redirect($back.'?done=refused');
        }
        $ids = array_map('intval', (array) $this->input->post('lines'));
        $valid = array_map('intval', array_column($this->crm_estimate_model->lines($est['id']), 'id'));
        $ids = array_values(array_intersect($ids, $valid));
        if (!$ids) {
            redirect($back.'?done=none');
        }
        $this->crm_estimate_model->set_selected($est['id'], $ids);
        $this->crm_estimate_model->update($est['id'], array('status' => 'approved', 'responded_at' => $now, 'response_via' => 'link'));
        $est = $this->crm_estimate_model->find($est['id']);
        $wo = $wo_id ? $this->crm_work_order_model->find($wo_id) : NULL;
        if ($wo && !in_array($wo['status'], array('delivered', 'returned'), TRUE)) {
            $this->crm_estimate_model->copy_to_work_order($est, $wo_id, 0);
            $this->crm_work_order_model->log($wo_id, 0, 'note', '✅ Customer approved estimate '.$est['es_number'].' ('.Work_order_customer::rupees($est['grand_total']).') on the link. Go ahead.');
        } else {
            $this->_task($est, 'APPROVED');
        }
        $this->load->library('crm_alerts');
        $this->crm_alerts->estimate($est, '✅ Approved', Work_order_customer::rupees($est['grand_total']).' approved on the estimate link'
            .($wo && !in_array($wo['status'], array('delivered', 'returned'), TRUE) ? ', items copied to '.$wo['ro_number'].'.' : '. Open a work order.'), 'approved');
        redirect($back.'?done=approved');
    }

    /** A call-back task for the advisor when there is no open work order to update. */
    protected function _task(array $est, $what)
    {
        $assignee = (int) ($est['advisor_id'] ?: $est['created_by']);
        if (!$assignee || !$this->db->table_exists('crm_tasks')) {
            return;
        }
        $this->load->model('crm_task_model');
        $this->crm_task_model->create(array(
            'title'               => mb_substr($est['customer_name'].' '.$what.' estimate '.$est['es_number'].' ('.$est['vehicle_number'].')', 0, 200),
            'due_at'              => date('Y-m-d H:i:s', time() + 30 * 60),
            'status'              => 'pending',
            'priority'            => 1,
            'assignee_admin_id'   => $assignee,
            'created_by_admin_id' => NULL,
            'notes'               => 'Estimate: '.admin_url('estimates/'.(int) $est['id']),
        ));
    }
}
