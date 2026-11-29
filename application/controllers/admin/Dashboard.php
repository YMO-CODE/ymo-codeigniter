<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Dashboard extends Admin_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('booking_model', 'reminder_model', 'user_model', 'crm_report_model'));
    }

    public function index()
    {
        if ($this->db->table_exists('crm_permissions') && function_exists('crm_can')) {
            if (!crm_can('dashboard.view')) {
                if (crm_can('bookings.view')) {
                    redirect(admin_url('work-orders'));
                }
                show_error('You do not have permission to access this area.', 403, 'Forbidden');
            }
        }

        $who      = $this->input->get('who') === 'all' ? 'all' : 'me';
        $admin_id = $who === 'me' && isset($this->admin['id']) ? (int) $this->admin['id'] : NULL;

        $summary = $this->booking_model->counts_summary();
        $summary['reminders_week'] = $this->reminder_model->due_this_week_count();
        $summary['board']          = $this->booking_model->work_board();
        $summary['crm']            = $this->crm_report_model->dashboard_snapshot($admin_id);

        $can_wa = function_exists('crm_can') && (crm_can('campaigns.view') || crm_can('settings.manage'));
        $wa_balance = NULL;
        if ($can_wa) {
            $this->load->library('crm_wa_balance');
            $wa_balance = $this->crm_wa_balance->summary();
        }

        // Role-aware blocks: workshop (bookings / work orders / money), sales (leads, calls), marketing.
        $can = function ($p) { return !function_exists('crm_can') || crm_can($p); };
        $workshop = NULL;
        if ($can('bookings.view')) {
            $this->load->model('crm_work_order_model');
            if ($this->crm_work_order_model->ensure_schema()) {
                $workshop = array(
                    'counts' => $this->crm_work_order_model->counts(),
                    'money'  => $this->crm_work_order_model->money_snapshot(),
                    'today'  => $this->db->where('DATE(created_at)', date('Y-m-d'))->where('deleted_at IS NULL', NULL, FALSE)->count_all_results('crm_work_orders'),
                    'due'    => $this->db->where('expected_delivery_at <', date('Y-m-d H:i:s'))->where_not_in('status', array('delivered', 'returned'))->where('deleted_at IS NULL', NULL, FALSE)->count_all_results('crm_work_orders'),
                );
            }
        }

        $this->render('admin/dashboard', array(
            'wa_balance'     => $wa_balance,
            'workshop'       => $workshop,
            'show_sales'     => function_exists('crm_can') && (crm_can('leads.view') || crm_can('tasks.view')),
            'show_marketing' => function_exists('crm_can') && (crm_can('campaigns.view') || crm_can('settings.manage')),
            'can'            => $can,
            'title'    => 'Home',
            'summary'  => $summary,
            'who'      => $who,
            'can_book' => !function_exists('crm_can') || crm_can('bookings.edit'),
            'can_task' => function_exists('crm_can') && crm_can('tasks.edit'),
        ));
    }
}
