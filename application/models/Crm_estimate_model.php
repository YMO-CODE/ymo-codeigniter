<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Estimates (ES numbers), OkMechanic style: an estimate stands on its own (customer + car),
 * can be linked to a work order, and its ticked lines are copied to that work order once the
 * customer (link) or the advisor approves.
 *
 * Status flow: draft → sent → approved / refused; approved → converted (copied to a work order).
 * Line money uses the same rules as work order lines (Crm_work_order_model::compute_line).
 * The estimate total counts ticked (selected) lines only.
 */
class Crm_estimate_model extends CI_Model
{
    const T = 'crm_estimates';
    const T_LINES = 'crm_estimate_lines';

    const STATUSES = array(
        'draft'     => 'Draft',
        'sent'      => 'Estimate sent',
        'refused'   => 'Refused',
        'approved'  => 'Approved',
        'converted' => 'Converted',
    );

    /** OkMechanic's last estimate was ES598. */
    const FIRST_ES = 599;

    protected $ready = NULL;

    public function ensure_schema()
    {
        if ($this->ready !== NULL) {
            return $this->ready;
        }
        $this->load->model('crm_work_order_model');
        if (!$this->crm_work_order_model->ensure_schema()) {
            return $this->ready = FALSE;
        }
        $sql = array(
            self::T => "CREATE TABLE IF NOT EXISTS `crm_estimates` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `es_number`     VARCHAR(20) NOT NULL,
  `user_id`       BIGINT UNSIGNED NOT NULL,
  `vehicle_id`    BIGINT UNSIGNED NOT NULL,
  `work_order_id` BIGINT UNSIGNED NULL,
  `workshop`      VARCHAR(30) NOT NULL DEFAULT '',
  `advisor_id`    INT UNSIGNED NULL,
  `status`        ENUM('draft','sent','refused','approved','converted') NOT NULL DEFAULT 'draft',
  `odometer_km`   INT UNSIGNED NULL,
  `fuel_pct`      TINYINT UNSIGNED NULL,
  `remark`        TEXT NULL,
  `subtotal`      DECIMAL(12,2) NOT NULL DEFAULT 0,
  `tax_total`     DECIMAL(12,2) NOT NULL DEFAULT 0,
  `grand_total`   DECIMAL(12,2) NOT NULL DEFAULT 0,
  `token`         CHAR(24) NOT NULL,
  `sent_at`       DATETIME NULL,
  `responded_at`  DATETIME NULL,
  `response_via`  VARCHAR(20) NOT NULL DEFAULT '',
  `responded_by`  INT UNSIGNED NULL,
  `converted_at`  DATETIME NULL,
  `created_by`    INT UNSIGNED NULL,
  `created_at`    DATETIME NOT NULL,
  `updated_at`    DATETIME NULL,
  `deleted_at`    DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_est_no` (`es_number`),
  UNIQUE KEY `uq_est_token` (`token`),
  KEY `idx_est_status` (`status`, `id`),
  KEY `idx_est_wo` (`work_order_id`),
  KEY `idx_est_vehicle` (`vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            self::T_LINES => "CREATE TABLE IF NOT EXISTS `crm_estimate_lines` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `estimate_id`     BIGINT UNSIGNED NOT NULL,
  `type`            ENUM('service','part') NOT NULL,
  `catalog_item_id` INT UNSIGNED NULL,
  `name`            VARCHAR(255) NOT NULL,
  `description`     TEXT NULL,
  `qty`             DECIMAL(10,2) NOT NULL DEFAULT 1,
  `rate`            DECIMAL(12,2) NOT NULL DEFAULT 0,
  `discount_pct`    DECIMAL(5,2) NOT NULL DEFAULT 0,
  `tax_pct`         DECIMAL(5,2) NOT NULL DEFAULT 0,
  `tax_inclusive`   TINYINT(1) NOT NULL DEFAULT 1,
  `taxable`         DECIMAL(12,2) NOT NULL DEFAULT 0,
  `tax_amount`      DECIMAL(12,2) NOT NULL DEFAULT 0,
  `amount`          DECIMAL(12,2) NOT NULL DEFAULT 0,
  `selected`        TINYINT(1) NOT NULL DEFAULT 1,
  `wo_line_id`      BIGINT UNSIGNED NULL,
  `created_by`      INT UNSIGNED NULL,
  `created_at`      DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_estl_est` (`estimate_id`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        );
        foreach ($sql as $table => $q) {
            if (!$this->db->table_exists($table) && !$this->db->query($q)) {
                log_message('error', '[estimates] schema failed for '.$table.': '.$this->db->error()['message']);
                return $this->ready = FALSE;
            }
        }
        if (!$this->db->field_exists('wa_message_id', self::T)) {
            $this->db->query('ALTER TABLE `'.self::T.'` ADD COLUMN `wa_message_id` VARCHAR(128) NULL AFTER `sent_at`, ADD KEY `idx_est_wamid` (`wa_message_id`)');
        }
        return $this->ready = TRUE;
    }

    // ---- read ----------------------------------------------------------------

    protected function _base_select()
    {
        $this->db->select('e.*, u.name AS customer_name, u.mobile AS customer_mobile,'.Crm_work_order_model::addr_col($this->db).'
                           v.variant AS vehicle_variant, v.vehicle_number, m.name AS vehicle_make,
                           a.name AS advisor_name, cb.name AS created_by_name, w.ro_number, w.status AS wo_status', FALSE)
            ->from(self::T.' e')
            ->join('users u', 'u.id = e.user_id', 'left')
            ->join('vehicles v', 'v.id = e.vehicle_id', 'left')
            ->join('vehicle_makes m', 'm.id = v.make_id', 'left')
            ->join('admin_users a', 'a.id = e.advisor_id', 'left')
            ->join('admin_users cb', 'cb.id = e.created_by', 'left')
            ->join(Crm_work_order_model::T.' w', 'w.id = e.work_order_id AND w.deleted_at IS NULL', 'left')
            ->where('e.deleted_at IS NULL', NULL, FALSE);
    }

    public function find($id)
    {
        if (!$this->ensure_schema()) {
            return NULL;
        }
        $this->_base_select();
        return $this->db->where('e.id', (int) $id)->get()->row_array();
    }

    public function find_by_token($token)
    {
        if (!preg_match('/^[A-Za-z0-9]{24}$/', (string) $token) || !$this->ensure_schema()) {
            return NULL;
        }
        $this->_base_select();
        return $this->db->where('e.token', (string) $token)->get()->row_array();
    }

    /**
     * The estimate a WhatsApp Approve / Call me tap belongs to: by the replied-to message id,
     * else (when $by_phone) the latest one sent to that number in the last 3 days that is still open.
     */
    public function for_reply($phone_e164, $context_message_id, $by_phone)
    {
        if (!$this->ensure_schema()) {
            return NULL;
        }
        if ($context_message_id !== '') {
            $this->_base_select();
            $e = $this->db->where('e.wa_message_id', $context_message_id)->get()->row_array();
            if ($e || !$by_phone) {
                return $e ?: NULL;
            }
        } elseif (!$by_phone) {
            return NULL;
        }
        $last10 = substr(preg_replace('/\D/', '', (string) $phone_e164), -10);
        if (strlen($last10) !== 10) {
            return NULL;
        }
        $this->_base_select();
        return $this->db->like('u.mobile', $last10, 'before')->where('e.status', 'sent')->where('e.wa_message_id IS NOT NULL', NULL, FALSE)
            ->where('e.sent_at >', date('Y-m-d H:i:s', time() - 3 * 86400))->order_by('e.id', 'DESC')->limit(1)->get()->row_array() ?: NULL;
    }

    /** Open estimates (not converted / refused) by the customer's 10-digit mobile, for the inbox tag. */
    public function open_by_mobile(array $mobiles10)
    {
        $out = array();
        if (!$mobiles10 || !$this->ensure_schema()) {
            return $out;
        }
        $m10 = "RIGHT(REPLACE(REPLACE(REPLACE(u.mobile, ' ', ''), '-', ''), '+', ''), 10)";
        $rows = $this->db->select("e.id, e.es_number, e.status, $m10 AS m10", FALSE)->from(self::T.' e')->join('users u', 'u.id = e.user_id')
            ->where('e.deleted_at IS NULL', NULL, FALSE)->where_in('e.status', array('draft', 'sent', 'approved'))
            ->where('e.created_at >', date('Y-m-d H:i:s', time() - 30 * 86400))
            ->where($m10.' IN ('.implode(',', array_map(array($this->db, 'escape'), array_values(array_unique(array_map('strval', $mobiles10))))).')', NULL, FALSE)->order_by('e.id', 'DESC')->get()->result_array();
        foreach ($rows as $r) {
            $out[$r['m10']][] = $r;
        }
        return $out;
    }

    /** Estimates of a work order, newest first. */
    public function for_work_order($wo_id)
    {
        if (!$this->ensure_schema()) {
            return array();
        }
        $this->_base_select();
        return $this->db->where('e.work_order_id', (int) $wo_id)->order_by('e.id', 'DESC')->get()->result_array();
    }

    /** @return array rows, total */
    public function page($tab, $q, $limit, $offset)
    {
        $this->ensure_schema();
        $apply = function () use ($tab, $q) {
            $this->_base_select();
            if (isset(self::STATUSES[$tab])) {
                $this->db->where('e.status', $tab);
            }
            $q = trim((string) $q);
            if ($q !== '') {
                $digits = preg_replace('/\D/', '', $q);
                $plate = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $q));
                $this->db->group_start()->like('e.es_number', $q)->or_like('u.name', $q)
                    ->or_like("REPLACE(v.vehicle_number, ' ', '')", $plate, 'both', FALSE)->or_like('w.ro_number', $q);
                if (strlen($digits) >= 4) {
                    $this->db->or_like('u.mobile', $digits);
                }
                $this->db->group_end();
            }
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $rows = $this->db->order_by('e.id', 'DESC')->limit((int) $limit, (int) $offset)->get()->result_array();
        return array('rows' => $rows, 'total' => $total);
    }

    public function counts()
    {
        $this->ensure_schema();
        $out = array_fill_keys(array_keys(self::STATUSES), 0) + array('all' => 0);
        $rows = $this->db->select('status, COUNT(*) n', FALSE)->where('deleted_at IS NULL', NULL, FALSE)
            ->group_by('status')->get(self::T)->result_array();
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['n'];
            $out['all'] += (int) $r['n'];
        }
        return $out;
    }

    public function lines($estimate_id)
    {
        $this->ensure_schema();
        return $this->db->where('estimate_id', (int) $estimate_id)
            ->order_by('type', 'DESC')->order_by('id', 'ASC')->get(self::T_LINES)->result_array();
    }

    public function find_line($estimate_id, $line_id)
    {
        $this->ensure_schema();
        return $this->db->where('id', (int) $line_id)->where('estimate_id', (int) $estimate_id)->get(self::T_LINES)->row_array();
    }

    // ---- write ---------------------------------------------------------------

    public function next_number()
    {
        $row = $this->db->query("SELECT MAX(CAST(SUBSTRING(es_number, 3) AS UNSIGNED)) AS n FROM crm_estimates WHERE es_number LIKE 'ES%'")->row_array();
        return 'ES'.max(self::FIRST_ES, (int) ($row['n'] ?? 0) + 1);
    }

    public function create(array $d, $admin_id)
    {
        $this->ensure_schema();
        $d += array('status' => 'draft');
        $d['created_by'] = (int) $admin_id ?: NULL;
        $d['created_at'] = date('Y-m-d H:i:s');
        for ($try = 0; $try < 5; $try++) {
            $d['es_number'] = $this->next_number();
            $d['token'] = self::token();
            if ($this->db->insert(self::T, $d)) {
                return (int) $this->db->insert_id();
            }
            if ((int) $this->db->error()['code'] !== 1062) {
                break;
            }
        }
        log_message('error', '[estimates] create failed: '.$this->db->error()['message']);
        return 0;
    }

    public static function token()
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $s = '';
        for ($i = 0; $i < 24; $i++) {
            $s .= $abc[random_int(0, strlen($abc) - 1)];
        }
        return $s;
    }

    public function update($id, array $d)
    {
        $this->ensure_schema();
        $d['updated_at'] = date('Y-m-d H:i:s');
        return $this->db->where('id', (int) $id)->update(self::T, $d);
    }

    public function soft_delete($id)
    {
        return $this->update($id, array('deleted_at' => date('Y-m-d H:i:s')));
    }

    public function add_line($estimate_id, array $l, $admin_id)
    {
        $this->ensure_schema();
        $l = Crm_work_order_model::compute_line($l);
        $l['estimate_id'] = (int) $estimate_id;
        $l['created_by'] = (int) $admin_id ?: NULL;
        $l['created_at'] = date('Y-m-d H:i:s');
        $this->db->insert(self::T_LINES, $l);
        $id = (int) $this->db->insert_id();
        $this->recalc($estimate_id);
        return $id;
    }

    public function update_line($estimate_id, $line_id, array $l)
    {
        $cur = $this->find_line($estimate_id, $line_id);
        if (!$cur) {
            return FALSE;
        }
        $l = Crm_work_order_model::compute_line(array_merge($cur, $l));
        unset($l['id'], $l['estimate_id'], $l['created_at'], $l['created_by']);
        $this->db->where('id', (int) $line_id)->update(self::T_LINES, $l);
        $this->recalc($estimate_id);
        return TRUE;
    }

    public function delete_line($estimate_id, $line_id)
    {
        $this->db->where('id', (int) $line_id)->where('estimate_id', (int) $estimate_id)->delete(self::T_LINES);
        $this->recalc($estimate_id);
    }

    /** Ticks exactly these lines (others unticked). */
    public function set_selected($estimate_id, array $line_ids)
    {
        $ids = array_values(array_filter(array_map('intval', $line_ids)));
        $this->db->where('estimate_id', (int) $estimate_id)->update(self::T_LINES, array('selected' => 0));
        if ($ids) {
            $this->db->where('estimate_id', (int) $estimate_id)->where_in('id', $ids)->update(self::T_LINES, array('selected' => 1));
        }
        $this->recalc($estimate_id);
    }

    public function recalc($estimate_id)
    {
        $r = $this->db->select('COALESCE(SUM(taxable),0) sub, COALESCE(SUM(tax_amount),0) tax, COALESCE(SUM(amount),0) total', FALSE)
            ->where('estimate_id', (int) $estimate_id)->where('selected', 1)->get(self::T_LINES)->row_array();
        $this->db->where('id', (int) $estimate_id)->update(self::T, array(
            'subtotal'    => round((float) $r['sub'], 2),
            'tax_total'   => round((float) $r['tax'], 2),
            'grand_total' => round((float) $r['total'], 2),
            'updated_at'  => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * New estimate for a work order: same customer, car, advisor, odometer; the work order's
     * current lines are copied in (and stay linked, so copying back updates instead of duplicating).
     */
    public function create_from_work_order(array $wo, $admin_id)
    {
        $id = $this->create(array(
            'user_id'       => (int) $wo['user_id'],
            'vehicle_id'    => (int) $wo['vehicle_id'],
            'work_order_id' => (int) $wo['id'],
            'workshop'      => (string) $wo['workshop'],
            'advisor_id'    => (int) $wo['advisor_id'] ?: NULL,
            'odometer_km'   => $wo['odometer_km'],
            'fuel_pct'      => $wo['fuel_pct'],
            'remark'        => $wo['complaint'],
        ), $admin_id);
        if (!$id) {
            return 0;
        }
        foreach ($this->crm_work_order_model->lines($wo['id']) as $l) {
            if ($l['approval'] === 'declined') {
                continue;
            }
            $this->add_line($id, array(
                'type' => $l['type'], 'catalog_item_id' => $l['catalog_item_id'], 'name' => $l['name'], 'description' => $l['description'],
                'qty' => $l['qty'], 'rate' => $l['rate'], 'discount_pct' => $l['discount_pct'], 'tax_pct' => $l['tax_pct'],
                'tax_inclusive' => $l['tax_inclusive'], 'selected' => 1, 'wo_line_id' => (int) $l['id'],
            ), $admin_id);
        }
        return $id;
    }

    /**
     * Copies the ticked lines into the work order: linked lines are updated, new ones added,
     * and lines that were copied before but are now unticked are removed (unless already done).
     * @return array [added, updated, removed]
     */
    /**
     * Estimates of this work order with ticked items that are not on the work order yet
     * (shown on the job card, so nobody thinks they were copied).
     * @return array<int,array{id:int,es_number:string,status:string,n:int}>
     */
    public function pending_for_work_order($wo_id)
    {
        return $this->db->select('e.id, e.es_number, e.status, COUNT(l.id) AS n', FALSE)
            ->from(self::T.' e')
            ->join(self::T_LINES.' l', 'l.estimate_id = e.id AND l.selected = 1 AND l.wo_line_id IS NULL')
            ->where('e.work_order_id', (int) $wo_id)
            ->where('e.deleted_at IS NULL', NULL, FALSE)
            ->where_in('e.status', array('draft', 'sent', 'approved', 'converted'))
            ->group_by('e.id')->order_by('e.id', 'DESC')
            ->get()->result_array();
    }

    public function copy_to_work_order(array $est, $wo_id, $admin_id)
    {
        $wm = $this->crm_work_order_model;
        $wo_lines = array();
        foreach ($wm->lines($wo_id) as $wl) {
            $wo_lines[(int) $wl['id']] = $wl;
        }
        $added = $updated = $removed = 0;
        $now = date('Y-m-d H:i:s');
        foreach ($this->lines($est['id']) as $l) {
            $link = (int) $l['wo_line_id'];
            $data = array(
                'type' => $l['type'], 'catalog_item_id' => $l['catalog_item_id'], 'name' => $l['name'], 'description' => $l['description'],
                'qty' => $l['qty'], 'rate' => $l['rate'], 'discount_pct' => $l['discount_pct'], 'tax_pct' => $l['tax_pct'],
                'tax_inclusive' => $l['tax_inclusive'], 'approval' => 'approved', 'approved_at' => $now,
            );
            if ((int) $l['selected']) {
                if ($link && isset($wo_lines[$link])) {
                    $w = $wo_lines[$link];
                    $same = TRUE;
                    foreach (array('name', 'qty', 'rate', 'discount_pct', 'tax_pct', 'tax_inclusive') as $k) {
                        if ((string) (float) $w[$k] !== (string) (float) $l[$k] && (string) $w[$k] !== (string) $l[$k]) {
                            $same = FALSE;
                        }
                    }
                    if (!$same || $w['approval'] !== 'approved') {
                        unset($data['type']);
                        $wm->update_line($wo_id, $link, $data);
                        $updated++;
                    }
                } else {
                    $new = $wm->add_line($wo_id, $data, $admin_id);
                    $this->db->where('id', (int) $l['id'])->update(self::T_LINES, array('wo_line_id' => $new));
                    $added++;
                }
            } elseif ($link && isset($wo_lines[$link]) && empty($wo_lines[$link]['done_at'])) {
                $wm->delete_line($wo_id, $link);
                $this->db->where('id', (int) $l['id'])->update(self::T_LINES, array('wo_line_id' => NULL));
                $removed++;
            }
        }
        $this->update($est['id'], array('work_order_id' => (int) $wo_id, 'status' => 'converted', 'converted_at' => $now));
        $wm->log($wo_id, (int) $admin_id, 'estimate', 'Copied from estimate '.$est['es_number'].': '.$added.' added, '.$updated.' updated'.($removed ? ', '.$removed.' removed' : ''));
        return array($added, $updated, $removed);
    }
}
