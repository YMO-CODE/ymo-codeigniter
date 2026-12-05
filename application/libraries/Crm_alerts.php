<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Phone alerts (the CRM app's web push) sent to the right person.
 *
 *   $this->load->library('crm_alerts');
 *   $this->crm_alerts->job($wo_id, '🚗 RO2247 ready', 'Marked ready by Sunil', 'ready');
 *
 * to() goes to the named people only; when none of them has alerts on, it goes to everyone
 * so the alert is not lost. Never throws: an alert must not break the action behind it.
 */
class Crm_alerts
{
    protected $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->model('ymochat_model');
    }

    /** @return int phones reached */
    public function to(array $admin_ids, $title, $body, $url, $tag, $skip_admin_id = NULL)
    {
        try {
            $ids = array_values(array_diff(array_unique(array_filter(array_map('intval', $admin_ids))), array((int) $skip_admin_id)));
            $n = $ids ? $this->CI->ymochat_model->push_to_admins($ids, $title, $body, $url, $tag) : 0;
            if ($n === 0) {
                $n = $this->CI->ymochat_model->push_alert($title, $body, $url, $tag, FALSE, $skip_admin_id);
            }
            return $n;
        } catch (Throwable $e) {
            log_message('error', '[crm_alerts] '.$tag.': '.$e->getMessage());
            return 0;
        }
    }

    /** To everyone with alerts on (except $skip_admin_id). */
    public function all($title, $body, $url, $tag, $skip_admin_id = NULL)
    {
        try {
            return $this->CI->ymochat_model->push_alert($title, $body, $url, $tag, FALSE, $skip_admin_id);
        } catch (Throwable $e) {
            log_message('error', '[crm_alerts] '.$tag.': '.$e->getMessage());
            return 0;
        }
    }

    /** To the work order's supervisor; the title gets the RO number and car. */
    public function job($wo_id, $what, $body, $tag, $skip_admin_id = NULL)
    {
        $this->CI->load->model('crm_work_order_model');
        $wo = $this->CI->crm_work_order_model->find((int) $wo_id);
        if (!$wo) {
            return 0;
        }
        return $this->to(array((int) $wo['advisor_id']), $what.' · '.$wo['ro_number'].($wo['vehicle_number'] ? ' · '.$wo['vehicle_number'] : ''),
            $body, admin_url('job-cards/'.(int) $wo['id']), 'wo-'.(int) $wo['id'].'-'.$tag, $skip_admin_id);
    }

    /** To the estimate's supervisor (else whoever made it). */
    public function estimate(array $es, $what, $body, $tag)
    {
        return $this->to(array((int) $es['advisor_id'] ?: (int) $es['created_by']), $what.' · '.$es['es_number'].' · '.$es['customer_name'],
            $body, admin_url('estimates/'.(int) $es['id']), 'es-'.(int) $es['id'].'-'.$tag);
    }
}
