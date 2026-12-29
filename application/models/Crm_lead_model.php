<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Crm_lead_model extends CI_Model
{
    /** TRUE when the last ingest() added to an open lead instead of creating one. */
    public $last_ingest_merged = FALSE;

    /** Set by ingest_chat_message() so a merge doesn't repeat the chat text. */
    protected $_ingest_from_chat = FALSE;

    /** FALSE to add leads without a phone alert (bulk imports, tests). */
    public $push_new_leads = TRUE;

    const TABLE = 'crm_leads';

    public function pipeline_stages()
    {
        return array_keys(crm_lead_stages());
    }

    /**
     * CRM v6: stages are set by people (log a call / book), never by dates.
     * Kept as no-ops so older callers (cron) keep working.
     */
    public function recalculate_stage($lead)
    {
        return NULL;
    }

    public function recalculate_open_stages($limit = 5000)
    {
        return 0;
    }

    /**
     * Later leads whose callback date has come: back to Contacted so they show in Open again
     * (the follow-up call is already on the advisor's list). Run by cron.
     * @return int leads woken up
     */
    public function wake_later_leads()
    {
        if (!$this->db->table_exists(self::TABLE)) {
            return 0;
        }
        $rows = $this->db->select('id')->where('stage', 'later')->where('deleted_at IS NULL', NULL, FALSE)
            ->group_start()->where('next_follow_up_at <=', date('Y-m-d H:i:s'))->or_where('next_follow_up_at IS NULL', NULL, FALSE)->group_end()
            ->get(self::TABLE)->result_array();
        if (!$rows) {
            return 0;
        }
        $this->load->model('crm_lead_activity_model');
        foreach ($rows as $r) {
            $this->db->where('id', (int) $r['id'])->where('stage', 'later')
                ->update(self::TABLE, array('stage' => 'contacted', 'status' => crm_lead_stage_status('contacted'), 'updated_at' => date('Y-m-d H:i:s')));
            if ($this->db->affected_rows() > 0) {
                $this->crm_lead_activity_model->add((int) $r['id'], NULL, 'system', 'Callback date reached - back in Open (was Later).', array('stage' => 'contacted'));
            }
        }
        return count($rows);
    }

    public function find($id)
    {
        return $this->db
            ->where('id', (int) $id)
            ->where('deleted_at IS NULL', NULL, FALSE)
            ->get(self::TABLE)
            ->row_array();
    }

    public function find_detailed($id)
    {
        return $this->db
            ->select('l.*, s.label AS source_label, s.slug AS source_slug,
                      a.name AS assignee_name, a.email AS assignee_email', FALSE)
            ->from(self::TABLE.' l')
            ->join('crm_lead_sources s', 's.id = l.source_id', 'left')
            ->join('admin_users a', 'a.id = l.assigned_to', 'left')
            ->where('l.id', (int) $id)
            ->where('l.deleted_at IS NULL', NULL, FALSE)
            ->get()
            ->row_array();
    }

    public function paginate(array $filters, $limit, $offset)
    {
        $this->_apply_filters($filters);
        $this->db
            ->select('l.*, s.label AS source_label, a.name AS assignee_name', FALSE)
            ->from(self::TABLE.' l')
            ->join('crm_lead_sources s', 's.id = l.source_id', 'left')
            ->join('admin_users a', 'a.id = l.assigned_to', 'left')
            ->where('l.deleted_at IS NULL', NULL, FALSE);
        if (($filters['sort'] ?? '') === 'call_first') {
            // Who to call first: overdue, then never contacted, then due today, then open without a date.
            $end_today = $this->db->escape(date('Y-m-d 23:59:59'));
            $now = $this->db->escape(date('Y-m-d H:i:s'));
            $this->db->order_by("CASE WHEN l.stage IN ('booked','lost') THEN 9"
                ." WHEN l.next_follow_up_at IS NOT NULL AND l.next_follow_up_at < $now THEN 0"
                ." WHEN l.stage = 'new' THEN 1"
                ." WHEN l.next_follow_up_at <= $end_today THEN 2"
                ." WHEN l.next_follow_up_at IS NULL THEN 3 ELSE 4 END", '', FALSE)
                ->order_by('l.priority', 'DESC')
                ->order_by('l.next_follow_up_at IS NULL', 'ASC', FALSE)
                ->order_by('l.next_follow_up_at', 'ASC')
                ->order_by('l.created_at', 'ASC')
                ->order_by("FIELD(l.stage, 'new', 'contacted', 'quote_sent', 'confirmed', 'later', 'booked', 'lost')", '', FALSE)
                ->order_by('l.id', 'ASC');
        } else {
            // Default: latest enquiry at the top; a new chat message on an older lead counts as new.
            if (in_array('last_message_at', (array) $this->_column_list(), TRUE)) {
                $this->db->order_by('COALESCE(GREATEST(l.created_at, l.last_message_at), l.created_at)', 'DESC', FALSE);
            } else {
                $this->db->order_by('l.created_at', 'DESC');
            }
            $this->db->order_by('l.id', 'DESC');
        }
        $rows = $this->db
            ->limit((int) $limit, (int) $offset)
            ->get()
            ->result_array();

        $this->_apply_filters($filters);
        $this->db->from(self::TABLE.' l')->where('l.deleted_at IS NULL', NULL, FALSE);
        $total = (int) $this->db->count_all_results();

        return array('rows' => $rows, 'total' => $total);
    }

    public function for_pipeline(array $filters = array())
    {
        $stages = $this->pipeline_stages();
        $out = array();
        foreach ($stages as $stage) {
            $f = $filters;
            $f['stage'] = $stage;
            if (in_array($stage, array('booked', 'lost'), TRUE) && empty($f['closed_since'])) {
                $f['closed_since'] = date('Y-m-d H:i:s', strtotime('-30 days'));
            }
            $this->_apply_filters($f);
            $out[$stage] = $this->db
                ->select('l.*, s.label AS source_label, a.name AS assignee_name', FALSE)
                ->from(self::TABLE.' l')
                ->join('crm_lead_sources s', 's.id = l.source_id', 'left')
                ->join('admin_users a', 'a.id = l.assigned_to', 'left')
                ->where('l.deleted_at IS NULL', NULL, FALSE)
                ->order_by('l.priority', 'DESC')
                ->order_by('l.next_follow_up_at IS NULL', 'ASC', FALSE)
                ->order_by('l.next_follow_up_at', 'ASC')
                ->order_by('l.updated_at', 'DESC')
                ->limit(50)
                ->get()
                ->result_array();
        }
        return $out;
    }

    public function stage_counts(array $filters = array())
    {
        $stages = $this->pipeline_stages();
        $counts = array();
        foreach ($stages as $stage) {
            $f = $filters;
            $f['stage'] = $stage;
            if (in_array($stage, array('booked', 'lost'), TRUE) && !empty($filters['board']) && empty($f['closed_since'])) {
                $f['closed_since'] = date('Y-m-d H:i:s', strtotime('-30 days'));
            }
            $this->_apply_filters($f);
            $this->db->from(self::TABLE.' l')->where('l.deleted_at IS NULL', NULL, FALSE);
            $counts[$stage] = (int) $this->db->count_all_results();
        }
        return $counts;
    }

    /** New leads nobody has worked yet (oldest first). */
    public function list_new($limit = 10, $assigned_to = NULL)
    {
        $this->db
            ->select('l.id, l.name, l.mobile, l.created_at, l.assigned_to, s.label AS source_label, a.name AS assignee_name', FALSE)
            ->from(self::TABLE.' l')
            ->join('crm_lead_sources s', 's.id = l.source_id', 'left')
            ->join('admin_users a', 'a.id = l.assigned_to', 'left')
            ->where('l.deleted_at IS NULL', NULL, FALSE)
            ->where('l.stage', 'new')
            ->order_by('l.created_at', 'ASC')
            ->limit((int) $limit);
        if ($assigned_to) {
            $this->db->group_start()
                ->where('l.assigned_to', (int) $assigned_to)
                ->or_where('l.assigned_to IS NULL', NULL, FALSE)
                ->group_end();
        }
        return $this->db->get()->result_array();
    }

    public function count_new($assigned_to = NULL)
    {
        $this->db->from(self::TABLE)->where('deleted_at IS NULL', NULL, FALSE)->where('stage', 'new');
        if ($assigned_to) {
            $this->db->group_start()
                ->where('assigned_to', (int) $assigned_to)
                ->or_where('assigned_to IS NULL', NULL, FALSE)
                ->group_end();
        }
        return (int) $this->db->count_all_results();
    }

    /**
     * Leads created since $from per source with how many got booked.
     *
     * @return array<int,array{label:string,leads:int,booked:int,lost:int}>
     */
    public function source_conversion($from)
    {
        return $this->db
            ->select("s.label, COUNT(l.id) AS leads,
                      SUM(CASE WHEN l.stage = 'booked' THEN 1 ELSE 0 END) AS booked,
                      SUM(CASE WHEN l.stage = 'lost' THEN 1 ELSE 0 END) AS lost", FALSE)
            ->from(self::TABLE.' l')
            ->join('crm_lead_sources s', 's.id = l.source_id', 'left')
            ->where('l.deleted_at IS NULL', NULL, FALSE)
            ->where('l.created_at >=', $from)
            ->group_by('s.id, s.label')
            ->order_by('leads', 'DESC')
            ->get()
            ->result_array();
    }

    /** Most recent open lead for a mobile number (last 10 digits). */
    public function find_open_by_mobile($mobile)
    {
        $m = crm_mobile10($mobile);
        if (strlen($m) !== 10) {
            return NULL;
        }
        return $this->db
            ->where('deleted_at IS NULL', NULL, FALSE)
            ->where_in('stage', crm_lead_active_stages())
            ->like('mobile', $m, 'before')
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get(self::TABLE)
            ->row_array();
    }

    /** All leads (any stage) for a mobile number — customer history. */
    public function for_mobile($mobile, $limit = 20)
    {
        $m = crm_mobile10($mobile);
        if (strlen($m) !== 10) {
            return array();
        }
        return $this->db
            ->select('l.id, l.name, l.stage, l.created_at, l.booking_id, l.message, s.label AS source_label', FALSE)
            ->from(self::TABLE.' l')
            ->join('crm_lead_sources s', 's.id = l.source_id', 'left')
            ->where('l.deleted_at IS NULL', NULL, FALSE)
            ->like('l.mobile', $m, 'before')
            ->order_by('l.id', 'DESC')
            ->limit((int) $limit)
            ->get()
            ->result_array();
    }

    /**
     * Move a lead to a stage; keeps the legacy status column in sync.
     */
    /**
     * Adds the optional lead columns if missing: address, car_type (older migration v4, not on every
     * install), car_make, car_model, lost_reason, lost_note. Fills make/model from old car text once.
     */
    public function ensure_lost_note()
    {
        static $done = FALSE;
        if ($done || !$this->db->table_exists(self::TABLE)) {
            return TRUE;
        }
        $done = TRUE;
        $t = '`'.self::TABLE.'`';
        // Stages "confirmed" (to be picked up) and "later" (books next month), added Dec 2026.
        $col = $this->db->query('SHOW COLUMNS FROM '.$t." LIKE 'stage'")->row_array();
        if ($col && stripos((string) $col['Type'], 'enum(') === 0 && stripos((string) $col['Type'], "'later'") === FALSE) {
            $this->db->query('ALTER TABLE '.$t." MODIFY `stage` ENUM('new','contacted','quote_sent','confirmed','later','booked','lost') NOT NULL DEFAULT 'new'");
        }
        $have = array_flip($this->db->list_fields(self::TABLE));
        $added = array();
        $want = array(
            'address'     => 'VARCHAR(255) NULL',
            'car_type'    => 'VARCHAR(120) NULL',
            'car_make'    => 'VARCHAR(60) NULL',
            'car_model'   => 'VARCHAR(80) NULL',
            'lost_reason' => 'VARCHAR(40) NULL',
            'lost_note'   => 'VARCHAR(500) NULL',
            // Last Instagram / Messenger message on a lead that already existed (sorts it back to the top).
            'last_message_at' => 'DATETIME NULL',
        );
        foreach ($want as $col => $def) {
            if (!isset($have[$col])) {
                if ($this->db->query('ALTER TABLE '.$t.' ADD COLUMN `'.$col.'` '.$def)) {
                    $added[$col] = TRUE;
                    $have[$col] = TRUE;
                } else {
                    log_message('error', '[crm_lead] could not add column '.$col);
                }
            }
        }
        if ($added) {
            $this->_reset_column_cache();
        }
        // One-time fill for leads that came in before these columns existed (values were only in payload_json).
        if (isset($added['address']) || isset($added['car_make'])) {
            $rows = $this->db->select('id, payload_json'.(isset($have['car_type']) ? ', car_type' : ''))
                ->where('deleted_at IS NULL', NULL, FALSE)->order_by('id', 'DESC')->limit(20000)
                ->get(self::TABLE)->result_array();
            foreach ($rows as $r) {
                $patch = array();
                $addr = crm_lead_field(array('payload_json' => $r['payload_json']), 'address');
                if (isset($added['address']) && $addr !== '') {
                    $patch['address'] = mb_substr($addr, 0, 255);
                }
                $car = trim((string) ($r['car_type'] ?? '')) ?: crm_lead_field(array('payload_json' => $r['payload_json']), 'car_type');
                if ($car !== '') {
                    if (isset($added['car_type']) || trim((string) ($r['car_type'] ?? '')) === '') {
                        $patch['car_type'] = mb_substr($car, 0, 120);
                    }
                    if (isset($added['car_make'])) {
                        list($mk, $md) = $this->split_car($car);
                        if ($mk !== '') { $patch['car_make'] = mb_substr($mk, 0, 60); }
                        if ($md !== '') { $patch['car_model'] = mb_substr($md, 0, 80); }
                    }
                }
                if ($patch) {
                    $this->db->where('id', (int) $r['id'])->update(self::TABLE, $patch);
                }
            }
            // Edits made from the list before the columns existed were only logged on the timeline: replay them.
            if ($this->db->table_exists('crm_lead_activities')) {
                $acts = $this->db->select('lead_id, body')->like('body', 'Details edited: ', 'after')
                    ->order_by('id', 'ASC')->get('crm_lead_activities')->result_array();
                $keys = array('Location' => 'address', 'Make' => 'car_make', 'Model' => 'car_model');
                $final = array();
                foreach ($acts as $a) {
                    foreach (explode('; ', substr($a['body'], strlen('Details edited: '))) as $part) {
                        $bits = explode(': ', $part, 2);
                        if (count($bits) === 2 && isset($keys[$bits[0]])) {
                            $final[(int) $a['lead_id']][$keys[$bits[0]]] = $bits[1] === '(cleared)' ? NULL : $bits[1];
                        }
                    }
                }
                foreach ($final as $lead_id => $patch) {
                    if (array_key_exists('car_make', $patch) || array_key_exists('car_model', $patch)) {
                        $cur = $this->db->select('car_make, car_model')->where('id', $lead_id)->get(self::TABLE)->row_array() ?: array();
                        $mk = array_key_exists('car_make', $patch) ? $patch['car_make'] : ($cur['car_make'] ?? '');
                        $md = array_key_exists('car_model', $patch) ? $patch['car_model'] : ($cur['car_model'] ?? '');
                        list($mk, $md) = $this->normalize_make_model($mk, $md);
                        $patch['car_make'] = $mk !== '' ? mb_substr($mk, 0, 60) : NULL;
                        $patch['car_model'] = $md !== '' ? mb_substr($md, 0, 80) : NULL;
                        $patch['car_type'] = self::car_text($mk, $md) ?: NULL;
                    }
                    $this->db->where('id', $lead_id)->update(self::TABLE, $patch);
                }
            }
        }
        return TRUE;
    }

    /** Same as ensure_lost_note(): all optional lead columns. */
    public function ensure_columns()
    {
        return $this->ensure_lost_note();
    }

    /** Car brands we know: vehicle_makes plus common spellings, longest first. name => canonical make. */
    public function make_aliases()
    {
        static $map = NULL;
        if ($map !== NULL) {
            return $map;
        }
        $map = array();
        if ($this->db->table_exists('vehicle_makes')) {
            foreach ($this->db->select('name')->get('vehicle_makes')->result_array() as $m) {
                $n = trim((string) $m['name']);
                if ($n !== '') { $map[strtolower($n)] = $n; }
            }
        }
        $canon = function ($want) use ($map) {
            foreach ($map as $n) { if (stripos($n, $want) === 0) { return $n; } }
            return $want;
        };
        $extra = array(
            'maruti suzuki' => 'Maruti', 'maruti' => 'Maruti', 'suzuki' => 'Maruti', 'hyundai' => 'Hyundai', 'honda' => 'Honda',
            'tata' => 'Tata', 'mahindra' => 'Mahindra', 'toyota' => 'Toyota', 'kia' => 'Kia', 'mg' => 'MG', 'morris garages' => 'MG',
            'volkswagen' => 'Volkswagen', 'vw' => 'Volkswagen', 'skoda' => 'Skoda', 'renault' => 'Renault', 'nissan' => 'Nissan',
            'ford' => 'Ford', 'mercedes benz' => 'Mercedes', 'mercedes-benz' => 'Mercedes', 'mercedes' => 'Mercedes', 'merc' => 'Mercedes',
            'bmw' => 'BMW', 'audi' => 'Audi', 'jeep' => 'Jeep', 'fiat' => 'Fiat', 'chevrolet' => 'Chevrolet', 'citroen' => 'Citroen',
            'volvo' => 'Volvo', 'jaguar' => 'Jaguar', 'land rover' => 'Land Rover', 'lexus' => 'Lexus', 'byd' => 'BYD', 'datsun' => 'Datsun',
        );
        foreach ($extra as $k => $v) {
            if (!isset($map[$k])) { $map[$k] = $canon($v); }
        }
        uksort($map, function ($a, $b) { return strlen($b) - strlen($a); });
        return $map;
    }

    /** "Maruti Suzuki Swift VXI" => array('Maruti', 'Swift VXI'). Unknown brand => array('', text). */
    public function split_car($text)
    {
        $t = trim(preg_replace('/\s+/', ' ', (string) $text));
        if ($t === '') {
            return array('', '');
        }
        foreach ($this->make_aliases() as $alias => $make) {
            if (preg_match('/^'.preg_quote($alias, '/').'(?=$|[\s,\-\/])/i', $t)) {
                $model = trim(substr($t, strlen($alias)), " ,-/");
                return array($make, $model);
            }
        }
        return array('', $t);
    }

    /** A car brand named anywhere in free text (chat message), or ''. */
    public function make_in_text($text)
    {
        $t = ' '.strtolower((string) $text).' ';
        foreach ($this->make_aliases() as $alias => $make) {
            if (strlen($alias) < 3 && $alias !== 'mg') { continue; }
            if (preg_match('/[^a-z0-9]'.preg_quote($alias, '/').'[^a-z0-9]/', $t)) {
                return $make;
            }
        }
        return '';
    }

    /** "Hyundai - I10" typed in Make with no Model => array('Hyundai', 'I10'). Otherwise unchanged. */
    public function normalize_make_model($make, $model)
    {
        $make = trim((string) $make); $model = trim((string) $model);
        if ($make !== '' && $model === '') {
            list($mk, $md) = $this->split_car($make);
            if ($mk !== '' && $md !== '') {
                return array($mk, $md);
            }
        }
        return array($make, $model);
    }

    /** car_type text kept in step with make + model (bookings and search read car_type). */
    public static function car_text($make, $model)
    {
        return trim(trim((string) $make).' '.trim((string) $model));
    }

    /** Change why a lost lead was lost (reason code from crm_lead_lost_reasons() and/or detail note). */
    public function set_lost_reason($id, $reason = NULL, $note = NULL)
    {
        $this->ensure_lost_note();
        $patch = array();
        if ($reason !== NULL) {
            $patch['lost_reason'] = $reason;
        }
        if ($note !== NULL) {
            $note = trim($note);
            $patch['lost_note'] = $note !== '' ? mb_substr($note, 0, 500) : NULL;
        }
        if ($patch) {
            $this->update($id, $patch);
        }
    }

    public function set_stage($id, $stage, $lost_reason = NULL, $lost_note = NULL)
    {
        $this->ensure_lost_note();
        $patch = array('stage' => $stage);
        if ($stage === 'lost') {
            $patch['lost_reason'] = $lost_reason ?: 'other';
            $lost_note = trim((string) $lost_note);
            $patch['lost_note'] = $lost_note !== '' ? mb_substr($lost_note, 0, 500) : NULL;
        } else {
            $patch['lost_reason'] = NULL;
            $patch['lost_note'] = NULL;
        }
        if (in_array($stage, array('booked', 'lost'), TRUE)) {
            $patch['next_follow_up_at'] = NULL;
        }
        $this->update($id, $patch);
    }

    /** Lead turned into a booking: link everything together. */
    public function mark_booked($id, $booking_id, $user_id = NULL, $contact_id = NULL)
    {
        $patch = array(
            'stage'             => 'booked',
            'lost_reason'       => NULL,
            'booking_id'        => (int) $booking_id,
            'next_follow_up_at' => NULL,
        );
        if ($user_id) {
            $patch['converted_user_id'] = (int) $user_id;
        }
        if ($contact_id) {
            $patch['converted_contact_id'] = (int) $contact_id;
        }
        $this->update($id, $patch);
    }

    public function create(array $payload)
    {
        $payload = $this->_filter_known_columns($this->_normalize_followup_payload($payload));
        $payload['created_at'] = date('Y-m-d H:i:s');
        $payload['updated_at'] = date('Y-m-d H:i:s');
        if (empty($payload['stage'])) {
            $payload['stage'] = 'new';
        }
        $payload['status'] = crm_lead_stage_status($payload['stage']);
        $this->db->insert(self::TABLE, $payload);
        $id = (int) $this->db->insert_id();
        // Added by hand in the CRM: alert everyone else, not the person who typed it in.
        $ci = &get_instance();
        $me = (isset($ci->session) && $ci->session) ? $ci->session->userdata('admin') : NULL;
        $this->_announce_new_lead($id, is_array($me) && !empty($me['id']) ? (int) $me['id'] : NULL);
        return $id;
    }

    public function update($id, array $payload)
    {
        $payload = $this->_filter_known_columns($this->_normalize_followup_payload($payload));
        if (!empty($payload['stage'])) {
            $payload['status'] = crm_lead_stage_status($payload['stage']);
            $this->_stamp_stage_times($payload['stage']);
        }
        // Assigned to someone new? Tell them on their phone (after the save).
        $new_owner = 0;
        if (array_key_exists('assigned_to', $payload) && (int) $payload['assigned_to'] > 0) {
            $cur = $this->db->select('assigned_to')->where('id', (int) $id)->get(self::TABLE)->row_array();
            if ($cur && (int) $cur['assigned_to'] !== (int) $payload['assigned_to']) {
                $new_owner = (int) $payload['assigned_to'];
            }
        }
        $payload['updated_at'] = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id)->update(self::TABLE, $payload);
        if ($new_owner) {
            $this->announce_assignment((int) $id, $new_owner);
        }
    }

    /**
     * Phone alert (CRM app push) to the person a lead was just assigned to, unless they
     * assigned it to themselves. Never blocks or breaks the save.
     */
    public function announce_assignment($id, $owner_id, $why = '')
    {
        if ($id <= 0 || $owner_id <= 0 || is_cli()) {
            return;
        }
        try {
            $ci = &get_instance();
            $me = (isset($ci->session) && $ci->session) ? $ci->session->userdata('admin') : NULL;
            $by_id = is_array($me) && !empty($me['id']) ? (int) $me['id'] : 0;
            if ($by_id === (int) $owner_id) {
                return;
            }
            $lead = $this->db->select('l.name, l.mobile, l.car_type, l.stage, s.label AS source_label', FALSE)
                ->from(self::TABLE.' l')->join('crm_lead_sources s', 's.id = l.source_id', 'left')
                ->where('l.id', (int) $id)->get()->row_array();
            if (!$lead) {
                return;
            }
            $name = trim((string) $lead['name']);
            $name = ($name === '' || $name === 'Unknown') ? 'A lead' : $name;
            $mobile = substr(preg_replace('/\D/', '', (string) $lead['mobile']), -10);
            $bits = array();
            if ($why !== '') {
                $bits[] = $why;
            } elseif ($by_id && !empty($me['name'])) {
                $bits[] = 'Assigned by '.$me['name'];
            }
            if (strlen($mobile) === 10) {
                $bits[] = substr($mobile, 0, 5).' '.substr($mobile, 5);
            }
            if (trim((string) $lead['car_type']) !== '') {
                $bits[] = trim($lead['car_type']);
            }
            if (!empty($lead['source_label'])) {
                $bits[] = $lead['source_label'];
            }
            // Crm_alerts::to() falls back to everyone when the person has no phone alerts on; here only they should get it.
            $this->load->model('ymochat_model');
            $this->ymochat_model->push_to_admins(array((int) $owner_id), '👤 Lead assigned to you · '.$name,
                implode(' · ', $bits) ?: 'Open the lead to call back.', admin_url('leads/'.(int) $id), 'lead-'.(int) $id.'-assigned');
        } catch (Throwable $e) {
            log_message('error', '[lead assign push] #'.$id.': '.$e->getMessage());
        }
    }

    public function assign($id, $admin_id)
    {
        $this->update($id, array('assigned_to' => $admin_id ? (int) $admin_id : NULL));
    }

    public function update_stage($id, $stage, $lock = NULL)
    {
        $this->set_stage($id, $stage);
    }

    public function soft_delete($id)
    {
        $this->db->where('id', (int) $id)->update(self::TABLE, array(
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ));
    }

    /** Link a lead to its customer record (no stage change). */
    public function mark_converted($id, $contact_id, $user_id = NULL)
    {
        $patch = array(
            'converted_contact_id' => (int) $contact_id,
            'updated_at'           => date('Y-m-d H:i:s'),
        );
        if ($user_id) {
            $patch['converted_user_id'] = (int) $user_id;
        }
        $this->db->where('id', (int) $id)->update(self::TABLE, $patch);
    }

    public function list_sources()
    {
        return $this->db->order_by('id', 'ASC')->get('crm_lead_sources')->result_array();
    }

    public function source_id_by_slug($slug)
    {
        $row = $this->db->get_where('crm_lead_sources', array('slug' => $slug))->row_array();
        return $row ? (int) $row['id'] : 0;
    }

    /**
     * Idempotent lead ingest from webhooks (Meta, website, WhatsApp).
     */
    public function ingest($source_slug, array $fields, $external_id = NULL, $provider = NULL)
    {
        $source_id = $this->source_id_by_slug($source_slug);
        if ($source_id <= 0) {
            return 0;
        }

        if ($external_id && $provider) {
            $existing = $this->db
                ->where('external_provider', $provider)
                ->where('external_lead_id', $external_id)
                ->where('deleted_at IS NULL', NULL, FALSE)
                ->get(self::TABLE)
                ->row_array();
            if ($existing) {
                return (int) $existing['id'];
            }
        }

        // Same person with a lead still open (New / Contacted / Quote sent):
        // add this enquiry to that lead instead of creating a duplicate.
        $this->last_ingest_merged = FALSE;
        $open = !empty($fields['mobile']) ? $this->find_open_by_mobile($fields['mobile']) : NULL;
        if ($open) {
            $this->_merge_into_open_lead($open, $source_id, $fields, $external_id, $provider);
            $this->last_ingest_merged = TRUE;
            return (int) $open['id'];
        }

        $payload = array(
            'source_id'         => $source_id,
            'name'              => $fields['name'] ?? 'Unknown',
            'mobile'            => preg_replace('/\D/', '', (string) ($fields['mobile'] ?? '')),
            'email'             => strtolower(trim((string) ($fields['email'] ?? ''))),
            'company'           => $fields['company'] ?? NULL,
            'address'           => $fields['address'] ?? NULL,
            'car_type'          => $fields['car_type'] ?? NULL,
            'message'           => $fields['message'] ?? NULL,
            'stage'             => 'new',
            'status'            => 'open',
            'external_lead_id'  => $external_id,
            'external_provider' => $provider,
            'payload_json'      => !empty($fields['raw']) ? json_encode($fields['raw']) : NULL,
            'created_at'        => date('Y-m-d H:i:s'),
            'updated_at'        => date('Y-m-d H:i:s'),
        );
        $this->ensure_columns();
        $payload = $this->_apply_raw_address_car($payload, $fields['raw'] ?? NULL);
        $payload = $this->_apply_car_make_model($payload, $fields);
        $payload = $this->_apply_ad_click($payload, $fields['raw'] ?? NULL);
        $payload = $this->_filter_known_columns($payload);
        $this->db->insert(self::TABLE, $payload);
        $id = (int) $this->db->insert_id();
        // YMOChat already sends "Number shared" and WhatsApp sends its own message alert,
        // so those don't get a second "New lead" alert.
        if ($provider !== 'ymochat' && !($this->_ingest_from_chat && $provider === 'whatsapp')) {
            $this->_announce_new_lead($id);
        }
        return $id;
    }

    /**
     * Ingest chat/DM: one lead per sender; further messages append activity.
     *
     * @param string $activity_type crm_lead_activities.type (whatsapp, webhook, …)
     */
    public function ingest_chat_message($source_slug, array $fields, $sender_id, $message_id, $provider, $activity_type = 'webhook', $channel = NULL)
    {
        $this->load->model('crm_lead_activity_model');
        if ($message_id && $this->crm_lead_activity_model->exists_for_external_message($provider, $message_id)) {
            $row = $this->db
                ->where('external_provider', $provider)
                ->where('external_lead_id', $sender_id)
                ->where('deleted_at IS NULL', NULL, FALSE)
                ->get(self::TABLE)
                ->row_array();
            return $row ? (int) $row['id'] : 0;
        }

        $existing = $this->db
            ->where('external_provider', $provider)
            ->where('external_lead_id', $sender_id)
            ->where('deleted_at IS NULL', NULL, FALSE)
            ->get(self::TABLE)
            ->row_array();

        $text = (string) ($fields['text'] ?? '');
        if ($text === '' && !empty($fields['message'])) {
            $text = function_exists('crm_chat_strip_legacy_prefix')
                ? crm_chat_strip_legacy_prefix($fields['message'])
                : (string) $fields['message'];
        }

        $meta = array(
            'direction'  => 'inbound',
            'channel'    => $channel ?: ($provider === 'whatsapp' ? 'whatsapp' : 'instagram'),
            'provider'   => $provider,
            'message_id' => $message_id,
            'sender_id'  => $sender_id,
            'text'       => $text,
        );
        $body = $text;

        if ($existing) {
            if ($body !== '') {
                $this->crm_lead_activity_model->add(
                    (int) $existing['id'],
                    NULL,
                    $activity_type,
                    $body,
                    $meta
                );
                // A repeat message from a known contact: bring the lead back to the top
                // of its column and alert the team (WhatsApp sends its own message alert).
                $this->ensure_columns();
                $now = date('Y-m-d H:i:s');
                $this->db->where('id', (int) $existing['id'])->update(self::TABLE, $this->_filter_known_columns(array('updated_at' => $now, 'last_message_at' => $now)));
                if ($provider !== 'whatsapp') {
                    $this->_announce_chat_message($existing, $body, $channel ?: $provider);
                }
            }
            return (int) $existing['id'];
        }

        $this->_ingest_from_chat = TRUE;
        $lead_id = $this->ingest($source_slug, $fields, $sender_id, $provider);
        $this->_ingest_from_chat = FALSE;
        if ($lead_id && $body !== '') {
            $this->crm_lead_activity_model->add($lead_id, NULL, $activity_type, $body, $meta);
        }
        return $lead_id;
    }

    public function export_all(array $filters = array())
    {
        $this->_apply_filters($filters);
        return $this->db
            ->select('l.*, s.label AS source_label', FALSE)
            ->from(self::TABLE.' l')
            ->join('crm_lead_sources s', 's.id = l.source_id', 'left')
            ->where('l.deleted_at IS NULL', NULL, FALSE)
            ->order_by('l.created_at', 'DESC')
            ->get()
            ->result_array();
    }

    protected function _normalize_followup_payload(array $payload)
    {
        if (array_key_exists('next_follow_up_at', $payload)) {
            $v = trim((string) $payload['next_follow_up_at']);
            if ($v === '') {
                $payload['next_follow_up_at'] = NULL;
            } else {
                $ts = strtotime(str_replace('T', ' ', $v));
                $payload['next_follow_up_at'] = $ts ? date('Y-m-d H:i:s', $ts) : NULL;
            }
        }
        return $payload;
    }

    /** Fill car_make / car_model from form fields, car text or (chats) a brand named in the message. */
    protected function _apply_car_make_model(array $payload, array $fields)
    {
        $raw = is_array($fields['raw'] ?? NULL) ? $fields['raw'] : array();
        $make = trim((string) ($fields['car_make'] ?? $raw['make_name'] ?? $raw['make'] ?? $raw['brand'] ?? $raw['car_brand'] ?? ''));
        $model = trim((string) ($fields['car_model'] ?? $raw['variant'] ?? $raw['model'] ?? $raw['model_name'] ?? $raw['car_model'] ?? ''));
        // Meta lead form answers: field names that mention brand / model.
        foreach (($raw['field_data'] ?? array()) as $f) {
            $n = strtolower((string) ($f['name'] ?? '')); $v = trim((string) ($f['values'][0] ?? ''));
            if ($v === '') { continue; }
            if ($make === '' && preg_match('/brand|make|manufacturer/', $n)) { $make = $v; }
            elseif ($model === '' && preg_match('/model|car|vehicle/', $n)) { $model = $v; }
            elseif (empty($payload['address']) && preg_match('/area|locality|location|city|pincode/', $n)) { $payload['address'] = $v; }
        }
        if ($make !== '') {
            list($mk, $rest) = $this->split_car($make.' '.$model);
            $make = $mk !== '' ? $mk : $make;
            $model = $mk !== '' ? $rest : $model;
        } elseif ($model !== '' || !empty($payload['car_type'])) {
            list($make, $model) = $this->split_car($model !== '' ? $model : $payload['car_type']);
        }
        if ($make === '' && !empty($fields['message'])) {
            $make = $this->make_in_text($fields['message']);
        }
        if ($make !== '') { $payload['car_make'] = mb_substr($make, 0, 60); }
        if ($model !== '') { $payload['car_model'] = mb_substr($model, 0, 80); }
        if (empty($payload['car_type']) && ($make !== '' || $model !== '')) {
            $payload['car_type'] = mb_substr(self::car_text($make, $model), 0, 120);
        }
        return $payload;
    }

    protected function _apply_raw_address_car(array $payload, $raw)
    {
        if (!is_array($raw)) {
            return $payload;
        }
        if (empty($payload['address'])) {
            $parts = array_filter(array(
                trim((string) ($raw['area'] ?? '')),
                trim((string) ($raw['city'] ?? '')),
            ));
            if ($parts) {
                $payload['address'] = implode(', ', $parts);
            }
        }
        if (empty($payload['car_type'])) {
            $make = trim((string) ($raw['make_name'] ?? ''));
            $variant = trim((string) ($raw['variant'] ?? ''));
            $car = trim($make.' '.$variant);
            if ($car !== '') {
                $payload['car_type'] = $car;
            }
        }
        return $payload;
    }

    /**
     * Google click id from a website lead's attribution (raw.utm) → lead columns.
     * Ignored until Crm_ad_click_model has added the columns.
     */
    /**
     * Phone alert for a new Instagram / Messenger message on a lead that already exists.
     * Never blocks or breaks saving the message.
     */
    protected function _announce_chat_message(array $lead, $text, $channel)
    {
        if (!$this->push_new_leads || is_cli()) {
            return;
        }
        try {
            $this->load->library('crm_alerts');
            $id = (int) $lead['id'];
            $name = trim((string) ($lead['name'] ?? ''));
            $name = ($name === '' || $name === 'Unknown') ? 'Customer' : $name;
            $label = stripos((string) $channel, 'messenger') !== FALSE ? 'Messenger' : 'Instagram';
            $text = trim(preg_replace('/\s+/', ' ', (string) $text));
            $text = mb_strlen($text) > 90 ? mb_substr($text, 0, 89).'…' : $text;
            $args = array('💬 '.$label.' message · '.$name, $text !== '' ? $text : 'Open the lead to reply.',
                admin_url('leads/'.$id), 'lead-'.$id);
            $owner = (int) ($lead['assigned_to'] ?? 0);
            if ($owner) {
                $this->crm_alerts->to(array($owner), $args[0], $args[1], $args[2], $args[3]);
            } else {
                $this->crm_alerts->all($args[0], $args[1], $args[2], $args[3]);
            }
        } catch (Throwable $e) {
            log_message('error', '[crm] chat message push failed for #'.(int) ($lead['id'] ?? 0).': '.$e->getMessage());
        }
    }

    /**
     * Phone alert (CRM app push) for a brand-new lead. Never blocks or breaks saving the lead.
     */
    protected function _announce_new_lead($id, $skip_admin_id = NULL)
    {
        if (!$this->push_new_leads || $id <= 0 || is_cli()) {
            return;
        }
        try {
            $lead = $this->db->select('l.name, l.mobile, l.car_type, l.address, l.message, l.assigned_to, s.label AS source_label, s.slug AS source_slug')
                ->from(self::TABLE.' l')->join('crm_lead_sources s', 's.id = l.source_id', 'left')
                ->where('l.id', (int) $id)->get()->row_array();
            if (!$lead) {
                return;
            }
            $name = trim((string) $lead['name']);
            $name = ($name === '' || $name === 'Unknown') ? 'New enquiry' : $name;
            $mobile = preg_replace('/\D/', '', (string) $lead['mobile']);
            if (strlen($mobile) === 12 && strpos($mobile, '91') === 0) {
                $mobile = substr($mobile, 2);
            }
            $src = trim((string) ($lead['source_label'] ?: 'Lead'));
            $bits = array();
            if ($mobile !== '') {
                $bits[] = strlen($mobile) === 10 ? substr($mobile, 0, 5).' '.substr($mobile, 5) : $mobile;
            }
            foreach (array('car_type', 'address') as $k) {
                $v = trim((string) $lead[$k]);
                if ($v !== '') {
                    $bits[] = $v;
                }
            }
            $msg = trim(preg_replace('/\s+/', ' ', (string) $lead['message']));
            if ($msg !== '') {
                $bits[] = mb_strlen($msg) > 90 ? mb_substr($msg, 0, 89).'…' : $msg;
            }
            $ad = ($lead['source_slug'] === 'google_ads' || stripos($src, 'ads') !== FALSE) ? '🟡 ' : '🆕 ';
            // Assigned already (e.g. by a routing rule): only its owner. Unassigned: the whole team.
            $this->load->library('crm_alerts');
            $owner = (int) $lead['assigned_to'];
            $args = array($ad.'New lead · '.$name.' · '.$src, implode(' · ', $bits) ?: 'Open the lead to call back.',
                admin_url('leads/'.(int) $id), 'lead-'.(int) $id);
            if ($owner && $owner !== (int) $skip_admin_id) {
                $this->crm_alerts->to(array($owner), $args[0], $args[1], $args[2], $args[3]);
            } else {
                $this->crm_alerts->all($args[0], $args[1], $args[2], $args[3], $skip_admin_id);
            }
        } catch (Throwable $e) {
            log_message('error', '[crm] new lead push failed for #'.(int) $id.': '.$e->getMessage());
        }
    }

    protected function _apply_ad_click(array $payload, $raw)
    {
        if (!is_array($raw) || empty($raw['utm']) || !is_array($raw['utm'])) {
            return $payload;
        }
        $this->load->model('crm_ad_click_model');
        $click = Crm_ad_click_model::click_from_attr($raw['utm']);
        if ($click && $this->crm_ad_click_model->ensure_schema()) {
            $payload['ad_click_type'] = $click[0];
            $payload['ad_click_id'] = $click[1];
            $payload['ad_match'] = 'form';
        }
        return $payload;
    }

    /**
     * A repeat enquiry from someone whose lead is still open: note it on that
     * lead, fill in details it was missing, and link the chat thread / ad click.
     */
    protected function _merge_into_open_lead(array $open, $source_id, array $fields, $external_id, $provider)
    {
        $this->load->model('crm_lead_activity_model');
        $src = $this->db->select('label')->where('id', (int) $source_id)->get('crm_lead_sources')->row_array();
        $label = $src ? $src['label'] : 'another channel';
        $msg = trim((string) ($fields['message'] ?? ''));
        $body = 'Enquired again ('.$label.').';
        if (!$this->_ingest_from_chat && $msg !== '') {
            $body .= "\n".$msg;
        }
        $this->crm_lead_activity_model->add((int) $open['id'], NULL, 'system', $body,
            array('source' => 'repeat_enquiry', 'provider' => $provider, 'source_id' => (int) $source_id));

        $patch = array();
        if ($external_id && $provider && empty($open['external_lead_id'])) {
            // Later messages in this chat go straight to this lead.
            $patch['external_provider'] = $provider;
            $patch['external_lead_id'] = $external_id;
        }
        $email = strtolower(trim((string) ($fields['email'] ?? '')));
        if ($email !== '' && trim((string) $open['email']) === '') {
            $patch['email'] = $email;
        }
        $this->ensure_columns();
        $extra = $this->_apply_car_make_model($this->_apply_raw_address_car(array(), $fields['raw'] ?? NULL), $fields);
        foreach (array('address', 'car_type', 'car_make', 'car_model') as $k) {
            if (!empty($extra[$k]) && trim((string) ($open[$k] ?? '')) === '') {
                $patch[$k] = $extra[$k];
            }
        }
        if ($patch) {
            $this->update((int) $open['id'], $patch);
        }
        $raw = $fields['raw'] ?? NULL;
        if (is_array($raw) && !empty($raw['utm']) && is_array($raw['utm'])) {
            $this->load->model('crm_ad_click_model');
            $click = Crm_ad_click_model::click_from_attr($raw['utm']);
            if ($click) {
                $this->crm_ad_click_model->set_lead_click((int) $open['id'], $click[0], $click[1], 'form');
            }
        }
    }

    /** Staff logged the lead as genuinely interested (call outcome "Interested"). */
    public function mark_qualified($id)
    {
        if ($this->db->field_exists('qualified_at', self::TABLE)) {
            $this->db->set('qualified_at', 'COALESCE(qualified_at, '.$this->db->escape(date('Y-m-d H:i:s')).')', FALSE)
                ->where('id', (int) $id)->update(self::TABLE);
        }
    }

    /**
     * First time a lead is quoted / booked (Google Ads offline conversions).
     * Applied to the next update() write via the query builder.
     */
    protected function _stamp_stage_times($stage)
    {
        static $has = NULL;
        if ($has === NULL) {
            $has = $this->db->field_exists('qualified_at', self::TABLE) && $this->db->field_exists('booked_at', self::TABLE);
        }
        if (!$has) {
            return;
        }
        $now = $this->db->escape(date('Y-m-d H:i:s'));
        if (in_array($stage, array('quote_sent', 'confirmed', 'later', 'booked'), TRUE)) {
            $this->db->set('qualified_at', 'COALESCE(qualified_at, '.$now.')', FALSE);
        }
        if ($stage === 'booked') {
            $this->db->set('booked_at', 'COALESCE(booked_at, '.$now.')', FALSE);
        }
    }

    /** Column list used by _filter_known_columns(); cleared when ensure_lost_note() adds columns. */
    protected $known_columns = NULL;

    protected function _reset_column_cache()
    {
        $this->known_columns = NULL;
    }

    protected function _column_list()
    {
        if ($this->known_columns === NULL) {
            $this->known_columns = $this->db->table_exists(self::TABLE) ? $this->db->list_fields(self::TABLE) : array();
        }
        return $this->known_columns;
    }

    protected function _filter_known_columns(array $payload)
    {
        $columns = &$this->known_columns;
        if ($columns === NULL) {
            if (!$this->db->table_exists(self::TABLE)) {
                $columns = array();
            } else {
                $columns = $this->db->list_fields(self::TABLE);
            }
        }
        if (!$columns) {
            return $payload;
        }
        return array_intersect_key($payload, array_flip($columns));
    }

    protected function _apply_filters(array $filters)
    {
        if (!empty($filters['q'])) {
            $q = $this->db->escape_like_str($filters['q']);
            $this->db->group_start()
                ->like('l.name', $q)
                ->or_like('l.mobile', $q)
                ->or_like('l.email', $q)
                ->or_like('l.company', $q);
            if ($this->db->field_exists('address', self::TABLE)) {
                $this->db->or_like('l.address', $q);
            }
            if ($this->db->field_exists('car_type', self::TABLE)) {
                $this->db->or_like('l.car_type', $q);
            }
            $this->db->group_end();
        }
        if (!empty($filters['source_slug'])) {
            $sid = $this->source_id_by_slug($filters['source_slug']);
            if ($sid > 0) {
                $this->db->where('l.source_id', $sid);
            }
        }
        if (!empty($filters['source_id'])) {
            $this->db->where('l.source_id', (int) $filters['source_id']);
        }
        if (!empty($filters['stage'])) {
            if ($filters['stage'] === 'open') {
                $this->db->where_in('l.stage', crm_lead_open_stages());
            } else {
                $this->db->where('l.stage', $filters['stage']);
            }
        }
        if (!empty($filters['closed_since'])) {
            $this->db->where('l.updated_at >=', $filters['closed_since']);
        }
        if (!empty($filters['due'])) {
            $this->db->where_in('l.stage', crm_lead_open_stages());
            if ($filters['due'] === 'overdue') {
                $this->db->where('l.next_follow_up_at <', date('Y-m-d 00:00:00'));
            } elseif ($filters['due'] === 'today') {
                $this->db->where('l.next_follow_up_at >=', date('Y-m-d 00:00:00'))
                    ->where('l.next_follow_up_at <=', date('Y-m-d 23:59:59'));
            } elseif ($filters['due'] === 'none') {
                $this->db->where('l.next_follow_up_at IS NULL', NULL, FALSE);
            }
        }
        if (!empty($filters['status'])) {
            $this->db->where('l.status', $filters['status']);
        }
        if (isset($filters['assigned_to']) && $filters['assigned_to'] !== '') {
            if ($filters['assigned_to'] === 'unassigned') {
                $this->db->where('l.assigned_to IS NULL', NULL, FALSE);
            } else {
                $this->db->where('l.assigned_to', (int) $filters['assigned_to']);
            }
        }
        if (!empty($filters['luxury']) && $this->db->field_exists('car_make', self::TABLE)) {
            // Luxury makes (same list as the Google Ads luxury conversion).
            $this->load->model('crm_ad_click_model');
            $this->db->group_start();
            foreach (Crm_ad_click_model::LUXURY_MAKES as $mk) {
                $this->db->or_like('l.car_make', $mk, 'after');
            }
            $this->db->group_end();
        }
        if (isset($filters['priority']) && $filters['priority'] !== '') {
            $this->db->where('l.priority', (int) $filters['priority']);
        }
        if (!empty($filters['mine']) && !empty($filters['admin_id'])) {
            if ($filters['mine'] === 'with_unassigned') {
                // "My leads" on the list: mine plus nobody's yet, so new leads aren't missed.
                $this->db->group_start()
                    ->where('l.assigned_to', (int) $filters['admin_id'])
                    ->or_where('l.assigned_to IS NULL', NULL, FALSE)
                    ->group_end();
            } else {
                $this->db->where('l.assigned_to', (int) $filters['admin_id']);
            }
        }
    }
}
