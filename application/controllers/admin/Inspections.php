<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Check-in inspection on a work order (phone screen), sending the report to the customer,
 * and the editable list of inspection points.
 * Permissions: bookings.view to see, bookings.edit to fill / send, catalogue.edit to change the point list.
 */
class Inspections extends Admin_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('crm_work_order_model', 'crm_inspection_model'));
        $this->load->helper('crm');
    }

    /**
     * GET: the inspection form (starts one on first open when the user can edit).
     * POST: saves ratings / notes. AJAX posts (autosave) get JSON back.
     */
    public function edit($wo_id)
    {
        $this->require_perm('bookings.view');
        $wo = $this->_wo_or_404($wo_id);
        if (!$this->crm_inspection_model->ensure_schema()) {
            show_error('Inspection tables could not be created.', 500);
        }
        $insp = $this->crm_inspection_model->for_work_order($wo['id']);
        $can_edit = crm_can('bookings.edit');

        if ($this->input->method() === 'post') {
            $this->require_perm('bookings.edit');
            if (!$insp) {
                show_404();
            }
            $n = $this->crm_inspection_model->save_items($insp['id'], (array) $this->input->post('rating'), (array) $this->input->post('note'));
            if ($this->input->post('notes') !== NULL) {
                $this->crm_inspection_model->update($insp['id'], array('notes' => mb_substr(trim((string) $this->input->post('notes')), 0, 2000)));
            }
            $counts = Crm_inspection_model::counts($this->crm_inspection_model->items($insp['id']));
            if ($this->input->is_ajax_request()) {
                $this->output->set_content_type('application/json')->set_output(json_encode(array(
                    'ok' => TRUE, 'saved' => $n, 'counts' => $counts,
                    'csrf' => array('name' => $this->security->get_csrf_token_name(), 'hash' => $this->security->get_csrf_hash()),
                )));
                return;
            }
            if ($this->input->post('complete')) {
                $this->_complete($wo, $insp, $counts);
                return;
            }
            $this->flash('success', 'Inspection saved.');
            redirect(admin_url('job-cards/'.(int) $wo['id'].'/inspection'));
        }

        if (!$insp) {
            if (!$can_edit) {
                $this->flash('warning', 'No inspection has been done on this work order yet.');
                redirect(admin_url('job-cards/'.(int) $wo['id']));
            }
            $id = $this->crm_inspection_model->start($wo['id'], (int) $this->admin['id']);
            if (!$id) {
                show_error('Could not start the inspection.', 500);
            }
            $this->crm_work_order_model->log($wo['id'], (int) $this->admin['id'], 'inspection', 'Started the check-in inspection');
            $insp = $this->crm_inspection_model->find($id);
        }
        $items = $this->crm_inspection_model->items($insp['id']);
        $this->render('admin/inspections/edit', array(
            'title'    => 'Inspection · '.$wo['ro_number'],
            'wo'       => $wo,
            'insp'     => $insp,
            'sections' => Crm_inspection_model::by_section($items),
            'counts'   => Crm_inspection_model::counts($items),
            'can_edit' => $can_edit && $insp['status'] === 'draft',
            'can_reopen' => $can_edit && $insp['status'] === 'done',
            'report_url' => $this->_report_url($insp),
            'wa_status'  => $this->_delivery($wo, $insp),
        ));
    }

    /** WhatsApp delivery receipt for the last report sent: status, error, template_name. */
    protected function _delivery(array $wo, array $insp)
    {
        if (empty($insp['sent_at']) || empty($wo['customer_mobile'])) {
            return NULL;
        }
        $this->load->model('crm_wa_message_model');
        return $this->crm_wa_message_model->latest_out(
            $wo['customer_mobile'],
            array('inspection_report', 'service_update'),
            date('Y-m-d H:i:s', strtotime($insp['sent_at']) - 120)
        );
    }

    /** POST: reopen a completed inspection for changes. */
    public function reopen($wo_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($wo_id);
        $insp = $this->crm_inspection_model->for_work_order($wo['id']);
        if ($insp && $insp['status'] === 'done') {
            $this->crm_inspection_model->update($insp['id'], array('status' => 'draft'));
            $this->crm_work_order_model->log($wo['id'], (int) $this->admin['id'], 'inspection', 'Reopened the inspection for changes');
        }
        redirect(admin_url('job-cards/'.(int) $wo['id'].'/inspection'));
    }

    /** POST: throw away a draft inspection (the next one picks up the current point list). */
    public function discard($wo_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($wo_id);
        $insp = $this->crm_inspection_model->for_work_order($wo['id']);
        if ($insp && $insp['status'] === 'draft') {
            $this->crm_inspection_model->discard($insp['id']);
            $this->crm_work_order_model->log($wo['id'], (int) $this->admin['id'], 'inspection', 'Discarded the draft inspection');
            $this->flash('success', 'Inspection discarded.');
        }
        redirect(admin_url('job-cards/'.(int) $wo['id']).'#inspection');
    }

    /** POST: send the report link to the customer on WhatsApp (service_update template). */
    public function send($wo_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($wo_id);
        $insp = $this->crm_inspection_model->for_work_order($wo['id']);
        if (!$insp || $insp['status'] !== 'done') {
            $this->flash('error', 'Complete the inspection before sending it.');
            redirect(admin_url('job-cards/'.(int) $wo['id'].'/inspection'));
        }
        $phone = crm_whatsapp_e164($wo['customer_mobile']);
        if (strlen($phone) < 12) {
            $this->flash('error', 'The customer has no valid mobile number. Copy the report link and share it another way.');
            redirect(admin_url('job-cards/'.(int) $wo['id'].'/inspection'));
        }
        $this->load->library(array('crm_messaging', 'customer_notifier', 'work_order_customer'));
        if (!$this->crm_messaging->can_send_whatsapp()) {
            $this->flash('error', 'WhatsApp is not set up in the CRM.');
            redirect(admin_url('job-cards/'.(int) $wo['id'].'/inspection'));
        }
        $counts = Crm_inspection_model::counts($this->crm_inspection_model->items($insp['id']));
        $msg = 'The check-in inspection of your car is done: '.Crm_inspection_model::summary_line($counts)
            .'. See the full report: '.$this->_report_url($insp);
        $img = FCPATH.'assets/img/inspection-report.jpg';
        $n = $this->customer_notifier;
        $ok = $n->notify($phone, 'inspection_report', array(
            'ref'     => Work_order_customer::ref($wo),
            'summary' => Crm_inspection_model::summary_line($counts),
            'token'   => (string) $insp['token'],
            'msg'     => Work_order_customer::one_line($msg, 600), // used by the service_update fallback
        ), array(
            'image' => is_file($img) ? $img : NULL, 'booking_id' => (int) $wo['booking_id'] ?: NULL, 'admin_id' => (int) $this->admin['id'],
            'force_whatsapp' => TRUE, 'sms_fallback' => FALSE, 'context' => 'admin.inspection',
        ));
        if ($ok) {
            $this->crm_inspection_model->update($insp['id'], array('sent_at' => date('Y-m-d H:i:s')));
        }
        $err = $ok ? '' : (string) $n->last_error();
        $this->crm_work_order_model->log($wo['id'], (int) $this->admin['id'], 'wa', $ok ? 'Inspection report sent to customer on WhatsApp' : 'Inspection report NOT sent: '.$err);
        $this->flash($ok ? 'success' : 'error', $ok ? 'Inspection report sent to the customer on WhatsApp.' : 'Not sent: '.$err);
        redirect(admin_url('job-cards/'.(int) $wo['id'].'/inspection'));
    }

    // ---- point list -----------------------------------------------------------------

    /** GET: the list. POST: add / edit a point (id empty = new). */
    public function points()
    {
        $this->require_perm('catalogue.edit');
        $this->crm_inspection_model->ensure_schema();
        if ($this->input->method() === 'post') {
            $id = (int) $this->input->post('id');
            $section = (string) $this->input->post('section');
            if ($section === '__new') {
                $section = (string) $this->input->post('new_section');
            }
            $ok = $this->crm_inspection_model->save_point($id, $section, (string) $this->input->post('label'),
                $id ? (bool) $this->input->post('active') : TRUE);
            $this->flash($ok ? 'success' : 'error', $ok ? ($id ? 'Point updated.' : 'Point added.') : 'Give the point a section and a name.');
            redirect(admin_url('inspection-points').($id ? '#p'.$id : ''));
        }
        $points = $this->crm_inspection_model->points(FALSE);
        $this->render('admin/inspections/points', array(
            'title'    => 'Inspection points',
            'sections' => Crm_inspection_model::by_section($points),
            'active'   => count(array_filter($points, function ($p) { return (int) $p['active'] === 1; })),
        ));
    }

    /** POST dir=up|down */
    public function point_move($id)
    {
        $this->require_perm('catalogue.edit');
        $this->_post_only();
        $this->crm_inspection_model->move_point($id, $this->input->post('dir') === 'up' ? 'up' : 'down');
        redirect(admin_url('inspection-points').'#p'.(int) $id);
    }

    // ---- helpers ----------------------------------------------------------------------

    protected function _complete(array $wo, array $insp, array $counts)
    {
        $this->crm_inspection_model->update($insp['id'], array(
            'status' => 'done', 'completed_by' => (int) $this->admin['id'], 'completed_at' => date('Y-m-d H:i:s'),
        ));
        $line = Crm_inspection_model::summary_line($counts).($counts['unchecked'] ? ', '.$counts['unchecked'].' not checked' : '');
        $this->crm_work_order_model->log($wo['id'], (int) $this->admin['id'], 'inspection', 'Inspection completed: '.$line);
        if ($counts['now'] || $counts['soon']) {
            // Technicians see notes on their phones: list what needs work.
            $items = array_filter($this->crm_inspection_model->items($insp['id']), function ($it) { return in_array($it['rating'], array('now', 'soon'), TRUE); });
            usort($items, function ($a, $b) { return strcmp($a['rating'], $b['rating']) ?: ($a['sort'] - $b['sort']); }); // 'now' sorts before 'soon'
            $names = array_map(function ($it) {
                return ($it['rating'] === 'now' ? '🔴 ' : '🟠 ').$it['label'].($it['note'] ? ' ('.$it['note'].')' : '');
            }, array_slice($items, 0, 12));
            $this->crm_work_order_model->log($wo['id'], (int) $this->admin['id'], 'note', 'Inspection found: '.implode(', ', $names));
        }
        $this->flash('success', 'Inspection completed: '.$line.'. You can now send the report to the customer.');
        redirect(admin_url('job-cards/'.(int) $wo['id'].'/inspection'));
    }

    protected function _report_url(array $insp)
    {
        $path = 'check/'.$insp['token'];
        if (!function_exists('ymo_marketing_url')) {
            $this->load->helper('marketing');
        }
        return function_exists('ymo_marketing_url') ? ymo_marketing_url($path) : base_url($path);
    }

    protected function _wo_or_404($id)
    {
        $wo = $this->crm_work_order_model->find($id);
        if (!$wo) {
            show_404();
        }
        return $wo;
    }

    protected function _post_only()
    {
        if ($this->input->method() !== 'post') {
            show_error('Method not allowed', 405);
        }
    }
}
