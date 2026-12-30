<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Job cards (work orders). Advisor screen: open from a booking or for a walk-in,
 * services + parts from the Catalogue, technicians, status flow, printable job card.
 * Permissions: bookings.view to see, bookings.edit to change.
 */
class Work_orders extends Admin_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('crm_work_order_model', 'crm_catalog_model', 'crm_technician_model', 'admin_model', 'booking_model'));
        $this->load->helper('review');
        $this->load->library('audit');
    }

    public function index()
    {
        $this->require_perm('bookings.view');
        $this->crm_work_order_model->ensure_schema();
        $workshops = ymo_review_workshops();
        $ws = (string) $this->input->get('ws');
        if (!isset($workshops[$ws])) {
            $ws = '';
        }
        $tab = (string) $this->input->get('tab');
        if ($tab === 'returned' || $tab === 'on_hold') {
            $tab = $tab === 'returned' ? 'closed' : 'in_progress';
        }
        // "all" / "open" still work from links (customer page search); they are not shown as tabs.
        if (!isset(Crm_work_order_model::TABS[$tab]) && $tab !== 'all' && $tab !== 'open') {
            $tab = 'in_progress';
        }
        $q = trim((string) $this->input->get('q'));
        $per = 25;
        $page = max(1, (int) $this->input->get('p'));
        $res = $this->crm_work_order_model->page($tab, $ws, $q, $per, ($page - 1) * $per);
        if ($res['total'] && ($page - 1) * $per >= $res['total']) {
            $page = (int) ceil($res['total'] / $per);
            $res = $this->crm_work_order_model->page($tab, $ws, $q, $per, ($page - 1) * $per);
        }
        $this->render('admin/work_orders/index', array(
            'title'     => 'Work orders',
            'rows'      => $res['rows'],
            'tab'       => $tab,
            'ws'        => $ws,
            'q'         => $q,
            'counts'    => $this->crm_work_order_model->counts($ws),
            'workshops' => $workshops,
            'pager'     => array('page' => $page, 'pages' => (int) ceil($res['total'] / $per), 'total' => $res['total'], 'per' => $per, 'param' => 'p', 'anchor' => 'list', 'path' => 'job-cards', 'noun' => 'work orders'),
            'can_edit'  => crm_can('bookings.edit'),
        ));
    }

    /** GET form / POST create. ?booking_id= opens it from a booking. */
    public function create()
    {
        $this->require_perm('bookings.edit');
        $this->load->model(array('vehicle_model', 'user_model'));
        $this->load->library('crm_booking_service');
        $this->crm_work_order_model->ensure_schema();

        $booking_id = (int) ($this->input->post('booking_id') ?: $this->input->get('booking_id'));
        $booking = $booking_id ? $this->booking_model->find_detailed($booking_id) : NULL;
        if ($booking_id && !$booking) {
            show_404();
        }
        if ($booking) {
            $open = $this->crm_work_order_model->find_open_for_booking($booking_id);
            if ($open) {
                $this->flash('success', 'This booking already has work order '.$open['ro_number'].'.');
                redirect(admin_url('job-cards/'.(int) $open['id']));
            }
        }

        if ($this->input->method() === 'post') {
            return $this->_store($booking);
        }
        $this->render('admin/work_orders/create', array(
            'title'     => 'New work order',
            'booking'   => $booking,
            'workshops' => ymo_review_workshops(),
            'admins'    => $this->admin_model->list_active(),
            'makes'     => $this->vehicle_model->makes(),
            'me'        => (int) $this->admin['id'],
        ));
    }

    protected function _store($booking)
    {
        $back = admin_url('job-cards/new'.($booking ? '?booking_id='.(int) $booking['id'] : ''));
        if (!$booking) {
            // Pasted numbers (+91 98765 43210, 098765-43210…) → 10 digits before checking.
            if (($raw_mobile = $this->input->post('mobile')) !== NULL && ($clean_mobile = ymo_indian_mobile($raw_mobile)) !== '') {
                $_POST['mobile'] = $clean_mobile;
            }
            $this->form_validation->set_rules('mobile', 'Mobile', 'trim|required|regex_match[/^[6-9]\d{9}$/]');
            $this->form_validation->set_rules('name', 'Name', 'trim|required|max_length[120]');
        }
        $this->form_validation->set_rules('odometer_km', 'Odometer', 'trim|required|is_natural');
        $this->form_validation->set_rules('fuel_pct', 'Fuel', 'trim|is_natural|less_than_equal_to[100]');
        $this->form_validation->set_rules('fuel_type', 'Fuel type', 'trim|required|in_list[petrol,diesel,cng,electric,hybrid,lpg]');
        $this->form_validation->set_rules('transmission', 'Transmission', 'trim|in_list[mt,at,amt,cvt,dct]');
        $this->form_validation->set_rules('complaint', 'Customer complaint', 'trim|max_length[3000]');
        if (!$this->form_validation->run()) {
            $this->flash('error', strip_tags(validation_errors(' ', ' ')) ?: 'Check the form.');
            redirect($back);
        }

        if ($booking) {
            $user_id = (int) $booking['user_id'];
            $vehicle_id = (int) $booking['vehicle_id'];
        } else {
            $mobile = $this->input->post('mobile');
            $user = $this->crm_booking_service->find_user_by_mobile($mobile);
            if (!$user) {
                $uid = $this->crm_booking_service->create_customer(
                    $this->input->post('name'), $mobile, $this->input->post('email'), '', ''
                );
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
                $vehicle_id = $this->vehicle_model->create(array(
                    'user_id' => $user_id, 'make_id' => $make_id, 'variant' => $variant, 'vehicle_number' => $number,
                ));
            }
        }

        // Customer address (optional): saved on the customer for the work order, estimate and invoice.
        $address = trim((string) $this->input->post('address'));
        if ($address !== '') {
            $this->crm_work_order_model->set_customer_address($user_id, $address);
        }

        $open = $this->crm_work_order_model->find_open_for_vehicle($vehicle_id);
        if ($open) {
            $this->flash('warning', 'This car already has an open work order, '.$open['ro_number'].'.');
            redirect(admin_url('job-cards/'.(int) $open['id']));
        }

        $workshops = ymo_review_workshops();
        $ws = (string) $this->input->post('workshop');
        $advisor = (int) $this->input->post('advisor_id');
        $id = $this->crm_work_order_model->create(array(
            'booking_id'           => $booking ? (int) $booking['id'] : NULL,
            'user_id'              => $user_id,
            'vehicle_id'           => $vehicle_id,
            'workshop'             => isset($workshops[$ws]) ? $ws : '',
            'booking_type'         => in_array($this->input->post('booking_type'), array('workshop', 'pickup', 'doorstep'), TRUE) ? $this->input->post('booking_type') : 'workshop',
            'odometer_km'          => $this->_int_or_null('odometer_km'),
            'fuel_pct'             => $this->_int_or_null('fuel_pct'),
            'fuel_type'            => (string) $this->input->post('fuel_type'),
            'transmission'         => (string) $this->input->post('transmission'),
            'advisor_id'           => $advisor > 0 ? $advisor : (int) $this->admin['id'],
            'complaint'            => trim((string) $this->input->post('complaint')) ?: NULL,
            'expected_delivery_at' => $this->_datetime_or_null('expected_delivery_at'),
        ), (int) $this->admin['id']);
        if (!$id) {
            $this->flash('error', 'Could not create the work order. Please try again.');
            redirect($back);
        }

        // From a booking: its package becomes the first service line.
        if ($booking && !empty($booking['package_name'])) {
            $snap = json_decode((string) $booking['package_snapshot'], TRUE) ?: array();
            $features = isset($snap['features']) && is_array($snap['features']) ? implode('; ', $snap['features']) : '';
            $this->crm_work_order_model->add_line($id, array(
                'type'          => 'service',
                'name'          => $booking['package_name'],
                'description'   => $features !== '' ? $features : NULL,
                'qty'           => 1,
                'rate'          => (float) ($snap['price'] ?? $booking['package_price']),
                'tax_pct'       => 0,
                'tax_inclusive' => 1,
            ), (int) $this->admin['id']);
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'booking', 'Opened from booking '.$booking['reference']);
        }
        $this->audit->log('admin', $this->admin['id'], 'work_order.create', 'work_order', $id, array('booking_id' => $booking ? (int) $booking['id'] : NULL));
        $wo = $this->crm_work_order_model->find($id);
        $this->flash('success', 'Work order '.$wo['ro_number'].' opened.');
        redirect(admin_url('job-cards/'.$id));
    }

    public function view($id)
    {
        $this->require_perm('bookings.view');
        $wo = $this->crm_work_order_model->find($id);
        if (!$wo) {
            show_404();
        }
        $this->load->model('crm_inspection_model');
        $insp = $this->crm_inspection_model->for_work_order($id);
        $this->load->model(array('crm_doc_send_model', 'crm_estimate_model'));
        $this->crm_estimate_model->ensure_schema();
        $inv_row = $this->_billing('for_work_order', $id);
        $this->render('admin/work_orders/view', array(
            'doc_send'    => $this->crm_doc_send_model->latest('work_order', (int) $id),
            'est_pending' => $this->crm_estimate_model->pending_for_work_order((int) $id),
            'inv_send'    => $inv_row ? $this->crm_doc_send_model->latest('invoice', (int) $inv_row['id']) : NULL,
            'title'       => $wo['ro_number'],
            'inspection'  => $insp,
            'insp_counts' => $insp ? Crm_inspection_model::counts($this->crm_inspection_model->items($insp['id'])) : NULL,
            'wo'          => $wo,
            'lines'       => $this->crm_work_order_model->lines($id),
            'techs'       => $this->crm_work_order_model->technicians($id),
            'events'      => $this->crm_work_order_model->events($id, 50),
            'history'     => $this->crm_work_order_model->history_for_vehicle($wo['vehicle_id'], $id, 8),
            'admins'      => $this->admin_model->list_active(),
            'tech_list'   => $this->crm_technician_model->all(TRUE),
            'photos'      => $this->crm_work_order_model->photos($id),
            'estimates'   => $this->crm_work_order_model->estimates($id),
            'es_list'     => $this->_estimates_for($id),
            'status_log'  => $this->_status_log($id),
            'invoice'     => $this->_billing('for_work_order', $id),
            'invoices'    => $this->_billing('all_for_work_order', $id),
            'pay_accounts'=> $this->_billing('accounts'),
            'billing'     => $this->_billing('settings'),
            'workshops'   => ymo_review_workshops(),
            'makes'       => $this->_makes(),
            'tag_list'    => $this->crm_work_order_model->tag_suggestions(),
            'received'    => $this->crm_work_order_model->received($id),
            'can_edit'    => crm_can('bookings.edit'),
        ));
    }

    /** POST: job details (workshop, odometer, advisor, technicians, bay, delivery, complaint, instructions, LPO). */
    public function update($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $workshops = ymo_review_workshops();
        $ws = (string) $this->input->post('workshop');
        $advisor = (int) $this->input->post('advisor_id');
        $d = array(
            'workshop'             => isset($workshops[$ws]) ? $ws : $wo['workshop'],
            'booking_type'         => in_array($this->input->post('booking_type'), array('workshop', 'pickup', 'doorstep'), TRUE) ? $this->input->post('booking_type') : $wo['booking_type'],
            'odometer_km'          => $this->_int_or_null('odometer_km'),
            'fuel_pct'             => $this->_int_or_null('fuel_pct') === NULL ? NULL : min(100, $this->_int_or_null('fuel_pct')),
            'fuel_type'            => in_array($this->input->post('fuel_type'), array('petrol', 'diesel', 'cng', 'electric', 'hybrid', 'lpg'), TRUE) ? $this->input->post('fuel_type') : (string) ($wo['fuel_type'] ?? ''),
            'transmission'         => in_array($this->input->post('transmission'), array('mt', 'at', 'amt', 'cvt', 'dct'), TRUE) ? $this->input->post('transmission') : (string) ($wo['transmission'] ?? ''),
            'advisor_id'           => $advisor > 0 ? $advisor : NULL,
            'bay'                  => mb_substr(trim((string) $this->input->post('bay')), 0, 20),
            'expected_delivery_at' => $this->_datetime_or_null('expected_delivery_at'),
            'complaint'            => trim((string) $this->input->post('complaint')) ?: NULL,
            'instructions'         => trim((string) $this->input->post('instructions')) ?: NULL,
            'lpo_number'           => mb_substr(trim((string) $this->input->post('lpo_number')), 0, 40),
            'lpo_date'             => $this->input->post('lpo_date') ? date('Y-m-d', strtotime($this->input->post('lpo_date'))) : NULL,
            'lpo_amount'           => $this->input->post('lpo_amount') !== '' && $this->input->post('lpo_amount') !== NULL ? round((float) $this->input->post('lpo_amount'), 2) : NULL,
            'notify_customer'      => $this->input->post('notify_customer') ? 1 : 0,
        );
        if ($this->input->post('tags') !== NULL) {
            $d['tags'] = Crm_work_order_model::join_tags($this->input->post('tags'));
        }
        if ($d['fuel_pct'] === NULL && $this->input->post('fuel_pct') === '0') {
            $d['fuel_pct'] = 0;
        }
        $changes = array();
        $labels = array('workshop' => 'Workshop', 'odometer_km' => 'Odometer', 'fuel_pct' => 'Fuel', 'fuel_type' => 'Fuel type', 'transmission' => 'Transmission', 'advisor_id' => 'Advisor', 'bay' => 'Bay', 'expected_delivery_at' => 'Expected delivery', 'complaint' => 'Complaint', 'instructions' => 'Workshop instructions', 'lpo_number' => 'LPO', 'notify_customer' => 'WhatsApp updates', 'tags' => 'Tags');
        foreach ($labels as $k => $label) {
            if (array_key_exists($k, $d) && (string) ($wo[$k] ?? '') !== (string) $d[$k] && !($k === 'expected_delivery_at' && substr((string) $wo[$k], 0, 16) === substr((string) $d[$k], 0, 16))) {
                $changes[] = $label;
            }
        }
        $this->crm_work_order_model->update($id, $d);

        $before = array_map('intval', array_column($this->crm_work_order_model->technicians($id), 'id'));
        $after = $this->crm_work_order_model->set_technicians($id, (array) $this->input->post('technicians'));
        sort($before);
        sort($after);
        if ($before !== $after) {
            $changes[] = 'Technicians';
        }
        if ($changes) {
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'details', 'Updated: '.implode(', ', $changes));
        }
        $this->flash('success', $changes ? 'Saved.' : 'Nothing changed.');
        redirect(admin_url('job-cards/'.$id).'#details');
    }

    /** POST: add a service or part line (from the Catalogue or typed). */
    public function line_add($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $type = $this->input->post('type') === 'part' ? 'part' : 'service';
        $item = NULL;
        if ((int) $this->input->post('catalog_item_id') > 0) {
            $item = $this->crm_catalog_model->find((int) $this->input->post('catalog_item_id'));
        }
        $name = trim((string) $this->input->post('name')) ?: ($item['name'] ?? '');
        if ($name === '') {
            $this->flash('error', 'Pick an item from the list or type a name.');
            redirect(admin_url('job-cards/'.$id).'#lines');
        }
        $rate = $this->input->post('rate');
        $tax = $this->input->post('tax_pct');
        $line = array(
            'type'            => $item ? $item['type'] : $type,
            'catalog_item_id' => $item ? (int) $item['id'] : NULL,
            'name'            => mb_substr($name, 0, 255),
            'description'     => $this->input->post('description') !== NULL ? (trim((string) $this->input->post('description')) ?: NULL) : ($item && $item['description'] !== NULL && trim((string) $this->input->post('name')) === '' ? $item['description'] : NULL),
            'qty'             => max(0.01, (float) ($this->input->post('qty') ?: 1)),
            'rate'            => $rate !== NULL && $rate !== '' ? max(0, (float) $rate) : (float) ($item['rate'] ?? 0),
            'discount_pct'    => min(100, max(0, (float) $this->input->post('discount_pct'))),
            'tax_pct'         => $tax !== NULL && $tax !== '' ? max(0, (float) $tax) : (float) ($item['tax_pct'] ?? 0),
            'tax_inclusive'   => $this->input->post('tax_inclusive') !== NULL ? ($this->input->post('tax_inclusive') === '0' ? 0 : 1) : (int) ($item['tax_inclusive'] ?? 1),
            'technician_id'   => (int) $this->input->post('technician_id') ?: NULL,
            'approval'        => $this->input->post('ask_customer') || $this->input->post('approval') === 'pending' ? 'pending' : 'approved',
        );
        $this->crm_work_order_model->add_line($id, $line, (int) $this->admin['id']);
        $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'line', 'Added '.$line['type'].': '.$line['name'].($line['approval'] === 'pending' ? ' (waiting for customer OK)' : ''));
        $this->flash('success', 'Added '.$line['name'].'.');
        redirect(admin_url('job-cards/'.$id).'#'.$line['type'].'s');
    }

    /** POST: change qty / rate / discount / tax / technician of a line. */
    public function line_update($id, $line_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_wo_or_404($id);
        $cur = $this->crm_work_order_model->find_line($id, $line_id);
        if (!$cur) {
            show_404();
        }
        $patch = array(
            'name'          => mb_substr(trim((string) $this->input->post('name')) ?: $cur['name'], 0, 255),
            'qty'           => max(0.01, (float) ($this->input->post('qty') ?: $cur['qty'])),
            'rate'          => max(0, (float) $this->input->post('rate')),
            'discount_pct'  => min(100, max(0, (float) $this->input->post('discount_pct'))),
            'tax_pct'       => max(0, (float) $this->input->post('tax_pct')),
            'tax_inclusive' => $this->input->post('tax_inclusive') === '0' ? 0 : 1,
            'technician_id' => (int) $this->input->post('technician_id') ?: NULL,
        );
        if ($this->input->post('description') !== NULL) {
            $patch['description'] = trim((string) $this->input->post('description')) ?: NULL;
        }
        $appr = (string) $this->input->post('approval');
        if (isset(Crm_work_order_model::APPROVAL[$appr]) && $appr !== $cur['approval']) {
            $patch['approval'] = $appr;
            $patch['approved_at'] = $appr === 'approved' ? date('Y-m-d H:i:s') : NULL;
        }
        $this->crm_work_order_model->update_line($id, $line_id, $patch);
        $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'line', 'Changed '.$patch['name']
            .(isset($patch['approval']) ? ' → '.Crm_work_order_model::APPROVAL[$patch['approval']] : ''));
        $this->flash('success', 'Saved '.$patch['name'].'.');
        redirect(admin_url('job-cards/'.$id).'#'.$cur['type'].'s');
    }

    public function line_delete($id, $line_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_wo_or_404($id);
        $cur = $this->crm_work_order_model->find_line($id, $line_id);
        if ($cur) {
            $this->crm_work_order_model->delete_line($id, $line_id);
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'line', 'Removed '.$cur['type'].': '.$cur['name']);
            $this->flash('success', 'Removed '.$cur['name'].'.');
        }
        redirect(admin_url('job-cards/'.$id).'#lines');
    }

    /** POST: tick / untick a line as done (the advisor can do what technicians do). */
    public function line_done($id, $line_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_wo_or_404($id);
        $cur = $this->crm_work_order_model->find_line($id, $line_id);
        if ($cur) {
            $done = empty($cur['done_at']);
            $this->crm_work_order_model->set_line_done($id, $line_id, $done, (int) $this->admin['id']);
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'line', ($done ? 'Done: ' : 'Not done: ').$cur['name']);
        }
        redirect(admin_url('job-cards/'.$id).'#'.($cur ? $cur['type'].'s' : 'services'));
    }

    /** POST to=status. Moves the linked booking along too (in progress / completed). */
    public function status($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        if ($this->input->post('to') === 'in_progress' && trim((string) $this->input->post('expected_delivery_at')) !== '') {
            $eta = $this->_datetime_or_null('expected_delivery_at');
            if ($eta && $eta !== $wo['expected_delivery_at']) {
                $this->crm_work_order_model->update($id, array('expected_delivery_at' => $eta));
                $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'details', 'Expected delivery '.date('d M, h:i A', strtotime($eta)));
            }
        }
        $this->load->library('work_order_flow');
        list($ok, $msg, $level) = $this->work_order_flow->change(
            $wo, (string) $this->input->post('to'), mb_substr(trim((string) $this->input->post('note')), 0, 200), (int) $this->admin['id']
        );
        $this->flash($level, $msg);
        redirect(admin_url('job-cards/'.$id));
    }

    /** POST: a note on the job (shows in the activity log and on the technicians' phones). */
    public function note($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_wo_or_404($id);
        $text = mb_substr(trim((string) $this->input->post('note')), 0, 500);
        if ($text !== '') {
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'note', $text);
            $this->flash('success', 'Note added.');
        }
        redirect(admin_url('job-cards/'.$id).'#activity');
    }

    /**
     * POST advisor_id and/or technicians[] (+ techs_sent=1): the Supervisor / Assigned to boxes
     * at the top of the work order. Works at any stage. JSON for fetch(), redirect otherwise.
     */
    public function assign($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $changes = array();
        if ($this->input->post('advisor_id') !== NULL) {
            $adv = (int) $this->input->post('advisor_id') ?: NULL;
            if ((int) $wo['advisor_id'] !== (int) $adv) {
                $this->crm_work_order_model->update($id, array('advisor_id' => $adv));
                $name = '';
                foreach ($this->admin_model->list_active() as $a) {
                    if ((int) $a['id'] === (int) $adv) { $name = $a['name']; }
                }
                $changes[] = 'Supervisor '.($name !== '' ? $name : 'removed');
            }
        }
        if ($this->input->post('techs_sent')) {
            $before = array_map('intval', array_column($this->crm_work_order_model->technicians($id), 'id'));
            $after = $this->crm_work_order_model->set_technicians($id, (array) $this->input->post('technicians'));
            sort($before);
            sort($after);
            if ($before !== $after) {
                $names = array_column($this->crm_work_order_model->technicians($id), 'name');
                $changes[] = 'Assigned to '.($names ? implode(', ', $names) : 'nobody');
            }
        }
        if ($changes) {
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'details', implode(' · ', $changes));
        }
        if ($this->input->is_ajax_request()) {
            return $this->_json(array('ok' => TRUE, 'msg' => $changes ? implode(' · ', $changes) : 'No change'));
        }
        $this->flash('success', $changes ? implode(' · ', $changes).'.' : 'Nothing changed.');
        redirect(admin_url('job-cards/'.$id));
    }

    /** POST: some of the job fields (the pencil dialogs). Only fields that are posted change. */
    public function field($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $workshops = ymo_review_workshops();
        $p = function ($k) { return $this->input->post($k); };
        $d = array();
        if ($p('odometer_km') !== NULL) { $d['odometer_km'] = $this->_int_or_null('odometer_km'); }
        if ($p('fuel_pct') !== NULL) { $v = $this->_int_or_null('fuel_pct'); $d['fuel_pct'] = $v === NULL ? NULL : min(100, $v); }
        if ($p('fuel_type') !== NULL && in_array($p('fuel_type'), array('', 'petrol', 'diesel', 'cng', 'electric', 'hybrid', 'lpg'), TRUE)) { $d['fuel_type'] = (string) $p('fuel_type'); }
        if ($p('transmission') !== NULL && in_array($p('transmission'), array('', 'mt', 'at', 'amt', 'cvt', 'dct'), TRUE)) { $d['transmission'] = (string) $p('transmission'); }
        if ($p('lpo_number') !== NULL) {
            $d['lpo_number'] = mb_substr(trim((string) $p('lpo_number')), 0, 40);
            $d['lpo_date'] = $p('lpo_date') ? date('Y-m-d', strtotime($p('lpo_date'))) : NULL;
            $d['lpo_amount'] = $p('lpo_amount') !== '' && $p('lpo_amount') !== NULL ? round((float) $p('lpo_amount'), 2) : NULL;
        }
        if ($p('complaint') !== NULL) { $d['complaint'] = trim((string) $p('complaint')) ?: NULL; }
        if ($p('instructions') !== NULL) { $d['instructions'] = trim((string) $p('instructions')) ?: NULL; }
        if ($p('tags') !== NULL) { $d['tags'] = Crm_work_order_model::join_tags($p('tags')); }
        if ($p('expected_delivery_at') !== NULL) { $d['expected_delivery_at'] = $this->_datetime_or_null('expected_delivery_at'); }
        if ($p('workshop') !== NULL && isset($workshops[$p('workshop')])) { $d['workshop'] = (string) $p('workshop'); }
        if ($p('booking_type') !== NULL && in_array($p('booking_type'), array('workshop', 'pickup', 'doorstep'), TRUE)) { $d['booking_type'] = (string) $p('booking_type'); }
        if ($p('notify_sent') !== NULL) { $d['notify_customer'] = $p('notify_customer') ? 1 : 0; }
        $labels = array('odometer_km' => 'Odometer', 'fuel_pct' => 'Fuel', 'fuel_type' => 'Fuel type', 'transmission' => 'Transmission', 'lpo_number' => 'LPO', 'complaint' => 'Customer remark', 'instructions' => 'Workshop instruction', 'tags' => 'Tags', 'expected_delivery_at' => 'Expected delivery', 'workshop' => 'Workshop', 'booking_type' => 'Booking type', 'notify_customer' => 'WhatsApp updates');
        $changes = array();
        foreach ($d as $k => $v) {
            if ((string) ($wo[$k] ?? '') !== (string) $v && !($k === 'expected_delivery_at' && substr((string) $wo[$k], 0, 16) === substr((string) $v, 0, 16))) {
                $changes[] = $labels[$k] ?? $k;
            }
        }
        if ($changes) {
            $this->crm_work_order_model->update($id, $d);
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'details', 'Updated: '.implode(', ', array_unique($changes)));
        }
        $this->flash('success', $changes ? 'Saved.' : 'Nothing changed.');
        redirect(admin_url('job-cards/'.$id).($this->input->post('back') ? '#'.preg_replace('/[^a-z_-]/', '', (string) $this->input->post('back')) : ''));
    }

    /** POST kind=assets|issues, text: add one plain-text item. */
    public function item_add($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $kind = $this->input->post('kind') === 'issues' ? 'issues' : 'assets';
        $items = Crm_work_order_model::split_list($wo[$kind] ?? '');
        $new = array();
        foreach (preg_split('/\r?\n/', (string) $this->input->post('text')) as $t) {
            if (trim($t) !== '') { $new[] = $t; }
        }
        if ($new) {
            $this->crm_work_order_model->update($id, array($kind => Crm_work_order_model::join_list(array_merge($items, $new))));
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'details', ($kind === 'issues' ? 'Issue' : 'Asset').' added: '.implode(', ', $new));
        }
        redirect(admin_url('job-cards/'.$id).'#'.$kind);
    }

    /** POST kind=assets|issues, i=index: remove one item. */
    public function item_remove($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $kind = $this->input->post('kind') === 'issues' ? 'issues' : 'assets';
        $items = Crm_work_order_model::split_list($wo[$kind] ?? '');
        $i = (int) $this->input->post('i');
        if (isset($items[$i])) {
            $gone = $items[$i];
            unset($items[$i]);
            $patch = array($kind => Crm_work_order_model::join_list($items));
            if ($kind === 'issues' && !in_array($gone, $items, TRUE)) {
                $patch['issues_done'] = json_encode(array_values(array_diff(Crm_work_order_model::issues_done($wo), array($gone))), JSON_UNESCAPED_UNICODE);
            }
            $this->crm_work_order_model->update($id, $patch);
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'details', ($kind === 'issues' ? 'Issue' : 'Asset').' removed: '.$gone);
        }
        redirect(admin_url('job-cards/'.$id).'#'.$kind);
    }

    /** POST i: tick / untick an issue as done (kept in crm_work_orders.issues_done). */
    public function item_done($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $items = Crm_work_order_model::split_list($wo['issues'] ?? '');
        $i = (int) $this->input->post('i');
        if (isset($items[$i])) {
            $t = $items[$i];
            $done = Crm_work_order_model::issues_done($wo);
            $now = !in_array($t, $done, TRUE);
            $done = $now ? array_merge($done, array($t)) : array_values(array_diff($done, array($t)));
            $done = array_values(array_intersect(array_unique($done), $items)); // drop texts no longer listed
            $this->crm_work_order_model->update($id, array('issues_done' => json_encode($done, JSON_UNESCAPED_UNICODE)));
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'details', ($now ? 'Issue done: ' : 'Issue not done: ').$t);
        }
        redirect(admin_url('job-cards/'.$id).'#issues');
    }

    /** POST multipart photos[] + kind: the advisor adds photos (same storage as the technicians' phones). */
    public function photo_add($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_wo_or_404($id);
        $this->load->library('job_photo_service');
        $kind = (string) $this->input->post('kind');
        $files = $this->job_photo_service->files_from_upload('photos');
        if (!$files) {
            $this->flash('error', 'Choose one or more photos.');
            redirect(admin_url('job-cards/'.$id).'#photos');
        }
        $saved = 0;
        $err = '';
        foreach ($files as $f) {
            list($pid, $e) = $this->job_photo_service->save((int) $id, $f, $kind, (int) $this->admin['id'], NULL, NULL);
            if ($pid) {
                $saved++;
            } else {
                $err = $e;
            }
        }
        if ($saved) {
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'photo', 'Added '.$saved.' photo'.($saved > 1 ? 's' : '').' ('.(Crm_work_order_model::PHOTO_KINDS[$kind] ?? 'During work').')');
        }
        $this->flash($err === '' ? 'success' : ($saved ? 'warning' : 'error'), ($saved ? 'Added '.$saved.' photo'.($saved > 1 ? 's' : '').'. ' : '').$err);
        redirect(admin_url('job-cards/'.$id).'#photos');
    }

    public function photo_delete($id, $photo_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_wo_or_404($id);
        $p = $this->crm_work_order_model->find_photo($photo_id);
        if ($p && (int) $p['work_order_id'] === (int) $id) {
            $this->load->library('job_photo_service');
            $this->job_photo_service->remove($p);
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'photo', 'Removed a photo');
            $this->flash('success', 'Photo removed.');
        }
        redirect(admin_url('job-cards/'.$id).'#photos');
    }

    /** GET: streams a job photo from storage (?t=1 for the thumbnail). Staff only. */
    public function photo($photo_id)
    {
        $this->require_perm('bookings.view');
        $p = $this->crm_work_order_model->find_photo($photo_id);
        if (!$p) {
            show_404();
        }
        $this->load->library('job_photo_service');
        $this->job_photo_service->stream($p, (bool) $this->input->get('t'));
    }

    /** Billing model call that never breaks the job card if billing tables are missing. */
    protected function _billing($method, $arg = NULL)
    {
        $this->load->model('crm_billing_model');
        if (!$this->crm_billing_model->ensure_schema()) {
            return $method === 'for_work_order' ? NULL : array();
        }
        return $arg === NULL ? $this->crm_billing_model->$method() : $this->crm_billing_model->$method($arg);
    }

    /** POST scope=pending|all, note, photo_ids[]: send an estimate on WhatsApp (PDF + Approve / Call me). */
    public function estimate_send($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $this->load->library('work_order_customer');
        list($ok, $msg) = $this->work_order_customer->send_estimate(
            $wo,
            $this->input->post('scope') === 'all' ? 'all' : 'pending',
            mb_substr(trim((string) $this->input->post('note')), 0, 300),
            (array) $this->input->post('photo_ids'),
            (int) $this->admin['id']
        );
        $this->flash($ok ? 'success' : 'error', $msg);
        redirect(admin_url('job-cards/'.$id).'#approval');
    }

    /** POST action=approve|decline: the customer answered on a call / in person. */
    public function estimate_respond($id, $est_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_wo_or_404($id);
        $est = $this->crm_work_order_model->find_estimate($est_id);
        $action = $this->input->post('action') === 'decline' ? 'decline' : 'approve';
        if (!$est || (int) $est['work_order_id'] !== (int) $id || in_array($est['status'], array('approved', 'declined', 'superseded'), TRUE)) {
            $this->flash('error', 'That estimate is already closed.');
            redirect(admin_url('job-cards/'.$id).'#approval');
        }
        $this->load->library('work_order_customer');
        $this->work_order_customer->respond($est, $action, 'advisor', (int) $this->admin['id']);
        $this->flash('success', $action === 'approve' ? 'Marked approved. Technicians can do the work now.' : 'Marked as declined. Those items are not billed.');
        redirect(admin_url('job-cards/'.$id).'#approval');
    }

    /** POST action=approve|decline line_ids[]: approve or decline waiting work without an estimate (customer agreed on a call). */
    public function approval($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $this->_wo_or_404($id);
        $action = $this->input->post('action') === 'decline' ? 'declined' : 'approved';
        $ids = array_column($this->crm_work_order_model->pending_lines($id), 'id');
        $n = $this->crm_work_order_model->set_approval($id, $ids, $action);
        if ($n) {
            $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'estimate', 'Advisor marked '.$n.' waiting item'.($n > 1 ? 's' : '').' '.($action === 'approved' ? 'approved' : 'declined').' (customer told on call / in person)');
            if ($action === 'approved') {
                $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'note', '✅ Customer approved the extra work. Go ahead.');
            }
        }
        $this->flash('success', $n ? 'Updated '.$n.' item'.($n > 1 ? 's' : '').'.' : 'Nothing was waiting.');
        redirect(admin_url('job-cards/'.$id).'#approval');
    }

    /** POST text: send one job photo to the customer on WhatsApp. */
    public function photo_send($id, $photo_id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $p = $this->crm_work_order_model->find_photo($photo_id);
        if (!$p || (int) $p['work_order_id'] !== (int) $id) {
            show_404();
        }
        $this->load->library('work_order_customer');
        list($ok, $msg) = $this->work_order_customer->send_photo($wo, $p, mb_substr(trim((string) $this->input->post('text')), 0, 500), (int) $this->admin['id']);
        $this->flash($ok ? 'success' : 'error', $msg);
        redirect(admin_url('job-cards/'.$id).'#photos');
    }

    /** GET: the estimate PDF as sent (kept in Cloud Storage). */
    public function estimate_pdf($id, $est_id)
    {
        $this->require_perm('bookings.view');
        $wo = $this->_wo_or_404($id);
        $est = $this->crm_work_order_model->find_estimate($est_id);
        if (!$est || (int) $est['work_order_id'] !== (int) $id || $est['pdf_object'] === '') {
            show_404();
        }
        $this->load->library('gcs_client');
        $bytes = $this->gcs_client->get($est['pdf_object']);
        if ($bytes === NULL) {
            show_404();
        }
        $this->output->set_header('Content-Type: application/pdf')
            ->set_header('Content-Disposition: inline; filename="'.$wo['ro_number'].'-estimate-'.(int) $est['number'].'.pdf"')
            ->set_header('Cache-Control: private, max-age=3600')->set_output($bytes);
    }

    /** POST: delete a work order (soft delete). Blocked while it has a live invoice. */
    public function delete($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $this->load->model('crm_billing_model');
        $inv = $this->crm_billing_model->for_work_order($id);
        if ($inv) {
            $this->flash('error', 'Cancel invoice '.$inv['invoice_number'].' first, then delete the work order.');
            redirect(admin_url('job-cards/'.$id));
        }
        $this->crm_work_order_model->soft_delete($id);
        $this->crm_work_order_model->log($id, (int) $this->admin['id'], 'deleted', 'Work order deleted (was '.$wo['status'].')');
        $this->audit->log('admin', $this->admin['id'], 'work_order.delete', 'work_order', (int) $id, array('ro' => $wo['ro_number']));
        $this->flash('success', $wo['ro_number'].' removed.');
        redirect(admin_url('job-cards'));
    }

    /** GET: work order PDF (?dl=1 to download). */
    public function pdf($id)
    {
        $this->require_perm('bookings.view');
        $wo = $this->_wo_or_404($id);
        $this->load->library('job_documents');
        $this->_pdf_out($this->job_documents->work_order_pdf($wo), $wo['ro_number'].'.pdf');
    }

    /** POST: send the work order PDF from the YMO WhatsApp number. */
    public function send_pdf($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $this->load->library('job_documents');
        list($ok, $msg) = $this->job_documents->send_work_order($wo, (int) $this->admin['id']);
        $this->flash($ok ? 'success' : 'error', $msg);
        redirect(admin_url('job-cards/'.(int) $id));
    }

    /** POST job-cards/{id}/customer-address — the customer's address (users.address). */
    public function customer_address($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $address = mb_substr(trim((string) $this->input->post('address')), 0, 255);
        $this->crm_work_order_model->set_customer_address((int) $wo['user_id'], $address);
        $this->crm_work_order_model->log($wo['id'], (int) $this->admin['id'], 'details', $address !== '' ? 'Customer address: '.$address : 'Customer address removed');
        $this->flash('success', 'Customer address saved.');
        redirect(admin_url('job-cards/'.(int) $id));
    }

    /** POST name, mobile, vehicle_number, make_id, variant: fix the customer and car, even after saving. */
    public function customer_car($id)
    {
        $this->require_perm('bookings.edit');
        $this->_post_only();
        $wo = $this->_wo_or_404($id);
        $in = array();
        foreach (array('name', 'mobile', 'vehicle_number', 'make_id', 'variant') as $k) {
            if ($this->input->post($k) !== NULL) { $in[$k] = $this->input->post($k); }
        }
        $res = $this->crm_work_order_model->update_customer_car((int) $wo['user_id'], (int) $wo['vehicle_id'], $in);
        if ($res['error']) {
            $this->flash('error', $res['error']);
        } elseif ($res['changes']) {
            $this->crm_work_order_model->log($wo['id'], (int) $this->admin['id'], 'details', 'Updated: '.implode(', ', $res['changes']));
            $this->audit->log('admin', $this->admin['id'], 'work_order.customer_car', 'work_order', (int) $wo['id'], array('changes' => $res['changes']));
            $this->flash('success', 'Saved.');
        } else {
            $this->flash('success', 'Nothing changed.');
        }
        redirect(admin_url('job-cards/'.(int) $id));
    }

    /** Printable job card (A4) for the workshop file / customer acknowledgement. */
    public function print_card($id)
    {
        $this->require_perm('bookings.view');
        $wo = $this->_wo_or_404($id);
        $this->load->view('admin/work_orders/print', array(
            'wo'        => $wo,
            'lines'     => $this->crm_work_order_model->lines($id),
            'techs'     => $this->crm_work_order_model->technicians($id),
            'workshops' => ymo_review_workshops(),
        ));
    }

    /** JSON for the line picker: ?q=&type=service|part */
    /**
     * GET job-cards/vehicle-search?q=2916 — cars whose registration number contains q
     * (spaces and dashes ignored), last-digits matches first. JSON list for the new work order screen.
     */
    public function vehicle_search()
    {
        $this->require_perm('bookings.edit');
        $q = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->input->get('q')));
        $out = array();
        if (strlen($q) >= 3) {
            $norm = "REPLACE(REPLACE(REPLACE(UPPER(v.vehicle_number), ' ', ''), '-', ''), '.', '')";
            $like = $this->db->escape_like_str($q);
            $rows = $this->db->select('v.id, v.user_id, v.vehicle_number, v.variant, m.name AS make_name, u.name AS owner_name, u.mobile AS owner_mobile', FALSE)
                ->from('vehicles v')
                ->join('users u', 'u.id = v.user_id')
                ->join('vehicle_makes m', 'm.id = v.make_id', 'left')
                ->where('v.deleted_at IS NULL', NULL, FALSE)
                ->where($norm." LIKE '%".$like."%' ESCAPE '!'", NULL, FALSE)
                ->order_by("(".$norm." LIKE '%".$like."' ESCAPE '!')", 'DESC', FALSE)
                ->order_by('v.id', 'DESC')
                ->limit(10)->get()->result_array();
            foreach ($rows as $r) {
                $open = $this->crm_work_order_model->find_open_for_vehicle((int) $r['id']);
                $specs = $this->crm_work_order_model->last_car_specs((int) $r['id']);
                $bk = $open ? NULL : $this->db->select('id, reference')->from('bookings')
                    ->where('vehicle_id', (int) $r['id'])->where_in('status', array('pending', 'confirmed'))
                    ->order_by('id', 'DESC')->limit(1)->get()->row_array();
                $out[] = array(
                    'vehicle_id' => (int) $r['id'],
                    'plate'      => strtoupper((string) $r['vehicle_number']),
                    'car'        => trim($r['make_name'].' '.$r['variant']),
                    'name'       => (string) $r['owner_name'],
                    'mobile'     => substr(preg_replace('/\D/', '', (string) $r['owner_mobile']), -10),
                    'fuel_type'    => $specs['fuel_type'],
                    'transmission' => $specs['transmission'],
                    'open_wo'    => $open ? array('ro' => $open['ro_number'], 'url' => admin_url('job-cards/'.(int) $open['id'])) : NULL,
                    'booking'    => $bk ? array('ref' => $bk['reference'], 'url' => admin_url('job-cards/new?booking_id='.(int) $bk['id'])) : NULL,
                );
            }
        }
        $this->output->set_content_type('application/json')->set_output(json_encode(array('q' => $q, 'results' => $out)));
    }

    public function catalog_search()
    {
        $this->require_perm('bookings.view');
        $type = $this->input->get('type') === 'part' ? 'part' : 'service';
        $res = $this->crm_catalog_model->page($type, (string) $this->input->get('q'), '', 60, 0);
        $out = array();
        foreach ($res['rows'] as $r) {
            $out[] = array(
                'id'            => (int) $r['id'],
                'name'          => $r['name'],
                'code'          => $r['code'],
                'category'      => (string) $r['category'],
                'description'   => (string) $r['description'],
                'rate'          => $r['rate'] === NULL ? NULL : (float) $r['rate'],
                'tax_pct'       => $r['tax_pct'] === NULL ? NULL : (float) $r['tax_pct'],
                'tax_inclusive' => (int) $r['tax_inclusive'],
            );
        }
        $this->output->set_content_type('application/json')->set_output(json_encode(array('items' => $out)));
    }

    // --- helpers -----------------------------------------------------------

    protected function _pdf_out($bytes, $name)
    {
        if ($bytes === NULL) {
            show_error('The PDF could not be made: '.$this->job_documents->last_error(), 500);
        }
        $this->output->set_header('Content-Type: application/pdf')
            ->set_header('Content-Disposition: '.($this->input->get('dl') ? 'attachment' : 'inline').'; filename="'.$name.'"')
            ->set_header('Cache-Control: private, no-store')->set_output($bytes);
    }

    protected function _estimates_for($id)
    {
        $this->load->model('crm_estimate_model');
        return $this->crm_estimate_model->ensure_schema() ? $this->crm_estimate_model->for_work_order($id) : array();
    }

    /** Status changes, oldest first, for the Status timeline. */
    protected function _status_log($id)
    {
        $out = array();
        foreach (array_reverse($this->crm_work_order_model->events($id, 300)) as $e) {
            if (in_array($e['type'], array('created', 'status', 'invoice', 'estimate', 'payment'), TRUE)) {
                $out[] = $e;
            }
        }
        return $out;
    }

    protected function _json(array $d)
    {
        $d['csrf'] = $this->security->get_csrf_hash();
        $this->output->set_content_type('application/json')->set_output(json_encode($d));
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

    protected function _int_or_null($k)
    {
        $v = trim((string) $this->input->post($k));
        return $v === '' ? NULL : max(0, (int) $v);
    }

    protected function _datetime_or_null($k)
    {
        $v = trim((string) $this->input->post($k));
        $ts = $v === '' ? FALSE : strtotime($v);
        return $ts ? date('Y-m-d H:i:00', $ts) : NULL;
    }

    /** Car makes for the "Customer & car" dialog. */
    protected function _makes()
    {
        $this->load->model('vehicle_model');
        return $this->vehicle_model->makes();
    }
}
