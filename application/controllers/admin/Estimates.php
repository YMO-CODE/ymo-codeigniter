<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Estimates (ES numbers), OkMechanic style. An estimate is made on its own (customer + car)
 * or from a work order. The customer opens the estimate link, ticks what they want and approves;
 * or the advisor marks it approved. "Approve with convert" / "Copy to work order" puts the ticked
 * lines on the work order (making one if the car has none open).
 * Permissions: bookings.view to see, bookings.edit to change.
 */
class Estimates extends Admin_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('crm_estimate_model', 'crm_work_order_model', 'crm_catalog_model', 'admin_model'));
        $this->load->helper('review');
        $this->load->library('audit');
    }

    public function index()
    {
        $this->require_perm('bookings.view');
        $this->crm_estimate_model->ensure_schema();
        $tab = (string) $this->input->get('tab');
        if ($tab !== 'all' && !isset(Crm_estimate_model::STATUSES[$tab])) {
            $tab = 'draft';
        }
        $q = trim((string) $this->input->get('q'));
        $per = 25;
        $page = max(1, (int) $this->input->get('p'));
        $res = $this->crm_estimate_model->page($tab, $q, $per, ($page - 1) * $per);
        $this->render('admin/estimates/index', array(
            'title'  => 'Estimates',
            'rows'   => $res['rows'],
            'tab'    => $tab,
            'q'      => $q,
            'counts' => $this->crm_estimate_model->counts(),
            'pager'  => array('page' => $page, 'pages' => (int) ceil($res['total'] / $per), 'total' => $res['total'], 'per' => $per, 'param' => 'p', 'anchor' => 'list', 'path' => 'estimates', 'noun' => 'estimates'),
            'fab'    => crm_can('bookings.edit') ? array(admin_url('estimates/new'), 'Estimate', 'add') : NULL,
        ));
    }

    /** GET: customer + car form (same screen as a new work order). POST: create. */
    public function create()
    {
        $this->require_perm('bookings.edit');
        $this->load->model(array('vehicle_model', 'user_model', 'booking_model'));
        $this->load->library('crm_booking_service');
        $this->crm_estimate_model->ensure_schema();
        if ($this->input->method() === 'post') {
            return $this->_store();
        }
        $this->render('admin/work_orders/create', array(
            'title'     => 'New estimate',
            'mode'      => 'estimate',
            'booking'   => NULL,
            'workshops' => ymo_review_workshops(),
            'admins'    => $this->admin_model->list_active(),
            'makes'     => $this->vehicle_model->makes(),
            'me'        => (int) $this->admin['id'],
        ));
    }

    protected function _store()
    {
        $back = admin_url('estimates/new');
        // Pasted numbers (+91 98765 43210, 098765-43210…) → 10 digits before checking.
        if (($raw_mobile = $this->input->post('mobile')) !== NULL && ($clean_mobile = ymo_indian_mobile($raw_mobile)) !== '') {
            $_POST['mobile'] = $clean_mobile;
        }
        $this->form_validation->set_rules('mobile', 'Mobile', 'trim|required|regex_match[/^[6-9]\d{9}$/]');
        $this->form_validation->set_rules('name', 'Name', 'trim|required|max_length[120]');
        $this->form_validation->set_rules('odometer_km', 'Odometer', 'trim|is_natural');
        $this->form_validation->set_rules('complaint', 'Customer remark', 'trim|max_length[3000]');
        if (!$this->form_validation->run()) {
            $this->flash('error', strip_tags(validation_errors(' ', ' ')) ?: 'Check the form.');
            redirect($back);
        }
        $mobile = $this->input->post('mobile');
        $user = $this->crm_booking_service->find_user_by_mobile($mobile);
        if (!$user) {
            $uid = $this->crm_booking_service->create_customer($this->input->post('name'), $mobile, $this->input->post('email'), '', '');
            if (!$uid) {
                $this->flash('error', $this->crm_booking_service->last_error());
                redirect($back);
            }
            $user = $this->user_model->find($uid);
        }
        $user_id = (int) $user['id'];
        $vehicle_id = (int) $this->input->post('vehicle_id');
        if ($vehicle_id > 0) {
            if (!$this->vehicle_model->find_for_user($vehicle_id, $user_id)) {
                $this->flash('error', 'That car does not belong to this customer.');
                redirect($back);
            }
        } else {
            $number = strtoupper(preg_replace('/\s+/', '', (string) $this->input->post('vehicle_number')));
            $make_id = (int) $this->input->post('make_id');
            $variant = trim((string) $this->input->post('variant'));
            if (!$make_id || $variant === '' || $number === '') {
                $this->flash('error', 'Add the car: make, model and registration number.');
                redirect($back);
            }
            $vehicle_id = $this->vehicle_model->create(array('user_id' => $user_id, 'make_id' => $make_id, 'variant' => $variant, 'vehicle_number' => $number));
        }
        // Customer address (optional), shared with work orders and invoices.
        $address = trim((string) $this->input->post('address'));
        if ($address !== '') {
            $this->crm_work_order_model->set_customer_address($user_id, $address);
        }
        $open = $this->crm_work_order_model->find_open_for_vehicle($vehicle_id);
        $workshops = ymo_review_workshops();
        $ws = (string) $this->input->post('workshop');
        $advisor = (int) $this->input->post('advisor_id');
        $odo = trim((string) $this->input->post('odometer_km'));
        $fuel = trim((string) $this->input->post('fuel_pct'));
        $id = $this->crm_estimate_model->create(array(
            'user_id'       => $user_id,
            'vehicle_id'    => $vehicle_id,
            'work_order_id' => $open ? (int) $open['id'] : NULL,
            'workshop'      => isset($workshops[$ws]) ? $ws : '',
            'advisor_id'    => $advisor > 0 ? $advisor : (int) $this->admin['id'],
            'odometer_km'   => $odo === '' ? NULL : (int) $odo,
            'fuel_pct'      => $fuel === '' ? NULL : min(100, (int) $fuel),
            'remark'        => trim((string) $this->input->post('complaint')) ?: NULL,
        ), (int) $this->admin['id']);
        if (!$id) {
            $this->flash('error', 'Could not create the estimate. Please try again.');
            redirect($back);
        }
        $est = $this->crm_estimate_model->find($id);
        if ($open) {
            $this->crm_work_order_model->log($open['id'], (int) $this->admin['id'], 'estimate', 'Estimate '.$est['es_number'].' created');
        }
        $this->audit->log('admin', $this->admin['id'], 'estimate.create', 'estimate', $id, array());
        $this->flash('success', 'Estimate '.$est['es_number'].' created'.($open ? ', linked to '.$open['ro_number'] : '').'. Add services and spare parts.');
        redirect(admin_url('estimates/'.$id));
    }

    /** POST: new estimate for a work order (its lines copied in). */
    public function from_work_order($wo_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->crm_work_order_model->find($wo_id);
        if (!$wo) {
            show_404();
        }
        $id = $this->crm_estimate_model->create_from_work_order($wo, (int) $this->admin['id']);
        if (!$id) {
            $this->flash('error', 'Could not create the estimate.');
            redirect(admin_url('job-cards/'.(int) $wo_id));
        }
        $est = $this->crm_estimate_model->find($id);
        $this->crm_work_order_model->log($wo_id, (int) $this->admin['id'], 'estimate', 'Estimate '.$est['es_number'].' created');
        $this->flash('success', 'Estimate '.$est['es_number'].' created with the work order\'s items. Change them, then share the link.');
        redirect(admin_url('estimates/'.$id));
    }

    /** POST name, mobile, vehicle_number, make_id, variant: fix the customer and car on this estimate. */
    public function customer_car($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $est = $this->_est_or_404($id);
        $in = array();
        foreach (array('name', 'mobile', 'vehicle_number', 'make_id', 'variant') as $k) {
            if ($this->input->post($k) !== NULL) { $in[$k] = $this->input->post($k); }
        }
        $res = $this->crm_work_order_model->update_customer_car((int) $est['user_id'], (int) $est['vehicle_id'], $in);
        if ($res['error']) {
            $this->flash('error', $res['error']);
        } elseif ($res['changes']) {
            $this->audit->log('admin', $this->admin['id'], 'estimate.customer_car', 'estimate', (int) $est['id'], array('changes' => $res['changes']));
            $this->flash('success', 'Saved.');
        } else {
            $this->flash('success', 'Nothing changed.');
        }
        redirect(admin_url('estimates/'.(int) $id));
    }

    public function view($id)
    {
        $this->require_perm('bookings.view');
        $est = $this->_est_or_404($id);
        $this->load->library('work_order_customer');
        $this->load->model('crm_doc_send_model');
        $this->render('admin/estimates/view', array(
            'doc_send' => $this->crm_doc_send_model->latest('estimate', (int) $id),
            'title'    => $est['es_number'],
            'est'      => $est,
            'lines'    => $this->crm_estimate_model->lines($id),
            'admins'   => $this->admin_model->list_active(),
            'link'     => self::link($est),
            'workshops'=> ymo_review_workshops(),
            'makes'    => $this->_makes(),
            'can_edit' => crm_can('bookings.edit'),
        ));
    }

    public static function link(array $est)
    {
        return function_exists('ymo_marketing_url') ? ymo_marketing_url('estimate/'.$est['token']) : base_url('estimate/'.$est['token']);
    }

    /** POST: supervisor, odometer, fuel, remark (any of them). */
    public function update($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $est = $this->_est_or_404($id);
        $d = array();
        if ($this->input->post('advisor_id') !== NULL) {
            $d['advisor_id'] = (int) $this->input->post('advisor_id') ?: NULL;
        }
        if ($this->input->post('odometer_km') !== NULL) {
            $v = trim((string) $this->input->post('odometer_km'));
            $d['odometer_km'] = $v === '' ? NULL : max(0, (int) $v);
        }
        if ($this->input->post('fuel_pct') !== NULL) {
            $v = trim((string) $this->input->post('fuel_pct'));
            $d['fuel_pct'] = $v === '' ? NULL : min(100, max(0, (int) $v));
        }
        if ($this->input->post('remark') !== NULL) {
            $d['remark'] = trim((string) $this->input->post('remark')) ?: NULL;
        }
        if ($this->input->post('workshop') !== NULL) {
            $workshops = ymo_review_workshops();
            $ws = (string) $this->input->post('workshop');
            if (isset($workshops[$ws])) {
                $d['workshop'] = $ws;
            }
        }
        if ($d) {
            $this->crm_estimate_model->update($id, $d);
        }
        if ($this->input->is_ajax_request()) {
            return $this->_json(array('ok' => TRUE));
        }
        $this->flash('success', 'Saved.');
        redirect(admin_url('estimates/'.(int) $id));
    }

    public function line_add($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $est = $this->_est_or_404($id);
        $line = $this->_line_from_post(NULL);
        if ($line['name'] === '') {
            $this->flash('error', 'Pick an item or type a name.');
            redirect(admin_url('estimates/'.(int) $id));
        }
        $this->crm_estimate_model->add_line($id, $line + array('selected' => 1), (int) $this->admin['id']);
        $this->_reopen_if_closed($est);
        $this->flash('success', 'Added '.$line['name'].'.');
        redirect(admin_url('estimates/'.(int) $id).'#'.$line['type'].'s');
    }

    public function line_update($id, $line_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $est = $this->_est_or_404($id);
        $cur = $this->crm_estimate_model->find_line($id, $line_id);
        if (!$cur) {
            show_404();
        }
        $line = $this->_line_from_post($cur);
        unset($line['type'], $line['catalog_item_id']);
        $this->crm_estimate_model->update_line($id, $line_id, $line);
        $this->_reopen_if_closed($est);
        $this->flash('success', 'Saved '.$line['name'].'.');
        redirect(admin_url('estimates/'.(int) $id).'#'.$cur['type'].'s');
    }

    public function line_delete($id, $line_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_est_or_404($id);
        $cur = $this->crm_estimate_model->find_line($id, $line_id);
        if ($cur) {
            $this->crm_estimate_model->delete_line($id, $line_id);
            $this->flash('success', 'Removed '.$cur['name'].'.');
        }
        redirect(admin_url('estimates/'.(int) $id));
    }

    /** POST: tick / untick a line (only ticked lines count and are copied to the work order). */
    public function line_toggle($id, $line_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_est_or_404($id);
        $cur = $this->crm_estimate_model->find_line($id, $line_id);
        if ($cur) {
            $this->crm_estimate_model->update_line($id, $line_id, array('selected' => (int) $cur['selected'] ? 0 : 1));
        }
        redirect(admin_url('estimates/'.(int) $id).'#'.($cur ? $cur['type'].'s' : ''));
    }

    /** POST to=sent|refused|draft. "sent" is set when the advisor shares the link. */
    public function status($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $est = $this->_est_or_404($id);
        $to = (string) $this->input->post('to');
        if (!in_array($to, array('sent', 'refused', 'draft'), TRUE)) {
            show_error('Bad status', 400);
        }
        $d = array('status' => $to);
        if ($to === 'sent') {
            $d['sent_at'] = date('Y-m-d H:i:s');
        }
        if ($to === 'refused') {
            $d += array('responded_at' => date('Y-m-d H:i:s'), 'response_via' => 'advisor', 'responded_by' => (int) $this->admin['id']);
        }
        $this->crm_estimate_model->update($id, $d);
        if ($est['work_order_id'] && $to !== 'draft') {
            $this->crm_work_order_model->log($est['work_order_id'], (int) $this->admin['id'], 'estimate', 'Estimate '.$est['es_number'].' '.($to === 'sent' ? 'shared with the customer' : 'refused by the customer'));
        }
        if ($this->input->is_ajax_request()) {
            return $this->_json(array('ok' => TRUE));
        }
        $this->flash('success', $to === 'refused' ? 'Marked refused.' : ($to === 'sent' ? 'Marked as sent.' : 'Back to draft.'));
        redirect(admin_url('estimates/'.(int) $id));
    }

    /** POST convert=0|1: the customer approved (told the advisor). With convert, the ticked lines go to the work order. */
    public function approve($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $est = $this->_est_or_404($id);
        if (!$this->crm_estimate_model->lines($id)) {
            $this->flash('error', 'Add services or spare parts first.');
            redirect(admin_url('estimates/'.(int) $id));
        }
        $this->crm_estimate_model->update($id, array('status' => 'approved', 'responded_at' => date('Y-m-d H:i:s'), 'response_via' => 'advisor', 'responded_by' => (int) $this->admin['id']));
        if (!$this->input->post('convert')) {
            if ($est['work_order_id']) {
                $this->crm_work_order_model->log($est['work_order_id'], (int) $this->admin['id'], 'estimate', 'Estimate '.$est['es_number'].' approved (advisor)');
            }
            $this->flash('success', 'Estimate approved. Use "Copy to work order" when you are ready to start the work.');
            redirect(admin_url('estimates/'.(int) $id));
        }
        return $this->_convert($this->crm_estimate_model->find($id));
    }

    /** POST: copy the ticked lines to the linked work order again (after changes). */
    public function copy($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $est = $this->_est_or_404($id);
        if (!in_array($est['status'], array('approved', 'converted'), TRUE)) {
            $this->flash('error', 'Approve the estimate first.');
            redirect(admin_url('estimates/'.(int) $id));
        }
        return $this->_convert($est);
    }

    protected function _convert(array $est)
    {
        $wo_id = (int) $est['work_order_id'];
        $wo = $wo_id ? $this->crm_work_order_model->find($wo_id) : NULL;
        if ($wo && in_array($wo['status'], array('delivered', 'returned'), TRUE)) {
            $wo = NULL;
        }
        if (!$wo) {
            $open = $this->crm_work_order_model->find_open_for_vehicle((int) $est['vehicle_id']);
            $wo = $open ? $this->crm_work_order_model->find($open['id']) : NULL;
        }
        $made = FALSE;
        if (!$wo) {
            $specs = $this->crm_work_order_model->last_car_specs((int) $est['vehicle_id']);
            $new = $this->crm_work_order_model->create(array(
                'user_id'      => (int) $est['user_id'],
                'vehicle_id'   => (int) $est['vehicle_id'],
                'workshop'     => (string) $est['workshop'],
                'advisor_id'   => (int) $est['advisor_id'] ?: (int) $this->admin['id'],
                'odometer_km'  => $est['odometer_km'],
                'fuel_pct'     => $est['fuel_pct'],
                'fuel_type'    => $specs['fuel_type'],
                'transmission' => $specs['transmission'],
                'complaint'    => $est['remark'],
            ), (int) $this->admin['id']);
            if (!$new) {
                $this->flash('error', 'Could not open a work order for this car.');
                redirect(admin_url('estimates/'.(int) $est['id']));
            }
            $wo = $this->crm_work_order_model->find($new);
            $made = TRUE;
        }
        list($a, $u, $r) = $this->crm_estimate_model->copy_to_work_order($est, (int) $wo['id'], (int) $this->admin['id']);
        $this->crm_work_order_model->log($wo['id'], (int) $this->admin['id'], 'note', '✅ Estimate '.$est['es_number'].' approved. Work to do is on this work order.');
        $this->audit->log('admin', $this->admin['id'], 'estimate.convert', 'estimate', (int) $est['id'], array('work_order_id' => (int) $wo['id']));
        $this->flash('success', ($made ? 'Work order '.$wo['ro_number'].' opened. ' : '').'Copied to '.$wo['ro_number'].': '.$a.' added, '.$u.' updated'.($r ? ', '.$r.' removed' : '').'.');
        redirect(admin_url('job-cards/'.(int) $wo['id']));
    }

    /** GET: estimate PDF (?dl=1 to download). */
    public function pdf($id)
    {
        $this->require_perm('bookings.view');
        $est = $this->_est_or_404($id);
        $this->load->library('job_documents');
        $this->_pdf_out($this->job_documents->estimate_pdf($est), $est['es_number'].'.pdf');
    }

    /** POST: send the estimate PDF from the YMO WhatsApp number (Approve / Call me buttons). */
    public function send($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $est = $this->_est_or_404($id);
        $this->load->library('job_documents');
        list($ok, $msg) = $this->job_documents->send_estimate($est, (int) $this->admin['id']);
        $this->flash($ok ? 'success' : 'error', $msg);
        redirect(admin_url('estimates/'.(int) $id));
    }

    public function delete($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $est = $this->_est_or_404($id);
        // A converted estimate's items stay on the work order; only the estimate record goes.
        $this->crm_estimate_model->soft_delete($id);
        $this->audit->log('admin', $this->admin['id'], 'estimate.delete', 'estimate', (int) $id, array('es' => $est['es_number']));
        $this->flash('success', $est['es_number'].' removed.');
        redirect(admin_url('estimates'));
    }

    // --- helpers -----------------------------------------------------------

    /** A change after approval / refusal puts the estimate back to Draft so it is shared again. */
    protected function _reopen_if_closed(array $est)
    {
        if (in_array($est['status'], array('refused', 'approved'), TRUE)) {
            $this->crm_estimate_model->update($est['id'], array('status' => 'draft'));
        }
    }

    protected function _line_from_post($cur)
    {
        $item = NULL;
        if (!$cur && (int) $this->input->post('catalog_item_id') > 0) {
            $item = $this->crm_catalog_model->find((int) $this->input->post('catalog_item_id'));
        }
        $name = trim((string) $this->input->post('name')) ?: ($item['name'] ?? ($cur['name'] ?? ''));
        $desc = $this->input->post('description');
        $rate = $this->input->post('rate');
        $tax = $this->input->post('tax_pct');
        return array(
            'type'            => $item ? $item['type'] : ($this->input->post('type') === 'part' ? 'part' : 'service'),
            'catalog_item_id' => $item ? (int) $item['id'] : NULL,
            'name'            => mb_substr($name, 0, 255),
            'description'     => $desc !== NULL ? (trim((string) $desc) ?: NULL) : ($item['description'] ?? ($cur['description'] ?? NULL)),
            'qty'             => max(0.01, (float) ($this->input->post('qty') ?: 1)),
            'rate'            => $rate !== NULL && $rate !== '' ? max(0, (float) $rate) : (float) ($item['rate'] ?? ($cur['rate'] ?? 0)),
            'discount_pct'    => min(100, max(0, (float) $this->input->post('discount_pct'))),
            'tax_pct'         => $tax !== NULL && $tax !== '' ? max(0, (float) $tax) : 0,
            'tax_inclusive'   => $this->input->post('tax_inclusive') === '0' ? 0 : 1,
        );
    }

    protected function _pdf_out($bytes, $name)
    {
        if ($bytes === NULL) {
            show_error('The PDF could not be made: '.$this->job_documents->last_error(), 500);
        }
        $this->output->set_header('Content-Type: application/pdf')
            ->set_header('Content-Disposition: '.($this->input->get('dl') ? 'attachment' : 'inline').'; filename="'.$name.'"')
            ->set_header('Cache-Control: private, no-store')->set_output($bytes);
    }

    protected function _est_or_404($id)
    {
        $est = $this->crm_estimate_model->find($id);
        if (!$est) {
            show_404();
        }
        return $est;
    }

    protected function _post_only()
    {
        if ($this->input->method() !== 'post') {
            show_error('Method not allowed', 405);
        }
    }

    protected function _json(array $d)
    {
        $d['csrf'] = $this->security->get_csrf_hash();
        $this->output->set_content_type('application/json')->set_output(json_encode($d));
    }

    /** Car makes for the "Customer & car" dialog. */
    protected function _makes()
    {
        $this->load->model('vehicle_model');
        return $this->vehicle_model->makes();
    }
}
