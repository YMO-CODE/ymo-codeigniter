<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Campaigns extends Crm_Controller
{
    /** Max characters for the SMS text (one {#alphanumeric#} slot on the DLT template). */
    const SMS_VAR_MAX = 30;

    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('crm_campaign_model', 'crm_tag_model', 'admin_model', 'crm_wa_template_model'));
        $this->load->library(array('mailer', 'sms_gateway', 'audit', 'crm_messaging'));
    }

    public function index()
    {
        $this->require_perm('campaigns.view');
        $perPage = (int) $this->config->item('admin_per_page');
        $page    = max(1, (int) $this->input->get('page'));
        $offset  = ($page - 1) * $perPage;
        $result  = $this->crm_campaign_model->paginate($perPage, $offset);

        $this->render('admin/campaigns/index', array(
            'title'    => 'Campaigns',
            'rows'     => $result['rows'],
            'total'    => $result['total'],
            'page'     => $page,
            'pages'    => max(1, (int) ceil($result['total'] / $perPage)),
            'can_edit' => crm_can('campaigns.edit'),
            'can_send' => crm_can('campaigns.send'),
        ));
    }

    /** POST campaigns/{id}/test — send this campaign to the admin only; stays a draft. */
    public function send_test($id)
    {
        $this->require_perm('campaigns.edit');
        $camp = $this->crm_campaign_model->find($id);
        if (!$camp || $this->input->method() !== 'post') { show_404(); }

        $mobile = crm_mobile10((string) $this->input->post('test_mobile'));
        $email  = strtolower(trim((string) $this->input->post('test_email')));
        if ($mobile !== '' && !preg_match('/^[6-9]\d{9}$/', $mobile)) {
            $this->flash('error', 'Enter a valid 10-digit mobile number for the test.');
            redirect(admin_url('campaigns/'.$id));
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', 'Enter a valid email address for the test.');
            redirect(admin_url('campaigns/'.$id));
        }
        $this->session->set_userdata('campaign_test_mobile', $mobile);
        $this->session->set_userdata('campaign_test_email', $email);

        // Greet the test the way the customer with this number would be greeted ("Hi there" if unknown).
        $test_name = '';
        $this->load->model('crm_contact_model');
        $contact = $mobile !== '' ? $this->crm_contact_model->find_by_mobile($mobile) : NULL;
        if (!$contact && $email !== '') {
            $contact = $this->db->where('email', $email)->where('deleted_at IS NULL', NULL, FALSE)->get('crm_contacts')->row_array();
        }
        if ($contact) {
            $test_name = (string) $contact['name'];
        }
        if ($camp['channel'] === 'whatsapp') {
            $this->_assert_whatsapp_ready($camp);
        }
        $res = $this->crm_campaign_model->send_test($camp, $test_name, $mobile, $email, $this->mailer, $this->sms_gateway);
        $names = array('email' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp');
        $ok = $fail = array();
        foreach ($res as $ch => $r) {
            if ($r['ok']) { $ok[] = $names[$ch]; } else { $fail[] = $names[$ch].': '.$r['error']; }
        }
        $this->audit->log('admin', $this->admin['id'], 'crm.campaign.test', 'crm_campaign', (int) $id, $res);
        $to = trim(($mobile !== '' ? $mobile : '').($email !== '' ? ' / '.$email : ''), ' /');
        $this->flash($fail ? 'warning' : 'success',
            ($ok ? 'Test sent by '.implode(' and ', $ok).' to '.$to.'. ' : '')
            .($fail ? 'Failed: '.implode('; ', $fail).'. ' : '')
            .'The campaign is still a draft.');
        redirect(admin_url('campaigns/'.$id));
    }

    /** POST campaigns/{id}/duplicate — copy into a new draft and open it for editing. */
    public function duplicate($id)
    {
        $this->require_perm('campaigns.edit');
        $camp = $this->crm_campaign_model->find($id);
        if (!$camp || $this->input->method() !== 'post') { show_404(); }
        $new_id = $this->crm_campaign_model->duplicate($camp, $this->admin['id']);
        $this->audit->log('admin', $this->admin['id'], 'crm.campaign.duplicate', 'crm_campaign', $new_id, array('from' => (int) $id));
        $this->flash('success', 'Copied into a new draft. Rename it and adjust before sending.');
        redirect(admin_url('campaigns/'.$new_id.'/edit'));
    }

    /** POST campaigns/delete — delete the ticked campaigns from the list. */
    public function bulk_delete()
    {
        $this->require_perm('campaigns.edit');
        if ($this->input->method() !== 'post') {
            redirect(admin_url('campaigns'));
        }
        $res = $this->crm_campaign_model->delete_many((array) $this->input->post('ids'));
        foreach ($res['deleted'] as $c) {
            $this->audit->log('admin', $this->admin['id'], 'crm.campaign.delete', 'crm_campaign', (int) $c['id'],
                array('name' => $c['name'], 'status' => $c['status']));
        }
        $n = count($res['deleted']);
        $msg = $n ? 'Deleted '.$n.' campaign'.($n === 1 ? '' : 's').'.' : 'No campaigns deleted.';
        if ($res['skipped']) {
            $msg .= ' Skipped '.count($res['skipped']).' still sending ('.implode(', ', array_map(function ($c) { return $c['name']; }, $res['skipped'])).').';
        }
        $this->flash($n && !$res['skipped'] ? 'success' : 'warning', $msg);
        redirect(admin_url('campaigns'));
    }

    public function create()
    {
        $this->require_perm('campaigns.edit');
        if ($this->input->method() === 'post') {
            return $this->_save(NULL);
        }
        $this->_form(NULL);
    }

    public function edit($id)
    {
        $this->require_perm('campaigns.edit');
        $camp = $this->crm_campaign_model->find($id);
        if (!$camp) { show_404(); }
        if ($this->input->method() === 'post') {
            return $this->_save($id);
        }
        $this->_form($camp);
    }

    public function view($id)
    {
        $this->require_perm('campaigns.view');
        $camp = $this->crm_campaign_model->find($id);
        if (!$camp) { show_404(); }

        $wa_tpl = ($camp['channel'] === 'whatsapp' && !empty($camp['wa_template_id']))
            ? $this->crm_wa_template_model->find($camp['wa_template_id'])
            : NULL;

        $groups = Crm_campaign_model::outcome_groups();
        $show = (string) $this->input->get('show');
        $show = isset($groups[$show]) ? $show : '';
        $out = $this->crm_campaign_model->recipients_by_outcome($id, $show);
        $per = 50;
        $page = max(1, (int) $this->input->get('page'));
        $seg = json_decode($camp['segment_json'] ?: '{}', TRUE) ?: array();
        $retry_of = (($seg['type'] ?? '') === 'campaign_retry') ? $this->crm_campaign_model->find((int) ($seg['campaign_id'] ?? 0)) : NULL;
        $audience_now = in_array($camp['status'], array('draft', 'scheduled'), TRUE)
            ? count($this->crm_campaign_model->build_recipients_from_segment($seg, $camp['channel'])) : NULL;

        $this->render('admin/campaigns/view', array(
            'groups'      => $groups,
            'show'        => $show,
            'counts'      => $out['counts'],
            'recipients'  => array_slice($out['rows'], ($page - 1) * $per, $per),
            'r_total'     => count($out['rows']),
            'r_page'      => $page,
            'r_pages'     => max(1, (int) ceil(count($out['rows']) / $per)),
            'first_sent'  => $this->crm_campaign_model->first_sent_at($id),
            'retry_of'    => $retry_of,
            'audience_label' => $this->crm_campaign_model->segment_label($seg),
            'audience_now'   => $audience_now,
            'retry_first_sent' => $retry_of ? $this->crm_campaign_model->first_sent_at($retry_of['id']) : NULL,
            'title'  => $camp['name'],
            'camp'   => $camp,
            'stats'  => $this->crm_campaign_model->recipient_stats($id),
            'delivery' => $camp['channel'] === 'whatsapp' ? $this->crm_campaign_model->delivery_stats($id) : NULL,
            'wa_tpl' => $wa_tpl,
            'wa_cfg' => $this->crm_campaign_model->wa_config($camp),
            'can_send' => crm_can('campaigns.send'),
            'can_edit' => crm_can('campaigns.edit'),
            'test_mobile' => (string) $this->session->userdata('campaign_test_mobile'),
            'test_email'  => (string) ($this->session->userdata('campaign_test_email') ?: ($this->admin['email'] ?? '')),
        ));
    }

    /** POST campaigns/{id}/retry — draft that re-sends to the "Can retry later" people only. */
    public function retry($id)
    {
        $this->require_perm('campaigns.edit');
        $camp = $this->crm_campaign_model->find($id);
        if (!$camp) { show_404(); }
        $n = $this->crm_campaign_model->recipients_by_outcome($id, 'retry');
        if (!$n['counts']['retry']) {
            $this->flash('info', 'Nobody in this campaign is waiting for a retry.');
            redirect(admin_url('campaigns/'.$id));
        }
        $new_id = $this->crm_campaign_model->create_retry($camp, $this->admin['id']);
        $this->audit->log('admin', $this->admin['id'], 'crm.campaign.retry', 'crm_campaign', (int) $new_id, array('from' => (int) $id));
        $this->flash('success', 'Retry draft created for '.$n['counts']['retry'].' people. Schedule it for about a week after the first send, or send it now.');
        redirect(admin_url('campaigns/'.$new_id));
    }

    /** POST campaigns/{id}/no-whatsapp — tag "Not on WhatsApp" recipients so future WhatsApp campaigns skip them. */
    public function no_whatsapp($id)
    {
        $this->require_perm('campaigns.edit');
        $camp = $this->crm_campaign_model->find($id);
        if (!$camp) { show_404(); }
        $n = $this->crm_campaign_model->tag_no_whatsapp_for_campaign($id);
        $this->audit->log('admin', $this->admin['id'], 'crm.campaign.no_whatsapp', 'crm_campaign', (int) $id, array('tagged' => $n));
        $this->flash('success', $n
            ? 'Tagged '.$n.' customer'.($n === 1 ? '' : 's').' "'.Crm_campaign_model::NO_WA_TAG.'". Future WhatsApp campaigns skip them.'
            : 'None of these numbers are saved as customers, so nothing was tagged.');
        redirect(admin_url('campaigns/'.$id.'?show=no_whatsapp'));
    }

    /** GET campaigns/{id}/export?show=group — CSV of recipients and their outcome. */
    public function export($id)
    {
        $this->require_perm('campaigns.view');
        $camp = $this->crm_campaign_model->find($id);
        if (!$camp) { show_404(); }
        $groups = Crm_campaign_model::outcome_groups();
        $show = (string) $this->input->get('show');
        $show = isset($groups[$show]) ? $show : '';
        $out = $this->crm_campaign_model->recipients_by_outcome($id, $show);
        $name = preg_replace('/[^a-z0-9]+/i', '-', $camp['name']).($show ? '-'.$show : '').'.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.trim($name, '-').'"');
        $fh = fopen('php://output', 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array('Name', 'Mobile', 'Email', 'Outcome', 'Reason', 'Sent at', 'Delivered at', 'Read at'));
        foreach ($out['rows'] as $r) {
            fputcsv($fh, array($r['name'], $r['mobile'], $r['email'], $groups[$r['outcome']]['label'], $r['reason'],
                $r['sent_at'], $r['delivered_at'] ?? '', $r['read_at'] ?? ''));
        }
        fclose($fh);
        exit;
    }

    public function send($id)
    {
        $this->require_perm('campaigns.send');
        $camp = $this->crm_campaign_model->find($id);
        if (!$camp) { show_404(); }

        if (!in_array($camp['status'], array('draft', 'scheduled'), TRUE)) {
            $this->flash('error', 'Campaign cannot be sent in its current state.');
            redirect(admin_url('campaigns/'.$id));
        }
        $this->_assert_whatsapp_ready($camp);

        // A scheduled campaign already has its recipient list; don't add it twice.
        if (!$this->crm_campaign_model->has_recipients($id)) {
            $segment = json_decode($camp['segment_json'] ?: '{}', TRUE) ?: array();
            $recipients = $this->crm_campaign_model->build_recipients_from_segment($segment, $camp['channel']);
            if (empty($recipients)) {
                $this->flash('error', 'No recipients match this segment.');
                redirect(admin_url('campaigns/'.$id));
            }
            $this->crm_campaign_model->add_recipients($id, $recipients);
        }
        $this->crm_campaign_model->update($id, array('status' => 'scheduled', 'scheduled_at' => date('Y-m-d H:i:s')));
        $this->crm_campaign_model->process_send_batch($id, $this->mailer, $this->sms_gateway);
        $this->flash('success', 'Campaign dispatch started. The first batch went out now; the cron job sends the rest.');
        redirect(admin_url('campaigns/'.$id));
    }

    public function schedule($id)
    {
        $this->require_perm('campaigns.send');
        $camp = $this->crm_campaign_model->find($id);
        if (!$camp) { show_404(); }

        if (!in_array($camp['status'], array('draft', 'scheduled'), TRUE)) {
            $this->flash('error', 'Campaign cannot be scheduled in its current state.');
            redirect(admin_url('campaigns/'.$id));
        }

        $at = $this->input->post('scheduled_at');
        if (!$at || strtotime($at) === FALSE) {
            $this->flash('error', 'Pick a schedule date/time.');
            redirect(admin_url('campaigns/'.$id));
        }
        $this->_assert_whatsapp_ready($camp);

        if (!$this->crm_campaign_model->has_recipients($id)) {
            $segment = json_decode($camp['segment_json'] ?: '{}', TRUE) ?: array();
            $recipients = $this->crm_campaign_model->build_recipients_from_segment($segment, $camp['channel']);
            if (empty($recipients)) {
                $this->flash('error', 'No recipients match this segment.');
                redirect(admin_url('campaigns/'.$id));
            }
            $this->crm_campaign_model->add_recipients($id, $recipients);
        }
        $this->crm_campaign_model->update($id, array(
            'status'       => 'scheduled',
            'scheduled_at' => date('Y-m-d H:i:s', strtotime($at)),
        ));
        $this->flash('success', 'Campaign scheduled.');
        redirect(admin_url('campaigns/'.$id));
    }

    /** Stop before touching recipients if a WhatsApp campaign can't actually send. */
    protected function _assert_whatsapp_ready(array $camp)
    {
        if ($camp['channel'] !== 'whatsapp') {
            return;
        }
        $tpl = !empty($camp['wa_template_id']) ? $this->crm_wa_template_model->find($camp['wa_template_id']) : NULL;
        $error = NULL;
        if (!$this->crm_messaging->can_send_whatsapp()) {
            $error = 'WhatsApp Cloud API is not configured yet (CRM_WHATSAPP_ACCESS_TOKEN / CRM_WHATSAPP_PHONE_NUMBER_ID).';
        } elseif (!$tpl) {
            $error = 'Pick an approved WhatsApp template for this campaign.';
        } elseif ($tpl['status'] !== 'APPROVED') {
            $error = 'WhatsApp template "'.$tpl['name'].'" is '.strtolower($tpl['status']).' - sync templates or pick another.';
        } elseif (in_array($tpl['header_type'], array('image', 'document', 'video'), TRUE)) {
            $cfg = $this->crm_campaign_model->wa_config($camp);
            if (empty($cfg['header_media_ok']) && $cfg['header_link'] === '') {
                $error = ($cfg['header_media_id'] !== ''
                    ? 'The header '.$tpl['header_type'].' uploaded on '.date('j M', strtotime($cfg['header_media_at'])).' has expired on WhatsApp (30 days)'
                    : 'Template "'.$tpl['name'].'" starts with an '.$tpl['header_type'].' and none is added yet')
                    .' - edit the campaign and upload the '.$tpl['header_type'].' (or give a public https link).';
            }
        }
        if ($error) {
            $this->flash('error', $error);
            redirect(admin_url('campaigns/'.$camp['id']));
        }
    }

    protected function _form($camp)
    {
        $this->_auto_sync_templates();
        $this->render('admin/campaigns/form', array(
            'title' => $camp ? 'Edit campaign' : 'New campaign',
            'camp'  => $camp,
            'tags'  => $this->crm_tag_model->all(),
            'wa_templates' => $this->crm_wa_template_model->approved_for_campaigns(),
            'wa_ready'     => $this->crm_messaging->can_send_whatsapp(),
            'wa_cfg'       => $camp ? $this->crm_campaign_model->wa_config($camp) : array('params' => array(), 'header_link' => ''),
        ));
    }

    /** Pull approved templates from Meta at most every 10 minutes, so nobody has to press Sync. */
    protected function _auto_sync_templates()
    {
        if (!$this->crm_wa_template_model->table_ready() || !$this->crm_messaging->can_send_whatsapp()) {
            return;
        }
        $last = (int) $this->session->userdata('wa_tpl_autosync_at');
        if ($last > time() - 600) {
            return;
        }
        $this->session->set_userdata('wa_tpl_autosync_at', time());
        $remote = $this->crm_messaging->fetch_whatsapp_templates();
        if ($remote !== NULL) {
            $this->crm_wa_template_model->sync_from_meta($remote);
        } else {
            log_message('error', '[wa] template auto-sync failed: '.$this->crm_messaging->last_error());
        }
    }

    protected function _save($id)
    {
        $this->form_validation->set_rules('name', 'Name', 'trim|required|max_length[160]');
        $channel = (string) $this->input->post('channel');
        $this->form_validation->set_rules('channel', 'Channel', 'required|in_list[email,sms,both,whatsapp]');
        if ($channel === 'whatsapp') {
            $this->form_validation->set_rules('wa_template_id', 'WhatsApp template', 'required|is_natural_no_zero');
            $this->form_validation->set_rules('wa_header_link', 'Header media link', 'trim|max_length[500]|regex_match[/^(https:\/\/\S+)?$/]');
            $this->form_validation->set_rules('body', 'Internal note', 'trim');
        } elseif ($channel === 'sms') {
            // The SMS text fills one slot of the registered DLT template, which allows 30 characters.
            $this->form_validation->set_rules('body', 'SMS text', 'trim|required|min_length[5]|max_length['.self::SMS_VAR_MAX.']');
        } else {
            $this->form_validation->set_rules('body', 'Message', 'trim|required|min_length[5]');
        }
        if (!$this->form_validation->run()) {
            $this->_form($id ? $this->crm_campaign_model->find($id) : NULL);
            return;
        }

        $wa_template_id = NULL;
        $wa_params_json = NULL;
        $body = (string) $this->input->post('body');
        if ($channel === 'whatsapp') {
            $tpl = $this->crm_wa_template_model->find((int) $this->input->post('wa_template_id'));
            if (!$tpl || $tpl['status'] !== 'APPROVED') {
                $this->flash('error', 'Pick an approved WhatsApp template.');
                $this->_form($id ? $this->crm_campaign_model->find($id) : NULL);
                return;
            }
            $params = array();
            foreach ((array) $this->input->post('wa_params') as $i => $p) {
                if ($i >= (int) $tpl['param_count']) {
                    break;
                }
                $params[] = trim((string) $p);
            }
            $wa_template_id = (int) $tpl['id'];
            $wa = array(
                'params'      => $params,
                'header_link' => trim((string) $this->input->post('wa_header_link')),
            );
            // Keep an image uploaded earlier unless a new one is chosen.
            $old_cfg = $id && ($old_camp = $this->crm_campaign_model->find($id)) ? $this->crm_campaign_model->wa_config($old_camp) : NULL;
            if ($old_cfg && $old_cfg['header_media_id'] !== '' && !$this->input->post('wa_header_remove')) {
                $wa['header_media_id']   = $old_cfg['header_media_id'];
                $wa['header_media_name'] = $old_cfg['header_media_name'];
                $wa['header_media_at']   = $old_cfg['header_media_at'];
            }
            if (!empty($_FILES['wa_header_file']['tmp_name']) && is_uploaded_file($_FILES['wa_header_file']['tmp_name'])) {
                $f = $_FILES['wa_header_file'];
                $mime = function_exists('mime_content_type') ? (string) mime_content_type($f['tmp_name']) : (string) $f['type'];
                if (!in_array($mime, array('image/jpeg', 'image/png'), TRUE) || (int) $f['size'] > 5 * 1024 * 1024) {
                    $this->flash('error', 'The header image must be a JPG or PNG under 5 MB.');
                    $this->_form($id ? $this->crm_campaign_model->find($id) : NULL);
                    return;
                }
                $media_id = $this->crm_messaging->upload_whatsapp_media($f['tmp_name'], $mime);
                if (!$media_id) {
                    $this->flash('error', 'Could not upload the image to WhatsApp: '.$this->crm_messaging->last_error());
                    $this->_form($id ? $this->crm_campaign_model->find($id) : NULL);
                    return;
                }
                $wa['header_media_id']   = $media_id;
                $wa['header_media_name'] = basename((string) $f['name']);
                $wa['header_media_at']   = date('Y-m-d H:i:s');
            }
            $wa_params_json = json_encode($wa);
            if (trim($body) === '') {
                $body = (string) $tpl['body_text'];
            }
        }

        $segment_type = $this->input->post('segment_type') ?: 'all_contacts';
        $segment = array('type' => $segment_type);
        if ($segment_type === 'tag') {
            $segment['tag_id'] = (int) $this->input->post('tag_id');
        } elseif ($segment_type === 'service_gap') {
            $segment['months'] = max(1, min(60, (int) $this->input->post('gap_months') ?: 8));
        }
        // A retry draft keeps its fixed audience whatever the form says.
        if ($id && ($old = $this->crm_campaign_model->find($id))) {
            $old_seg = json_decode($old['segment_json'] ?: '{}', TRUE) ?: array();
            if (($old_seg['type'] ?? '') === 'campaign_retry') {
                $segment = $old_seg;
            }
        }

        $payload = array(
            'name'         => $this->input->post('name'),
            'channel'      => $channel,
            'subject'      => $this->input->post('subject') ?: NULL,
            'body'         => $body,
            'segment_json' => json_encode($segment),
        );
        if ($this->db->field_exists('wa_template_id', 'crm_campaigns')) {
            $payload['wa_template_id'] = $wa_template_id;
            $payload['wa_params_json'] = $wa_params_json;
        }

        if ($id) {
            $this->crm_campaign_model->update($id, $payload);
        } else {
            $payload['status']     = 'draft';
            $payload['created_by'] = $this->admin['id'];
            $id = $this->crm_campaign_model->create($payload);
            $this->audit->log('admin', $this->admin['id'], 'crm.campaign.create', 'crm_campaign', $id, array());
        }

        $this->flash('success', 'Campaign saved.');
        redirect(admin_url('campaigns/'.$id));
    }
}
