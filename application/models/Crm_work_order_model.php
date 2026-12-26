<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Job cards (work orders, "RO" numbers): the car's job from check-in to delivery.
 * Customer + car are the same users / vehicles records bookings use; a job card can
 * come from a booking (booking_id) or be opened for a walk-in.
 *
 * Line amounts: base = qty x rate x (1 - discount%).
 *   GST included: amount = base, taxable = base / (1 + gst%)
 *   GST on top:   taxable = base, amount = base x (1 + gst%)
 */
class Crm_work_order_model extends CI_Model
{
    const T = 'crm_work_orders';
    const T_LINES = 'crm_work_order_lines';
    const T_TECH = 'crm_work_order_techs';
    const T_EVENTS = 'crm_work_order_events';
    const T_PHOTOS = 'crm_work_order_photos';
    const T_EST = 'crm_work_order_estimates';

    /** Line approval: approved (go ahead), pending (customer must OK first), declined (customer said no; not billed). */
    const APPROVAL = array('approved' => 'Approved', 'pending' => 'Waiting for customer', 'declined' => 'Customer said no');

    const EST_STATUS = array(
        'sent' => 'Sent, waiting', 'approved' => 'Approved', 'call_requested' => 'Customer asked for a call',
        'declined' => 'Declined', 'superseded' => 'Replaced by a newer estimate', 'failed' => 'Not delivered',
    );

    /** Photo kinds shown on the job card. */
    const PHOTO_KINDS = array('before' => 'Before', 'during' => 'During work', 'after' => 'After', 'damage' => 'Damage / issue', 'part' => 'Old part');

    /** Statuses a technician can move a job to, from => list of to. */
    const TECH_MOVES = array(
        'draft'       => array('in_progress'),
        'in_progress' => array('ready'),
        'on_hold'     => array('in_progress', 'ready'),   // old jobs only: On hold is no longer offered
    );

    /** Status => label. Order is the normal flow. */
    const STATUSES = array(
        'draft'       => 'Draft',
        'in_progress' => 'In process',
        'on_hold'     => 'On hold',
        'ready'       => 'Ready',
        'delivered'   => 'Delivered',
        'returned'    => 'Returned',
    );

    /** Allowed moves: from => list of to. */
    const MOVES = array(
        'draft'       => array('in_progress', 'returned'),
        'in_progress' => array('ready', 'returned'),
        'on_hold'     => array('in_progress', 'ready', 'returned'),   // old jobs only
        'ready'       => array('delivered', 'in_progress'),
        'delivered'   => array('in_progress'),   // reopen
        'returned'    => array('in_progress'),   // reopen
    );

    /** Tabs on the work order list. In process also holds old On hold jobs; the last tab holds returned and deleted ones. */
    const TABS = array(
        'draft'       => 'Draft',
        'in_progress' => 'In process',
        'ready'       => 'Ready',
        'delivered'   => 'Delivered',
        'closed'      => 'Returned & deleted',
    );

    /** First RO number when the CRM takes over from OkMechanic (last there was RO2237). */
    const FIRST_RO = 2238;

    protected $ready = NULL;

