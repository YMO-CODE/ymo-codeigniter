<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * CLI-only worker. Designed to be invoked from the server cron daily:
 *
 *   0 7 * * * cd /var/www/ymo-codeigniter && \
 *       /usr/bin/php public/index.php cli/cron run >> storage/logs/cron.log 2>&1
 *
 * Sub-commands:
 *   run             — booking reminders + CRM tasks + CRM campaigns + OTP purge
 *   purge_otp       — delete expired OTP rows
 *   crm             — CRM-only (campaigns, lead stages)
 *   digest          — one summary email per admin (run at midnight IST)
 */
class Cron extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->input->is_cli_request()) {
            show_error('CLI only', 403);
        }
        ymo_load_db_settings();
        $this->load->model(array('reminder_model', 'otp_model'));
        $this->load->library(array('sms_gateway', 'mailer', 'customer_notifier'));
        $this->load->helper('marketing');
    }

    public function run()
    {
        $started = microtime(TRUE);
        $sent = 0; $failed = 0;
        $chunk = (int) $this->config->item('cron_chunk_size');

        $due = $this->reminder_model->due_next_service($chunk);
        foreach ($due as $r) {
            try {
                $sms_ok = TRUE; $mail_ok = TRUE;
                if (in_array($r['channel'], array('sms', 'both'))) {
                    $sms_ok = $this->customer_notifier->notify($r['user_mobile'], 'service_reminder', array(
                        'name'    => strtok($r['user_name'], ' '),
                        'vehicle' => $r['vehicle_number'],
                    ), array('context' => 'cron.service_reminder', 'booking_id' => (int) ($r['booking_id'] ?? 0)));
                }
                if (in_array($r['channel'], array('email', 'both'))) {
                    $mail_ok = $this->mailer->send_view(
                        $r['user_email'],
                        'Time for your next car service',
                        'emails/service_reminder',
                        array('reminder' => $r)
                    );
                }

                if ($sms_ok || $mail_ok) {
                    $this->reminder_model->mark_sent($r['id']);
                    $sent++;
                } else {
                    $err = 'msg='.($this->customer_notifier->last_error() ?: 'fail').' mail='.($this->mailer->last_error() ?: 'fail');
                    $this->reminder_model->mark_failed($r['id'], $err);
                    $failed++;
                }
            } catch (Exception $e) {
                $this->reminder_model->mark_failed($r['id'], $e->getMessage());
                $failed++;
            }
        }

        $review_due = $this->reminder_model->due_review($chunk);
        $this->load->library('review_service');
        $this->load->model('booking_model');
        foreach ($review_due as $r) {
            try {
                $booking = $this->booking_model->find_detailed((int) $r['booking_id']);
                if (!$booking) {
                    $this->reminder_model->mark_failed($r['id'], 'booking missing');
                    continue;
                }
                $res = $this->review_service->ask_for_booking($booking, '', array('source' => 'cron'));
                if ($res['ok'] || strpos($res['message'], 'already') !== FALSE || strpos($res['message'], 'Already') !== FALSE) {
                    $this->reminder_model->mark_sent($r['id']);
                    $sent++;
                } else {
                    $this->reminder_model->mark_failed($r['id'], mb_substr($res['message'], 0, 250));
                    $failed++;
                }
            } catch (Exception $e) {
                $this->reminder_model->mark_failed($r['id'], $e->getMessage());
                $failed++;
            }
        }

        $this->otp_model->purge_expired();
        $crm = $this->_run_crm_jobs();
        $rev = $this->_run_reviews();
        $this->_push_morning();

        $secs = round(microtime(TRUE) - $started, 2);
        $this->_log("cron.run sent=$sent failed=$failed service=".count($due)." review=".count($review_due)
            ." crm_tasks={$crm['tasks']} crm_camps={$crm['campaigns']} google_reviews=".$rev." in {$secs}s");
    }

    /** Daily Google review check on its own: php public/index.php cli/cron reviews */
    /**
     * Every 5 minutes: resend invoice / estimate / work order PDFs that WhatsApp refused with a
     * speed limit (Crm_doc_send_model). Customer copy only; the office copy is not repeated.
     */
    public function docs()
    {
        // Later leads whose callback date has come go back to Open.
        if ($this->db->table_exists('crm_leads')) {
            $this->load->model('crm_lead_model');
            if (($woken = $this->crm_lead_model->wake_later_leads()) > 0) {
                $this->_log('cron.docs later leads back in Open='.$woken);
            }
        }
        $this->load->model(array('crm_doc_send_model', 'crm_work_order_model', 'crm_estimate_model', 'crm_billing_model'));
        $this->load->library(array('job_documents', 'job_invoice_service'));
        $done = 0; $ok_n = 0;
        foreach ($this->crm_doc_send_model->claim_due(10) as $r) {
            $done++;
            $opts = array('retry_row' => (int) $r['id']);
            $admin = (int) $r['admin_id'];
            $res = NULL;
            if ($r['doc_type'] === 'invoice') {
                $doc = $this->crm_billing_model->find((int) $r['doc_id']);
                if ($doc && $doc['status'] !== 'cancelled') {
                    $res = $this->job_invoice_service->send_whatsapp($doc, $r['kind'] === 'reminder' ? 'reminder' : 'invoice', $admin, $opts);
                }
            } elseif ($r['doc_type'] === 'work_order') {
                $doc = $this->crm_work_order_model->find((int) $r['doc_id']);
                if ($doc) {
                    $res = $this->job_documents->send_work_order($doc, $admin, $opts);
                }
            } elseif ($r['doc_type'] === 'estimate') {
                $doc = $this->crm_estimate_model->find((int) $r['doc_id']);
                if ($doc) {
                    $res = $this->job_documents->send_estimate($doc, $admin, $opts);
                }
            }
            if ($res === NULL) {
                $this->crm_doc_send_model->give_up((int) $r['id'], 'The document was deleted or cancelled, so it was not resent.');
                continue;
            }
            if ($res[0]) {
                $ok_n++;
            }
            $this->_log('cron.docs resend '.$r['doc_type'].' #'.$r['doc_id'].' attempt '.$r['attempts'].': '.($res[0] ? 'accepted' : 'failed - '.$res[1]));
        }
        if ($done) {
            $this->_log('cron.docs resent='.$done.' accepted='.$ok_n);
        }
    }

    public function reviews()
    {
        $this->_log('cron.reviews '.$this->_run_reviews());
    }

    protected function _run_reviews()
    {
        try {
            $this->load->library('review_service');
            $s = $this->review_service->daily_check();
            $out = sprintf('new=%d replied=%d alerted=%d failed=%d%s', $s['new'], $s['replied'], $s['alerted'], $s['failed'],
                $s['errors'] ? ' errors='.implode(' | ', $s['errors']) : '');
            $this->load->library('gbp_post_service');
            $p = $this->gbp_post_service->publish_due();
            return $out.sprintf(' posts_live=%d posts_failed=%d', $p['published'], $p['failed']);
        } catch (Exception $e) {
            return 'error='.$e->getMessage();
        }
    }

    public function crm()
    {
        $crm = $this->_run_crm_jobs();
        $this->_log('cron.crm tasks='.$crm['tasks'].' campaigns='.$crm['campaigns']);
    }

    protected function _run_crm_jobs()
    {
        $out = array('tasks' => 0, 'campaigns' => 0);
        if (!$this->db->table_exists('crm_tasks')) {
            return $out;
        }

        // No email per follow-up any more: everyone gets one summary at midnight (cli/cron digest).
        $this->load->model(array('crm_task_model', 'crm_campaign_model'));

        $camps = $this->crm_campaign_model->due_scheduled(10);
        foreach ($camps as $c) {
            if ($c['status'] === 'scheduled') {
                $stats = $this->crm_campaign_model->recipient_stats($c['id']);
                if (array_sum($stats) === 0) {
                    $segment = json_decode($c['segment_json'] ?: '{}', TRUE) ?: array();
                    $recipients = $this->crm_campaign_model->build_recipients_from_segment($segment, $c['channel']);
                    if ($recipients) {
                        $this->crm_campaign_model->add_recipients($c['id'], $recipients);
                    }
                }
            }
            do {
                $n = $this->crm_campaign_model->process_send_batch($c['id'], $this->mailer, $this->sms_gateway);
                $out['campaigns'] += $n;
                $remaining = $this->crm_campaign_model->pending_recipients($c['id'], 1);
            } while ($n > 0 && !empty($remaining) && !$this->crm_campaign_model->rate_limited);
        }

        if ($this->db->table_exists('crm_leads') && $this->db->field_exists('next_follow_up_at', 'crm_leads')) {
            $this->load->model('crm_lead_model');
            $out['lead_stages'] = $this->crm_lead_model->recalculate_open_stages();
            $out['later_woken'] = $this->crm_lead_model->wake_later_leads();
        }

        return $out;
    }

    /**
     * Midnight summary: ONE email to the contact-us inbox (config crm_digest_to) with
     * everyone's overdue and today's follow-ups (each marked with who it is assigned to),
     * plus new leads, unread WhatsApp and pending bookings.
     */
    public function digest()
    {
        if (!$this->db->table_exists('crm_tasks')) {
            return;
        }
        $today = date('Y-m-d 00:00:00');
        $tomorrow = date('Y-m-d 00:00:00', strtotime('tomorrow'));
        $team = array(
            'new_leads' => $this->db->where('created_at >=', date('Y-m-d H:i:s', time() - 86400))
                ->where('deleted_at IS NULL', NULL, FALSE)->count_all_results('crm_leads'),
            'pending_bookings' => $this->db->table_exists('bookings')
                ? $this->db->where('status', 'pending')->count_all_results('bookings') : 0,
            'unread' => 0,
        );
        if ($this->db->table_exists('crm_wa_messages')) {
            $this->load->model('crm_wa_message_model');
            $team['unread'] = (int) $this->crm_wa_message_model->unread_count();
        }

        $to = trim((string) $this->config->item('crm_digest_to'));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->_log('cron.digest skipped: no crm_digest_to address');
            return;
        }
        $tasks = $this->db->select('t.id, t.title, t.due_at, t.notes, t.priority, t.lead_id, l.mobile, a.name AS assignee', FALSE)
            ->from('crm_tasks t')->join('crm_leads l', 'l.id = t.lead_id', 'left')
            ->join('admin_users a', 'a.id = t.assignee_admin_id', 'left')
            ->where('t.status', 'pending')->where('t.due_at <', $tomorrow)
            ->order_by('t.priority', 'DESC')->order_by('t.due_at', 'ASC')->limit(300)->get()->result_array();
        $overdue = array_values(array_filter($tasks, function ($t) use ($today) { return $t['due_at'] < $today; }));
        $due_today = array_values(array_filter($tasks, function ($t) use ($today) { return $t['due_at'] >= $today; }));
        if (!$tasks && !$team['new_leads'] && !$team['unread'] && !$team['pending_bookings']) {
            $this->_log('cron.digest sent=0 (nothing to report)');
            return;
        }
        $subject = 'Today in the CRM: '.count($due_today).' call'.(count($due_today) === 1 ? '' : 's')
            .($overdue ? ', '.count($overdue).' overdue' : '').' · '.date('d M');
        $ok = $this->mailer->send_view($to, $subject, 'emails/crm_digest', array(
            'admin' => array('name' => 'team'), 'overdue' => $overdue, 'due_today' => $due_today, 'team' => $team,
            'subject' => $subject, 'all_team' => TRUE,
        ));
        $this->_log('cron.digest to='.$to.' sent='.($ok ? 1 : 0));
    }

    /**
     * 7 AM phone alert to each person: their calls due today and overdue, plus team counts
     * (new leads nobody owns, cars ready for delivery). Run alone: php public/index.php cli/cron morning
     */
    public function morning()
    {
        $this->_push_morning();
    }

    protected function _push_morning()
    {
        try {
            if (!$this->db->table_exists('ymochat_push_subs')) {
                return;
            }
            $today = date('Y-m-d 00:00:00');
            $tomorrow = date('Y-m-d 00:00:00', strtotime('tomorrow'));
            $team = array();
            if ($this->db->table_exists('crm_leads')) {
                $n = $this->db->where('assigned_to IS NULL', NULL, FALSE)->where('status', 'open')->where('deleted_at IS NULL', NULL, FALSE)
                    ->where('created_at >', date('Y-m-d H:i:s', time() - 14 * 86400))->count_all_results('crm_leads');
                if ($n) { $team[] = $n.' new lead'.($n > 1 ? 's' : '').' not assigned'; }
            }
            if ($this->db->table_exists('crm_work_orders')) {
                $n = $this->db->where('status', 'ready')->where('deleted_at IS NULL', NULL, FALSE)->count_all_results('crm_work_orders');
                if ($n) { $team[] = $n.' car'.($n > 1 ? 's' : '').' ready for delivery'; }
                $n = $this->db->where_in('status', array('in_progress', 'on_hold'))->where('deleted_at IS NULL', NULL, FALSE)
                    ->where('expected_delivery_at <', $today)->count_all_results('crm_work_orders');
                if ($n) { $team[] = $n.' job'.($n > 1 ? 's' : '').' past the promised delivery'; }
            }
            $people = $this->db->select('DISTINCT s.admin_id', FALSE)->from('ymochat_push_subs s')
                ->join('admin_users a', 'a.id = s.admin_id')->where('a.is_active', 1)->get()->result_array();
            $this->load->model('ymochat_model');
            $sent = 0;
            foreach ($people as $p) {
                $aid = (int) $p['admin_id'];
                $mine = array();
                if ($this->db->table_exists('crm_tasks')) {
                    $over = $this->db->where('assignee_admin_id', $aid)->where('status', 'pending')->where('due_at <', $today)->count_all_results('crm_tasks');
                    $due = $this->db->where('assignee_admin_id', $aid)->where('status', 'pending')->where('due_at >=', $today)->where('due_at <', $tomorrow)->count_all_results('crm_tasks');
                    if ($due) { $mine[] = $due.' call'.($due > 1 ? 's' : '').' today'; }
                    if ($over) { $mine[] = $over.' overdue'; }
                }
                if (!$mine && !$team) {
                    continue;
                }
                $sent += $this->ymochat_model->push_to_admins(array($aid), '☀️ Today: '.($mine ? implode(', ', $mine) : 'no calls due'),
                    $team ? implode(' · ', $team) : 'Open the CRM for details.', admin_url($mine ? 'tasks' : 'leads'), 'morning-'.date('Ymd'));
            }
            $this->_log('cron.morning push sent='.$sent);
        } catch (Throwable $e) {
            $this->_log('cron.morning push failed: '.$e->getMessage());
        }
    }

    public function purge_otp()
    {
        $this->otp_model->purge_expired();
        $this->_log('cron.purge_otp ok');
    }

    protected function _log($msg)
    {
        $line = '['.date('Y-m-d H:i:s').'] '.$msg.PHP_EOL;
        fwrite(STDOUT, $line);
        @file_put_contents(FCPATH.'../storage/logs/cron.log', $line, FILE_APPEND);
        log_message('info', '[cron] '.$msg);
    }
}