    public function ensure_schema()
    {
        if ($this->ready !== NULL) {
            return $this->ready;
        }
        $sql = array(
            self::T => "CREATE TABLE IF NOT EXISTS `crm_work_orders` (
  `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ro_number`            VARCHAR(20) NOT NULL,
  `booking_id`           BIGINT UNSIGNED NULL,
  `user_id`              BIGINT UNSIGNED NOT NULL,
  `vehicle_id`           BIGINT UNSIGNED NOT NULL,
  `workshop`             VARCHAR(30) NOT NULL DEFAULT '',
  `status`               ENUM('draft','in_progress','on_hold','ready','delivered','returned') NOT NULL DEFAULT 'draft',
  `booking_type`         ENUM('workshop','pickup','doorstep') NOT NULL DEFAULT 'workshop',
  `odometer_km`          INT UNSIGNED NULL,
  `fuel_pct`             TINYINT UNSIGNED NULL,
  `advisor_id`           INT UNSIGNED NULL,
  `bay`                  VARCHAR(20) NOT NULL DEFAULT '',
  `expected_delivery_at` DATETIME NULL,
  `complaint`            TEXT NULL,
  `instructions`         TEXT NULL,
  `notify_customer`      TINYINT(1) NOT NULL DEFAULT 1,
  `lpo_number`           VARCHAR(40) NOT NULL DEFAULT '',
  `lpo_date`             DATE NULL,
  `lpo_amount`           DECIMAL(12,2) NULL,
  `subtotal`             DECIMAL(12,2) NOT NULL DEFAULT 0,
  `tax_total`            DECIMAL(12,2) NOT NULL DEFAULT 0,
  `grand_total`          DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status_changed_at`    DATETIME NULL,
  `started_at`           DATETIME NULL,
  `ready_at`             DATETIME NULL,
  `delivered_at`         DATETIME NULL,
  `created_by`           INT UNSIGNED NULL,
  `created_at`           DATETIME NOT NULL,
  `updated_at`           DATETIME NULL,
  `deleted_at`           DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_wo_ro` (`ro_number`),
  KEY `idx_wo_status` (`status`, `created_at`),
  KEY `idx_wo_booking` (`booking_id`),
  KEY `idx_wo_user` (`user_id`),
  KEY `idx_wo_vehicle` (`vehicle_id`),
  KEY `idx_wo_workshop` (`workshop`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            self::T_LINES => "CREATE TABLE IF NOT EXISTS `crm_work_order_lines` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `work_order_id`   BIGINT UNSIGNED NOT NULL,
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
  `technician_id`   INT UNSIGNED NULL,
  `done_at`         DATETIME NULL,
  `done_by`         INT UNSIGNED NULL,
  `done_by_tech`    INT UNSIGNED NULL,
  `approval`        ENUM('approved','pending','declined') NOT NULL DEFAULT 'approved',
  `estimate_id`     BIGINT UNSIGNED NULL,
  `approved_at`     DATETIME NULL,
  `created_by`      INT UNSIGNED NULL,
  `created_at`      DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_wol_wo` (`work_order_id`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            self::T_TECH => "CREATE TABLE IF NOT EXISTS `crm_work_order_techs` (
  `work_order_id` BIGINT UNSIGNED NOT NULL,
  `technician_id` INT UNSIGNED NOT NULL,
  `created_at`    DATETIME NOT NULL,
  PRIMARY KEY (`work_order_id`, `technician_id`),
  KEY `idx_wot_tech` (`technician_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            self::T_EST => "CREATE TABLE IF NOT EXISTS `crm_work_order_estimates` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `work_order_id`  BIGINT UNSIGNED NOT NULL,
  `number`         SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `scope`          ENUM('pending','all') NOT NULL DEFAULT 'pending',
  `line_ids`       VARCHAR(1000) NOT NULL DEFAULT '',
  `lines_json`     MEDIUMTEXT NULL,
  `amount`         DECIMAL(12,2) NOT NULL DEFAULT 0,
  `job_total`      DECIMAL(12,2) NOT NULL DEFAULT 0,
  `summary`        VARCHAR(1000) NOT NULL DEFAULT '',
  `pdf_object`     VARCHAR(200) NOT NULL DEFAULT '',
  `phone`          VARCHAR(20) NOT NULL DEFAULT '',
  `wa_message_id`  VARCHAR(128) NULL,
  `status`         ENUM('sent','approved','call_requested','declined','superseded','failed') NOT NULL DEFAULT 'sent',
  `error`          VARCHAR(500) NOT NULL DEFAULT '',
  `sent_by`        INT UNSIGNED NULL,
  `sent_at`        DATETIME NOT NULL,
  `responded_at`   DATETIME NULL,
  `response_via`   VARCHAR(20) NOT NULL DEFAULT '',
  `responded_by`   INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `idx_woest_wo` (`work_order_id`, `id`),
  KEY `idx_woest_msg` (`wa_message_id`),
  KEY `idx_woest_phone` (`phone`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            self::T_PHOTOS => "CREATE TABLE IF NOT EXISTS `crm_work_order_photos` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `work_order_id` BIGINT UNSIGNED NOT NULL,
  `kind`          VARCHAR(20) NOT NULL DEFAULT 'during',
  `object_name`   VARCHAR(200) NOT NULL,
  `thumb_name`    VARCHAR(200) NOT NULL DEFAULT '',
  `bytes`         INT UNSIGNED NOT NULL DEFAULT 0,
  `width`         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `height`        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `caption`       VARCHAR(200) NOT NULL DEFAULT '',
  `admin_id`      INT UNSIGNED NULL,
  `technician_id` INT UNSIGNED NULL,
  `client_uid`    VARCHAR(40) NULL,
  `created_at`    DATETIME NOT NULL,
  `deleted_at`    DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_wop_uid` (`client_uid`),
  KEY `idx_wop_wo` (`work_order_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            self::T_EVENTS => "CREATE TABLE IF NOT EXISTS `crm_work_order_events` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `work_order_id` BIGINT UNSIGNED NOT NULL,
  `admin_id`      INT UNSIGNED NULL,
  `technician_id` INT UNSIGNED NULL,
  `type`          VARCHAR(30) NOT NULL,
  `detail`        VARCHAR(500) NOT NULL DEFAULT '',
  `client_uid`    VARCHAR(40) NULL,
  `created_at`    DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_woe_uid` (`client_uid`),
  KEY `idx_woe_wo` (`work_order_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        );
        $this->load->model('crm_technician_model');
        if (!$this->crm_technician_model->ensure_schema()) {
            return $this->ready = FALSE;
        }
        foreach ($sql as $table => $q) {
            if (!$this->db->table_exists($table) && !$this->db->query($q)) {
                log_message('error', '[work_orders] schema failed for '.$table.': '.$this->db->error()['message']);
                return $this->ready = FALSE;
            }
        }
        // Columns added after the first release of job cards.
        $add = array(
            array(self::T_LINES, 'done_by_tech', 'INT UNSIGNED NULL AFTER `done_by`'),
            array(self::T_LINES, 'approval', "ENUM('approved','pending','declined') NOT NULL DEFAULT 'approved' AFTER `done_by_tech`"),
            array(self::T_LINES, 'estimate_id', 'BIGINT UNSIGNED NULL AFTER `approval`'),
            array(self::T_LINES, 'approved_at', 'DATETIME NULL AFTER `estimate_id`'),
            array(self::T, 'notify_customer', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER `instructions`'),
            array(self::T, 'tags', "VARCHAR(255) NOT NULL DEFAULT '' AFTER `notify_customer`"),
            array(self::T, 'fuel_type', "VARCHAR(12) NOT NULL DEFAULT '' AFTER `fuel_pct`"),
            array(self::T, 'transmission', "VARCHAR(6) NOT NULL DEFAULT '' AFTER `fuel_type`"),
            array(self::T, 'assets', 'TEXT NULL AFTER `complaint`'),
            array(self::T, 'issues', 'TEXT NULL AFTER `assets`'),
            // Issues ticked done by the advisor: JSON list of the issue texts.
            array(self::T, 'issues_done', 'TEXT NULL AFTER `issues`'),
            array(self::T_EVENTS, 'technician_id', 'INT UNSIGNED NULL AFTER `admin_id`'),
            array(self::T_EVENTS, 'client_uid', 'VARCHAR(40) NULL AFTER `detail`, ADD UNIQUE KEY `uq_woe_uid` (`client_uid`)'),
            // Customer's full address (house / society, street, area), entered by the advisor.
            array('users', 'address', 'VARCHAR(255) NULL AFTER `city`'),
        );
        foreach ($add as $a) {
            if (!$this->db->field_exists($a[1], $a[0])) {
                $this->db->query('ALTER TABLE `'.$a[0].'` ADD COLUMN `'.$a[1].'` '.$a[2]);
            }
        }
        return $this->ready = TRUE;
    }

    // ---- read ----------------------------------------------------------------

    /** ", u.address AS customer_address" once users.address exists (added by ensure_schema). */
    public static function addr_col($db)
    {
        static $has = NULL;
        if ($has === NULL) {
            $has = $db->field_exists('address', 'users');
        }
        return $has ? ' u.address AS customer_address,' : '';
    }

    /** Save the customer's address (users.address). */
    public function set_customer_address($user_id, $address)
    {
        $this->ensure_schema();
        $address = trim(preg_replace('/[ \t]+/', ' ', (string) $address));
        $this->db->where('id', (int) $user_id)->update('users', array('address' => $address !== '' ? mb_substr($address, 0, 255) : NULL));
        return $this->db->affected_rows() >= 0;
    }

    /**
     * Fix the customer and car on a work order or estimate: name, mobile, registration, make, model.
     * Saved on the customer / car records, so every work order, estimate and invoice of theirs shows it.
     *
     * @param array $in name, mobile, vehicle_number, make_id, variant (any may be missing)
     * @return array array('error' => string|null, 'changes' => list of labels)
     */
    public function update_customer_car($user_id, $vehicle_id, array $in)
    {
        $user = $this->db->get_where('users', array('id' => (int) $user_id))->row_array();
        $car  = $vehicle_id ? $this->db->get_where('vehicles', array('id' => (int) $vehicle_id))->row_array() : NULL;
        if (!$user) {
            return array('error' => 'Customer not found.', 'changes' => array());
        }
        $u = array();
        $v = array();
        $changes = array();
        if (isset($in['name'])) {
            $name = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $in['name'])), 0, 120);
            if ($name === '') {
                return array('error' => 'Customer name cannot be empty.', 'changes' => array());
            }
            if ($name !== (string) $user['name']) { $u['name'] = $name; $changes[] = 'Customer name'; }
        }
        if (isset($in['mobile'])) {
            $m = substr(preg_replace('/\D/', '', (string) $in['mobile']), -10);
            if (!preg_match('/^[6-9]\d{9}$/', $m)) {
                return array('error' => 'Enter a valid 10-digit mobile number.', 'changes' => array());
            }
            if ($m !== (string) $user['mobile']) {
                $other = $this->db->select('id, name')->where('mobile', $m)->where('id !=', (int) $user['id'])->get('users')->row_array();
                if ($other) {
                    return array('error' => 'Mobile '.$m.' already belongs to another customer ('.$other['name'].'). Create the work order under that customer instead.', 'changes' => array());
                }
                $u['mobile'] = $m;
                $changes[] = 'Mobile';
            }
        }
        if ($car) {
            if (isset($in['vehicle_number'])) {
                $num = strtoupper(preg_replace('/\s+/', '', (string) $in['vehicle_number']));
                if ($num === '') {
                    return array('error' => 'Registration number cannot be empty.', 'changes' => array());
                }
                if ($num !== (string) $car['vehicle_number']) { $v['vehicle_number'] = mb_substr($num, 0, 20); $changes[] = 'Registration number'; }
            }
            if (isset($in['make_id']) && (int) $in['make_id'] > 0 && (int) $in['make_id'] !== (int) $car['make_id']) {
                if ($this->db->where('id', (int) $in['make_id'])->count_all_results('vehicle_makes')) {
                    $v['make_id'] = (int) $in['make_id'];
                    $changes[] = 'Make';
                }
            }
            if (isset($in['variant'])) {
                $var = mb_substr(trim((string) $in['variant']), 0, 120);
                if ($var === '') {
                    return array('error' => 'Car model cannot be empty.', 'changes' => array());
                }
                if ($var !== (string) $car['variant']) { $v['variant'] = $var; $changes[] = 'Model'; }
            }
        }
        if ($u) {
            $u['updated_at'] = date('Y-m-d H:i:s');
            $this->db->where('id', (int) $user['id'])->update('users', $u);
            // Keep the CRM contact card in step with the customer record.
            if ($this->db->table_exists('crm_contacts')) {
                $c = array();
                if (isset($u['name'])) { $c['name'] = $u['name']; }
                if (isset($u['mobile'])) { $c['mobile'] = $u['mobile']; }
                $this->db->where('user_id', (int) $user['id'])->update('crm_contacts', $c);
            }
        }
        if ($v) {
            $v['updated_at'] = date('Y-m-d H:i:s');
            $this->db->where('id', (int) $car['id'])->update('vehicles', $v);
        }
        return array('error' => NULL, 'changes' => $changes);
    }

    protected function _base_select($with_deleted = FALSE)
    {
        $this->db->select('w.*, u.name AS customer_name, u.mobile AS customer_mobile, u.email AS customer_email,'.self::addr_col($this->db).'
                           v.variant AS vehicle_variant, v.vehicle_number, m.name AS vehicle_make,
                           a.name AS advisor_name, cb.name AS created_by_name, b.reference AS booking_reference, b.status AS booking_status', FALSE)
            ->from(self::T.' w')
            ->join('users u', 'u.id = w.user_id', 'left')
            ->join('vehicles v', 'v.id = w.vehicle_id', 'left')
            ->join('vehicle_makes m', 'm.id = v.make_id', 'left')
            ->join('admin_users a', 'a.id = w.advisor_id', 'left')
            ->join('admin_users cb', 'cb.id = w.created_by', 'left')
            ->join('bookings b', 'b.id = w.booking_id', 'left');
        if (!$with_deleted) {
            $this->db->where('w.deleted_at IS NULL', NULL, FALSE);
        }
    }

    /** Invoice number, amount received and latest estimate for list rows (cards on phones). */
    protected function _money_select()
    {
        if ($this->db->table_exists('crm_invoices')) {
            $this->db->select("(SELECT i.invoice_number FROM crm_invoices i WHERE i.work_order_id = w.id AND i.status <> 'cancelled' ORDER BY i.id DESC LIMIT 1) AS invoice_number", FALSE);
        } else {
            $this->db->select("'' AS invoice_number", FALSE);
        }
        if ($this->db->table_exists('crm_payments')) {
            $this->db->select('(SELECT COALESCE(SUM(p.amount),0) FROM crm_payments p WHERE p.work_order_id = w.id AND p.voided_at IS NULL) AS received', FALSE);
        } else {
            $this->db->select('0 AS received', FALSE);
        }
        $this->db->select("(SELECT CONCAT(e.number, ':', e.status) FROM ".self::T_EST." e WHERE e.work_order_id = w.id ORDER BY e.id DESC LIMIT 1) AS estimate_info", FALSE);
    }

    /**
     * Money still to come in: billed = balances on open invoices; unbilled = work orders (not returned)
     * with no invoice yet, less anything already paid against them.
     */
    public function money_snapshot($workshop = '')
    {
        $this->ensure_schema();
        $out = array('billed' => 0.0, 'billed_n' => 0, 'unbilled' => 0.0, 'unbilled_n' => 0);
        if (!$this->db->table_exists('crm_invoices') || !$this->db->table_exists('crm_payments')) {
            return $out;
        }
        $ws = $workshop !== '' ? ' AND i.workshop = '.$this->db->escape($workshop) : '';
        $r = $this->db->query("SELECT COALESCE(SUM(i.balance),0) s, COUNT(*) n FROM crm_invoices i WHERE i.status IN ('unpaid','partly_paid')".$ws)->row_array();
        $out['billed'] = (float) $r['s'];
        $out['billed_n'] = (int) $r['n'];
        $ws = $workshop !== '' ? ' AND w.workshop = '.$this->db->escape($workshop) : '';
        $r = $this->db->query("SELECT COALESCE(SUM(GREATEST(w.grand_total - COALESCE(p.paid,0), 0)),0) s, COUNT(*) n
            FROM ".self::T." w
            LEFT JOIN (SELECT work_order_id, SUM(amount) paid FROM crm_payments WHERE voided_at IS NULL GROUP BY work_order_id) p ON p.work_order_id = w.id
            WHERE w.deleted_at IS NULL AND w.status <> 'returned' AND w.grand_total > 0
              AND NOT EXISTS (SELECT 1 FROM crm_invoices i WHERE i.work_order_id = w.id AND i.status <> 'cancelled')".$ws)->row_array();
        $out['unbilled'] = (float) $r['s'];
        $out['unbilled_n'] = (int) $r['n'];
        return $out;
    }

    /**
     * Cars in the workshop right now (work order not delivered / returned), keyed by the
     * customer's 10-digit mobile. For the WhatsApp inbox "In service" tag and filter.
     * @param string[]|null $mobiles10 only these numbers; NULL = all
     * @return array mobile10 => list of rows (id, ro_number, status, vehicle_number)
     */
    public function in_service_by_mobile($mobiles10 = NULL)
    {
        $out = array();
        if (!$this->ensure_schema() || (is_array($mobiles10) && !$mobiles10)) {
            return $out;
        }
        $m10 = "RIGHT(REPLACE(REPLACE(REPLACE(u.mobile, ' ', ''), '-', ''), '+', ''), 10)";
        $this->db->select("w.id, w.ro_number, w.status, v.vehicle_number, $m10 AS m10", FALSE)
            ->from(self::T.' w')->join('users u', 'u.id = w.user_id')->join('vehicles v', 'v.id = w.vehicle_id', 'left')
            ->where('w.deleted_at IS NULL', NULL, FALSE)->where_not_in('w.status', array('delivered', 'returned'));
        if (is_array($mobiles10)) {
            $this->db->where($m10.' IN ('.implode(',', array_map(array($this->db, 'escape'), array_values(array_unique(array_map('strval', $mobiles10))))).')', NULL, FALSE);
        }
        foreach ($this->db->order_by('w.id', 'DESC')->limit(1000)->get()->result_array() as $r) {
            $out[$r['m10']][] = $r;
        }
        return $out;
    }

    /** A customer's work orders, newest first, with invoice number and amount received. */
    public function for_user($user_id, $limit = 50)
    {
        if (!$this->ensure_schema()) {
            return array();
        }
        $this->_base_select();
        $this->_money_select();
        return $this->db->where('w.user_id', (int) $user_id)->order_by('w.id', 'DESC')->limit((int) $limit)->get()->result_array();
    }

    /** Total received against a work order (all its payments, invoiced or advance). */
    public function received($id)
    {
        if (!$this->db->table_exists('crm_payments')) {
            return 0.0;
        }
        $r = $this->db->select('COALESCE(SUM(amount),0) s', FALSE)->where('work_order_id', (int) $id)->where('voided_at IS NULL', NULL, FALSE)->get('crm_payments')->row_array();
        return (float) $r['s'];
    }

    /** Tags already used on work orders, most used first (suggestions when tagging). */
    public function tag_suggestions($limit = 30)
    {
        $this->ensure_schema();
        $count = array();
        foreach ($this->db->select('tags')->where('tags <>', '')->order_by('id', 'DESC')->limit(3000)->get(self::T)->result_array() as $r) {
            foreach (self::split_tags($r['tags']) as $t) {
                $count[$t] = ($count[$t] ?? 0) + 1;
            }
        }
        arsort($count);
        return array_slice(array_keys($count), 0, $limit);
    }

    public static function split_tags($s)
    {
        $out = array();
        foreach (preg_split('/\s*,\s*/', trim((string) $s)) as $t) {
            $t = trim(preg_replace('/\s+/', ' ', $t));
            if ($t !== '' && !in_array(mb_strtolower($t), array_map('mb_strtolower', $out), TRUE)) {
                $out[] = mb_substr($t, 0, 30);
            }
        }
        return array_slice($out, 0, 8);
    }

    /**
     * Assets (things the customer left in the car) and Issues (what the customer says is broken
     * or needs testing): plain text, one item per line.
     */
    public static function split_list($s)
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $s)), 'strlen'));
    }

    /** Issue texts ticked done (crm_work_orders.issues_done, JSON). */
    public static function issues_done(array $wo)
    {
        $d = json_decode((string) ($wo['issues_done'] ?? ''), TRUE);
        return is_array($d) ? array_values(array_filter(array_map('strval', $d), 'strlen')) : array();
    }

    public static function join_list(array $items)
    {
        $items = array_slice(array_values(array_filter(array_map(function ($t) { return mb_substr(trim(preg_replace('/\s+/', ' ', (string) $t)), 0, 200); }, $items), 'strlen')), 0, 50);
        return $items ? implode("\n", $items) : NULL;
    }

    public static function join_tags($s)
    {
        return mb_substr(implode(', ', self::split_tags($s)), 0, 255);
    }

    public function find($id)
    {
        $this->ensure_schema();
        $this->_base_select();
        return $this->db->where('w.id', (int) $id)->get()->row_array();
    }

    public function find_open_for_booking($booking_id)
    {
        $this->ensure_schema();
        return $this->db->select('id, ro_number, status')->where('booking_id', (int) $booking_id)
            ->where('deleted_at IS NULL', NULL, FALSE)->order_by('id', 'DESC')->limit(1)
            ->get(self::T)->row_array();
    }

    /** Open job card for this car (anything not delivered / returned). */
    /** Fuel type and transmission from the car's most recent work order (for prefilling). */
    public function last_car_specs($vehicle_id)
    {
        $this->ensure_schema();
        $row = $this->db->select('fuel_type, transmission')->where('vehicle_id', (int) $vehicle_id)
            ->where('deleted_at IS NULL', NULL, FALSE)->where("(fuel_type <> '' OR transmission <> '')", NULL, FALSE)
            ->order_by('id', 'DESC')->limit(1)->get(self::T)->row_array();
        return $row ?: array('fuel_type' => '', 'transmission' => '');
    }

    public function find_open_for_vehicle($vehicle_id)
    {
        $this->ensure_schema();
        return $this->db->select('id, ro_number, status')->where('vehicle_id', (int) $vehicle_id)
            ->where_not_in('status', array('delivered', 'returned'))
            ->where('deleted_at IS NULL', NULL, FALSE)->order_by('id', 'DESC')->limit(1)
            ->get(self::T)->row_array();
    }

    /**
     * @param string $tab status key or 'open' (not delivered/returned) or 'all'
     * @return array rows, total
     */
    public function page($tab, $workshop, $q, $limit, $offset)
    {
        $this->ensure_schema();
        $apply = function () use ($tab, $workshop, $q) {
            $this->_base_select($tab === 'closed');
            if ($tab === 'closed') {
                $this->db->group_start()->where('w.status', 'returned')->or_where('w.deleted_at IS NOT NULL', NULL, FALSE)->group_end();
            } elseif ($tab === 'in_progress') {
                $this->db->where_in('w.status', array('in_progress', 'on_hold'));
            } elseif ($tab === 'open') {
                $this->db->where_not_in('w.status', array('delivered', 'returned'));
            } elseif (isset(self::STATUSES[$tab])) {
                $this->db->where('w.status', $tab);
            }
            if ($workshop !== '') {
                $this->db->where('w.workshop', $workshop);
            }
            $q = trim((string) $q);
            if ($q !== '') {
                $digits = preg_replace('/\D/', '', $q);
                $plate = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $q));
                $this->db->group_start()
                    ->like('w.ro_number', $q)
                    ->or_like('u.name', $q)
                    ->or_like("REPLACE(v.vehicle_number, ' ', '')", $plate, 'both', FALSE)
                    ->or_like('w.tags', $q);
                if (strlen($digits) >= 4) {
                    $this->db->or_like('u.mobile', $digits);
                }
                $this->db->group_end();
            }
        };
        $apply();
        $total = (int) $this->db->count_all_results();
        $apply();
        $this->_money_select();
        $this->db->order_by('w.id', 'DESC');
        $rows = $this->db->limit((int) $limit, (int) $offset)->get()->result_array();
        return array('rows' => $rows, 'total' => $total);
    }

    /** status => count (+ open, all), for one workshop or all. */
    public function counts($workshop = '')
    {
        $this->ensure_schema();
        $out = array_fill_keys(array_keys(self::STATUSES), 0) + array_fill_keys(array_keys(self::TABS), 0) + array('open' => 0, 'all' => 0);
        $this->db->select('status, deleted_at IS NOT NULL AS gone, COUNT(*) n', FALSE);
        if ($workshop !== '') {
            $this->db->where('workshop', $workshop);
        }
        foreach ($this->db->group_by(array('status', 'gone'))->get(self::T)->result_array() as $r) {
            $n = (int) $r['n'];
            if ((int) $r['gone'] || $r['status'] === 'returned') {
                $out['closed'] += $n;
            }
            if ((int) $r['gone']) {
                continue;
            }
            $out[$r['status']] += $n;
            $out['all'] += $n;
            if (!in_array($r['status'], array('delivered', 'returned'), TRUE)) {
                $out['open'] += $n;
            }
        }
        $out['in_progress'] += $out['on_hold'];
        return $out;
    }

    public function lines($work_order_id)
    {
        $this->ensure_schema();
        return $this->db->select('l.*, t.name AS technician_name, dt.name AS done_by_tech_name', FALSE)
            ->from(self::T_LINES.' l')->join('crm_technicians t', 't.id = l.technician_id', 'left')
            ->join('crm_technicians dt', 'dt.id = l.done_by_tech', 'left')
            ->where('l.work_order_id', (int) $work_order_id)
            ->order_by('l.type', 'DESC')->order_by('l.id', 'ASC')->get()->result_array();
    }

    public function find_line($work_order_id, $line_id)
    {
        $this->ensure_schema();
        return $this->db->where('id', (int) $line_id)->where('work_order_id', (int) $work_order_id)
            ->get(self::T_LINES)->row_array();
    }

    /** @return array of technician rows (id, name) */
    public function technicians($work_order_id)
    {
        $this->ensure_schema();
        return $this->db->select('c.id, c.name')->from(self::T_TECH.' t')->join('crm_technicians c', 'c.id = t.technician_id')
            ->where('t.work_order_id', (int) $work_order_id)->order_by('c.name', 'ASC')->get()->result_array();
    }

    public function events($work_order_id, $limit = 100)
    {
        $this->ensure_schema();
        return $this->db->select('e.*, a.name AS admin_name, c.name AS tech_name', FALSE)->from(self::T_EVENTS.' e')
            ->join('admin_users a', 'a.id = e.admin_id', 'left')
            ->join('crm_technicians c', 'c.id = e.technician_id', 'left')
            ->where('e.type !=', 'sync')
            ->where('e.work_order_id', (int) $work_order_id)->order_by('e.id', 'DESC')->limit((int) $limit)
            ->get()->result_array();
    }

    /** Past job cards of the same car (newest first), for the car's history panel. */
    public function history_for_vehicle($vehicle_id, $except_id = 0, $limit = 10)
    {
        $this->ensure_schema();
        return $this->db->select('id, ro_number, status, grand_total, created_at, delivered_at, odometer_km')
            ->where('vehicle_id', (int) $vehicle_id)->where('id !=', (int) $except_id)
            ->where('deleted_at IS NULL', NULL, FALSE)->order_by('id', 'DESC')->limit((int) $limit)
            ->get(self::T)->result_array();
    }

    // ---- write ---------------------------------------------------------------

    /** Next RO number: max used + 1, never below FIRST_RO. */
    public function next_ro_number()
    {
        $this->ensure_schema();
        $row = $this->db->query("SELECT MAX(CAST(SUBSTRING(ro_number, 3) AS UNSIGNED)) AS n FROM crm_work_orders WHERE ro_number LIKE 'RO%'")->row_array();
        $n = max(self::FIRST_RO, (int) ($row['n'] ?? 0) + 1);
        return 'RO'.$n;
    }

    public function create(array $d, $admin_id)
    {
        $this->ensure_schema();
        $now = date('Y-m-d H:i:s');
        $d += array('status' => 'draft');
        $d['created_by'] = (int) $admin_id ?: NULL;
        $d['created_at'] = $now;
        $d['status_changed_at'] = $now;
        for ($try = 0; $try < 5; $try++) {
            $d['ro_number'] = $this->next_ro_number();
            if ($this->db->insert(self::T, $d)) {
                $id = (int) $this->db->insert_id();
                $this->log($id, $admin_id, 'created', 'Work order '.$d['ro_number'].' opened');
                return $id;
            }
            // Duplicate RO from a parallel save: try the next number.
            if ((int) $this->db->error()['code'] !== 1062) {
                break;
            }
        }
        log_message('error', '[work_orders] create failed: '.$this->db->error()['message']);
        return 0;
    }

    public function update($id, array $d)
    {
        $this->ensure_schema();
        $d['updated_at'] = date('Y-m-d H:i:s');
        return $this->db->where('id', (int) $id)->update(self::T, $d);
    }

    public function set_technicians($id, array $tech_ids)
    {
        $this->ensure_schema();
        $tech_ids = array_values(array_unique(array_filter(array_map('intval', $tech_ids))));
        $this->db->where('work_order_id', (int) $id)->delete(self::T_TECH);
        $now = date('Y-m-d H:i:s');
        foreach ($tech_ids as $tid) {
            $this->db->insert(self::T_TECH, array('work_order_id' => (int) $id, 'technician_id' => $tid, 'created_at' => $now));
        }
        return $tech_ids;
    }

    /** Fills taxable / tax_amount / amount from qty, rate, discount, tax. */
    public static function compute_line(array $l)
    {
        $qty = max(0, (float) ($l['qty'] ?? 1));
        $rate = max(0, (float) ($l['rate'] ?? 0));
        $disc = min(100, max(0, (float) ($l['discount_pct'] ?? 0)));
        $tax = max(0, (float) ($l['tax_pct'] ?? 0));
        $base = $qty * $rate * (1 - $disc / 100);
        if (!empty($l['tax_inclusive'])) {
            $taxable = $tax > 0 ? $base / (1 + $tax / 100) : $base;
            $amount = $base;
        } else {
            $taxable = $base;
            $amount = $base * (1 + $tax / 100);
        }
        $l['taxable'] = round($taxable, 2);
        $l['amount'] = round($amount, 2);
        $l['tax_amount'] = round($amount - $taxable, 2);
        return $l;
    }

    public function add_line($work_order_id, array $l, $admin_id)
    {
        $this->ensure_schema();
        $l = self::compute_line($l);
        $l['work_order_id'] = (int) $work_order_id;
        $l['created_by'] = (int) $admin_id ?: NULL;
        $l['created_at'] = date('Y-m-d H:i:s');
        $this->db->insert(self::T_LINES, $l);
        $id = (int) $this->db->insert_id();
        $this->recalc($work_order_id);
        return $id;
    }

    public function update_line($work_order_id, $line_id, array $l)
    {
        $this->ensure_schema();
        $cur = $this->find_line($work_order_id, $line_id);
        if (!$cur) {
            return FALSE;
        }
        $l = self::compute_line(array_merge($cur, $l));
        unset($l['id'], $l['work_order_id'], $l['created_at'], $l['created_by'], $l['technician_name'], $l['done_by_tech_name']);
        if (isset($l['approval']) && !isset(self::APPROVAL[$l['approval']])) {
            unset($l['approval']);
        }
        $this->db->where('id', (int) $line_id)->update(self::T_LINES, $l);
        $this->recalc($work_order_id);
        return TRUE;
    }

    public function delete_line($work_order_id, $line_id)
    {
        $this->ensure_schema();
        $this->db->where('id', (int) $line_id)->where('work_order_id', (int) $work_order_id)->delete(self::T_LINES);
        $this->recalc($work_order_id);
        return $this->db->affected_rows() >= 0;
    }

    public function set_line_done($work_order_id, $line_id, $done, $admin_id, $tech_id = NULL)
    {
        $this->ensure_schema();
        return $this->db->where('id', (int) $line_id)->where('work_order_id', (int) $work_order_id)
            ->update(self::T_LINES, $done
                ? array('done_at' => date('Y-m-d H:i:s'), 'done_by' => (int) $admin_id ?: NULL, 'done_by_tech' => (int) $tech_id ?: NULL)
                : array('done_at' => NULL, 'done_by' => NULL, 'done_by_tech' => NULL));
    }

    public function recalc($work_order_id)
    {
        $r = $this->db->select('COALESCE(SUM(taxable),0) sub, COALESCE(SUM(tax_amount),0) tax, COALESCE(SUM(amount),0) total', FALSE)
            ->where('work_order_id', (int) $work_order_id)->where('approval !=', 'declined')->get(self::T_LINES)->row_array();
        $this->db->where('id', (int) $work_order_id)->update(self::T, array(
            'subtotal'    => round((float) $r['sub'], 2),
            'tax_total'   => round((float) $r['tax'], 2),
            'grand_total' => round((float) $r['total'], 2),
            'updated_at'  => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * Move to a new status if the move is allowed. Stamps started / ready / delivered times.
     * @return bool
     */
    public function set_status($id, $to, $admin_id, $note = '', $tech_id = NULL)
    {
        $wo = $this->find($id);
        if (!$wo || !in_array($to, self::MOVES[$wo['status']] ?? array(), TRUE)) {
            return FALSE;
        }
        $now = date('Y-m-d H:i:s');
        $d = array('status' => $to, 'status_changed_at' => $now);
        if ($to === 'in_progress' && empty($wo['started_at'])) {
            $d['started_at'] = $now;
        }
        if ($to === 'ready') {
            $d['ready_at'] = $now;
        }
        if ($to === 'delivered') {
            $d['delivered_at'] = $now;
        }
        $this->update($id, $d);
        $reopen = in_array($wo['status'], array('delivered', 'returned'), TRUE);
        $this->log($id, $admin_id, 'status', ($reopen ? 'Reopened: ' : '').self::STATUSES[$wo['status']].' → '.self::STATUSES[$to].($note !== '' ? ' ('.$note.')' : ''), $tech_id);
        return TRUE;
    }

    public function soft_delete($id)
    {
        return $this->update($id, array('deleted_at' => date('Y-m-d H:i:s')));
    }

    /**
     * Activity entry. $client_uid makes a phone's retried action count once.
     * @return bool FALSE when that client_uid was already logged
     */
    public function log($work_order_id, $admin_id, $type, $detail, $tech_id = NULL, $client_uid = NULL)
    {
        $this->ensure_schema();
        $row = array(
            'work_order_id' => (int) $work_order_id,
            'admin_id'      => (int) $admin_id ?: NULL,
            'technician_id' => (int) $tech_id ?: NULL,
            'type'          => mb_substr((string) $type, 0, 30),
            'detail'        => mb_substr((string) $detail, 0, 500),
            'client_uid'    => $client_uid !== NULL && $client_uid !== '' ? mb_substr((string) $client_uid, 0, 40) : NULL,
            'created_at'    => date('Y-m-d H:i:s'),
        );
        if ($row['client_uid'] !== NULL && $this->uid_seen($row['client_uid'])) {
            return FALSE;
        }
        return (bool) $this->db->insert(self::T_EVENTS, $row);
    }

    public function uid_seen($client_uid)
    {
        $this->ensure_schema();
        return (bool) $this->db->select('id')->where('client_uid', (string) $client_uid)->limit(1)->get(self::T_EVENTS)->row_array();
    }

    // ---- customer approval / estimates -----------------------------------------

    /** Sets approval on lines; approving stamps approved_at. @param array $line_ids */
    public function set_approval($work_order_id, array $line_ids, $approval)
    {
        $this->ensure_schema();
        $line_ids = array_values(array_filter(array_map('intval', $line_ids)));
        if (!$line_ids || !isset(self::APPROVAL[$approval])) {
            return 0;
        }
        $d = array('approval' => $approval, 'approved_at' => $approval === 'approved' ? date('Y-m-d H:i:s') : NULL);
        $this->db->where('work_order_id', (int) $work_order_id)->where_in('id', $line_ids)->update(self::T_LINES, $d);
        $n = $this->db->affected_rows();
        $this->recalc($work_order_id);
        return $n;
    }

    public function pending_lines($work_order_id)
    {
        return array_values(array_filter($this->lines($work_order_id), function ($l) { return $l['approval'] === 'pending'; }));
    }

    public function estimates($work_order_id)
    {
        $this->ensure_schema();
        return $this->db->select('e.*, a.name AS sent_by_name, r.name AS responded_by_name', FALSE)->from(self::T_EST.' e')
            ->join('admin_users a', 'a.id = e.sent_by', 'left')->join('admin_users r', 'r.id = e.responded_by', 'left')
            ->where('e.work_order_id', (int) $work_order_id)->order_by('e.id', 'DESC')->get()->result_array();
    }

    public function find_estimate($id)
    {
        $this->ensure_schema();
        return $this->db->where('id', (int) $id)->get(self::T_EST)->row_array();
    }

    /** @return int new estimate id (earlier open estimates of this job are marked superseded) */
    public function add_estimate(array $d)
    {
        $this->ensure_schema();
        $wo_id = (int) $d['work_order_id'];
        $n = (int) $this->db->select('COALESCE(MAX(number),0) n', FALSE)->where('work_order_id', $wo_id)->get(self::T_EST)->row()->n;
        $this->db->where('work_order_id', $wo_id)->where_in('status', array('sent', 'call_requested'))
            ->update(self::T_EST, array('status' => 'superseded'));
        $d['number'] = $n + 1;
        $d['sent_at'] = date('Y-m-d H:i:s');
        $this->db->insert(self::T_EST, $d);
        return (int) $this->db->insert_id();
    }

    public function update_estimate($id, array $d)
    {
        $this->ensure_schema();
        return $this->db->where('id', (int) $id)->update(self::T_EST, $d);
    }

    /**
     * The open estimate a WhatsApp reply belongs to: by the replied-to message id, else the
     * latest one sent to that number in the last 3 days.
     */
    public function estimate_for_reply($phone_e164, $context_message_id)
    {
        $this->ensure_schema();
        if ($context_message_id !== '') {
            $e = $this->db->where('wa_message_id', $context_message_id)->get(self::T_EST)->row_array();
            if ($e) {
                return $e;
            }
        }
        $last10 = substr(preg_replace('/\D/', '', (string) $phone_e164), -10);
        if (strlen($last10) !== 10) {
            return NULL;
        }
        return $this->db->like('phone', $last10, 'before')->where_in('status', array('sent', 'call_requested'))
            ->where('sent_at >', date('Y-m-d H:i:s', time() - 3 * 86400))
            ->order_by('id', 'DESC')->limit(1)->get(self::T_EST)->row_array();
    }

    // ---- photos --------------------------------------------------------------

    public function photos($work_order_id)
    {
        $this->ensure_schema();
        return $this->db->select('p.*, a.name AS admin_name, c.name AS tech_name', FALSE)->from(self::T_PHOTOS.' p')
            ->join('admin_users a', 'a.id = p.admin_id', 'left')
            ->join('crm_technicians c', 'c.id = p.technician_id', 'left')
            ->where('p.work_order_id', (int) $work_order_id)->where('p.deleted_at IS NULL', NULL, FALSE)
            ->order_by('p.id', 'ASC')->get()->result_array();
    }

    public function find_photo($id)
    {
        $this->ensure_schema();
        return $this->db->where('id', (int) $id)->where('deleted_at IS NULL', NULL, FALSE)->get(self::T_PHOTOS)->row_array();
    }

    public function find_photo_by_uid($client_uid)
    {
        $this->ensure_schema();
        return $this->db->where('client_uid', (string) $client_uid)->get(self::T_PHOTOS)->row_array();
    }

    public function add_photo(array $d)
    {
        $this->ensure_schema();
        $d['created_at'] = date('Y-m-d H:i:s');
        return $this->db->insert(self::T_PHOTOS, $d) ? (int) $this->db->insert_id() : 0;
    }

    public function delete_photo($id)
    {
        $this->ensure_schema();
        return $this->db->where('id', (int) $id)->update(self::T_PHOTOS, array('deleted_at' => date('Y-m-d H:i:s')));
    }

    /** id => photo count, for job lists. */
    public function photo_counts(array $ids)
    {
        $out = array();
        if (!$ids) {
            return $out;
        }
        $rows = $this->db->select('work_order_id, COUNT(*) n', FALSE)->where_in('work_order_id', array_map('intval', $ids))
            ->where('deleted_at IS NULL', NULL, FALSE)->group_by('work_order_id')->get(self::T_PHOTOS)->result_array();
        foreach ($rows as $r) {
            $out[(int) $r['work_order_id']] = (int) $r['n'];
        }
        return $out;
    }

    // ---- technician phone ----------------------------------------------------

    /**
     * Open jobs for the technician app.
     * @param string $scope mine (assigned to them) | workshop (their workshop, or all if none set)
     */
    public function jobs_for_technician(array $tech, $scope = 'mine')
    {
        $this->ensure_schema();
        $this->_base_select();
        $this->db->select("(SELECT COUNT(*) FROM crm_work_order_lines l WHERE l.work_order_id = w.id AND l.approval != 'declined') AS line_count,
                           (SELECT COUNT(*) FROM crm_work_order_lines l WHERE l.work_order_id = w.id AND l.approval != 'declined' AND l.done_at IS NOT NULL) AS done_count,
                           (SELECT COUNT(*) FROM crm_work_order_lines l WHERE l.work_order_id = w.id AND l.approval = 'pending') AS waiting_count", FALSE)
            ->where_in('w.status', array('draft', 'in_progress', 'on_hold', 'ready'));
        if ($scope === 'mine') {
            $tid = (int) $tech['id'];
            $this->db->where("(EXISTS (SELECT 1 FROM crm_work_order_techs t WHERE t.work_order_id = w.id AND t.technician_id = {$tid})
                              OR EXISTS (SELECT 1 FROM crm_work_order_lines l WHERE l.work_order_id = w.id AND l.technician_id = {$tid}))", NULL, FALSE);
        } elseif ((string) $tech['workshop'] !== '') {
            $this->db->where('w.workshop', $tech['workshop']);
        }
        return $this->db->order_by("FIELD(w.status, 'in_progress', 'draft', 'on_hold', 'ready')", '', FALSE)
            ->order_by('w.expected_delivery_at IS NULL', '', FALSE)->order_by('w.expected_delivery_at', 'ASC')
            ->order_by('w.id', 'DESC')->limit(60)->get()->result_array();
    }

    /** Whether the technician may open this job: assigned, or it is at their workshop (or they have none). */
    public function technician_can_see(array $tech, array $wo)
    {
        if ((string) $tech['workshop'] === '' || (string) $wo['workshop'] === (string) $tech['workshop'] || (string) $wo['workshop'] === '') {
            return TRUE;
        }
        return in_array((int) $tech['id'], array_map('intval', array_column($this->technicians($wo['id']), 'id')), TRUE);
    }
}
