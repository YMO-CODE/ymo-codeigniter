<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Check-in inspection on a work order: a list of points grouped in sections, each marked
 * OK (green), Soon (amber, keep an eye on it) or Now (red, needs repair now), with an optional note.
 *
 * The point list lives in crm_inspection_points and can be edited (Team & settings → Inspection points).
 * Each inspection copies the active points when it starts, so later edits never change an old report.
 * The customer sees a read-only report at www…/check/<token>.
 */
class Crm_inspection_model extends CI_Model
{
    const T_POINTS = 'crm_inspection_points';
    const T = 'crm_inspections';
    const T_ITEMS = 'crm_inspection_items';

    /** rating key => label shown to staff and customers */
    const RATINGS = array(
        'ok'   => 'OK',
        'soon' => 'Needs attention soon',
        'now'  => 'Needs repair now',
        'na'   => 'Not applicable',
    );

    /** Starting list: 8 sections, 75 points. Edit it on the Inspection points page. */
    const DEFAULT_POINTS = array(
        'Exterior & body' => array(
            'Front bumper', 'Rear bumper', 'Bonnet', 'Roof', 'Left side doors & panels', 'Right side doors & panels',
            'Windshield (front glass)', 'Rear glass', 'Side mirrors', 'Paint, scratches & dents',
        ),
        'Lights & electricals' => array(
            'Headlamps (low & high beam)', 'Tail lamps', 'Brake lamps', 'Indicators & hazard lamps', 'Fog lamps',
            'Reverse lamp', 'Number plate lamp', 'Horn', 'Battery & terminals', 'Wipers & washer',
        ),
        'Interior & controls' => array(
            'Dashboard warning lights', 'Instrument cluster & gauges', 'AC cooling', 'AC blower & vents', 'Power windows',
            'Central locking & remote', 'Seats & seat belts', 'Music system / infotainment', 'Cabin lights', 'Ignition & steering lock',
        ),
        'Engine bay' => array(
            'Engine oil level & condition', 'Coolant level', 'Brake fluid level', 'Power steering fluid', 'Washer fluid',
            'Drive belts', 'Hoses & pipes', 'Air filter', 'Engine mounts', 'Oil or coolant leaks',
        ),
        'Brakes' => array(
            'Front brake pads', 'Rear brake pads / shoes', 'Front brake discs', 'Rear discs / drums',
            'Handbrake', 'Brake pedal feel', 'Brake hoses & lines', 'ABS warning',
        ),
        'Steering & suspension' => array(
            'Steering play', 'Steering rack boots', 'Tie rod ends', 'Ball joints', 'Front shock absorbers',
            'Rear shock absorbers', 'Suspension bushes', 'Stabiliser links', 'Wheel bearings (noise)',
        ),
        'Tyres & wheels' => array(
            'Front left tyre', 'Front right tyre', 'Rear left tyre', 'Rear right tyre', 'Spare tyre',
            'Tyre pressure', 'Uneven tyre wear (alignment)', 'Wheel rims', 'Wheel nuts & locking nut', 'Jack & tool kit',
        ),
        'Underbody & road test' => array(
            'Clutch', 'Gear shifting', 'Gearbox oil leaks', 'Exhaust & silencer', 'Underbody damage & rust',
            'CV joints & boots', 'Engine noise & vibration on drive', 'Car pulls to one side',
        ),
    );

    protected $schema_ok = NULL;

    public function ensure_schema()
    {
        if ($this->schema_ok !== NULL) {
            return $this->schema_ok;
        }
        $tables = array(
            self::T_POINTS => "CREATE TABLE IF NOT EXISTS `".self::T_POINTS."` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `section` VARCHAR(80) NOT NULL,
                `label` VARCHAR(160) NOT NULL,
                `sort` INT NOT NULL DEFAULT 0,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL,
                `updated_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                KEY `idx_active_sort` (`active`, `sort`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            self::T => "CREATE TABLE IF NOT EXISTS `".self::T."` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `work_order_id` INT UNSIGNED NOT NULL,
                `token` CHAR(24) NOT NULL,
                `status` VARCHAR(10) NOT NULL DEFAULT 'draft',
                `notes` TEXT NULL,
                `created_by` INT UNSIGNED NULL,
                `completed_by` INT UNSIGNED NULL,
                `completed_at` DATETIME NULL,
                `sent_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL,
                `updated_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_token` (`token`),
                KEY `idx_wo` (`work_order_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            self::T_ITEMS => "CREATE TABLE IF NOT EXISTS `".self::T_ITEMS."` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `inspection_id` INT UNSIGNED NOT NULL,
                `point_id` INT UNSIGNED NULL,
                `section` VARCHAR(80) NOT NULL,
                `label` VARCHAR(160) NOT NULL,
                `sort` INT NOT NULL DEFAULT 0,
                `rating` VARCHAR(5) NULL,
                `note` VARCHAR(255) NULL,
                PRIMARY KEY (`id`),
                KEY `idx_insp` (`inspection_id`, `sort`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        );
        $ok = TRUE;
        foreach ($tables as $t => $sql) {
            if (!$this->db->table_exists($t) && !$this->db->query($sql)) {
                $ok = FALSE;
            }
        }
        if ($ok && (int) $this->db->count_all(self::T_POINTS) === 0) {
            $this->_seed_points();
        }
        return $this->schema_ok = $ok;
    }

    protected function _seed_points()
    {
        $rows = array();
        $sort = 0;
        $now = date('Y-m-d H:i:s');
        foreach (self::DEFAULT_POINTS as $section => $labels) {
            foreach ($labels as $label) {
                $sort += 10;
                $rows[] = array('section' => $section, 'label' => $label, 'sort' => $sort, 'active' => 1, 'created_at' => $now);
            }
        }
        $this->db->insert_batch(self::T_POINTS, $rows);
    }

    // ---- point list -----------------------------------------------------------------

    public function points($active_only = TRUE)
    {
        $this->ensure_schema();
        if ($active_only) {
            $this->db->where('active', 1);
        }
        return $this->db->order_by('sort', 'ASC')->order_by('id', 'ASC')->get(self::T_POINTS)->result_array();
    }

    /** Sections in their current order (first point's sort decides). */
    public function sections()
    {
        $out = array();
        foreach ($this->points(FALSE) as $p) {
            $out[$p['section']] = TRUE;
        }
        return array_keys($out);
    }

    public function find_point($id)
    {
        $this->ensure_schema();
        return $this->db->where('id', (int) $id)->get(self::T_POINTS)->row_array();
    }

    public function save_point($id, $section, $label, $active)
    {
        $this->ensure_schema();
        $section = mb_substr(trim((string) $section), 0, 80);
        $label = mb_substr(trim((string) $label), 0, 160);
        if ($section === '' || $label === '') {
            return FALSE;
        }
        $now = date('Y-m-d H:i:s');
        if ($id) {
            return $this->db->where('id', (int) $id)->update(self::T_POINTS, array(
                'section' => $section, 'label' => $label, 'active' => $active ? 1 : 0, 'updated_at' => $now,
            ));
        }
        // New point goes to the end of its section (or the end of the list for a new section).
        $max = $this->db->select_max('sort')->where('section', $section)->get(self::T_POINTS)->row_array();
        $sort = $max && $max['sort'] !== NULL ? (int) $max['sort'] + 1 : (int) ($this->db->select_max('sort')->get(self::T_POINTS)->row()->sort ?? 0) + 10;
        return $this->db->insert(self::T_POINTS, array(
            'section' => $section, 'label' => $label, 'sort' => $sort, 'active' => 1, 'created_at' => $now,
        ));
    }

    /** Move a point up or down within its section. */
    public function move_point($id, $dir)
    {
        $p = $this->find_point($id);
        if (!$p) {
            return;
        }
        $q = $this->db->where('section', $p['section'])
            ->where('sort '.($dir === 'up' ? '<' : '>'), (int) $p['sort'])
            ->order_by('sort', $dir === 'up' ? 'DESC' : 'ASC')->limit(1)->get(self::T_POINTS)->row_array();
        if ($q) {
            $this->db->where('id', (int) $p['id'])->update(self::T_POINTS, array('sort' => (int) $q['sort']));
            $this->db->where('id', (int) $q['id'])->update(self::T_POINTS, array('sort' => (int) $p['sort']));
        }
    }

    // ---- inspections ----------------------------------------------------------------

    public function for_work_order($work_order_id)
    {
        if (!$this->ensure_schema()) {
            return NULL;
        }
        return $this->db->where('work_order_id', (int) $work_order_id)->order_by('id', 'DESC')->limit(1)
            ->get(self::T)->row_array();
    }

    public function find($id)
    {
        $this->ensure_schema();
        return $this->db->where('id', (int) $id)->get(self::T)->row_array();
    }

    public function find_by_token($token)
    {
        if (!preg_match('/^[A-Za-z0-9]{24}$/', (string) $token) || !$this->ensure_schema()) {
            return NULL;
        }
        return $this->db->where('token', $token)->get(self::T)->row_array();
    }

    /** Starts an inspection for the work order with a copy of today's active points. */
    public function start($work_order_id, $admin_id)
    {
        $this->ensure_schema();
        $points = $this->points(TRUE);
        $now = date('Y-m-d H:i:s');
        $this->db->trans_start();
        $this->db->insert(self::T, array(
            'work_order_id' => (int) $work_order_id,
            'token'         => $this->_token(),
            'status'        => 'draft',
            'created_by'    => (int) $admin_id ?: NULL,
            'created_at'    => $now,
        ));
        $id = (int) $this->db->insert_id();
        $rows = array();
        foreach ($points as $p) {
            $rows[] = array('inspection_id' => $id, 'point_id' => (int) $p['id'], 'section' => $p['section'],
                'label' => $p['label'], 'sort' => (int) $p['sort']);
        }
        if ($rows) {
            $this->db->insert_batch(self::T_ITEMS, $rows);
        }
        $this->db->trans_complete();
        return $this->db->trans_status() ? $id : 0;
    }

    public function items($inspection_id)
    {
        $this->ensure_schema();
        return $this->db->where('inspection_id', (int) $inspection_id)->order_by('sort', 'ASC')->order_by('id', 'ASC')
            ->get(self::T_ITEMS)->result_array();
    }

    /** @return array section => items */
    public static function by_section(array $items)
    {
        $out = array();
        foreach ($items as $it) {
            $out[$it['section']][] = $it;
        }
        return $out;
    }

    /** @return array ok, soon, now, na, unchecked, total */
    public static function counts(array $items)
    {
        $c = array('ok' => 0, 'soon' => 0, 'now' => 0, 'na' => 0, 'unchecked' => 0, 'total' => count($items));
        foreach ($items as $it) {
            $r = (string) $it['rating'];
            if (isset(self::RATINGS[$r])) {
                $c[$r]++;
            } else {
                $c['unchecked']++;
            }
        }
        return $c;
    }

    /**
     * Saves ratings and notes. Only items of this inspection are touched.
     * @param array $ratings item_id => ok|soon|now|na|'' ('' clears)
     * @param array $notes item_id => text
     */
    public function save_items($inspection_id, array $ratings, array $notes)
    {
        $ids = array_column($this->db->select('id')->where('inspection_id', (int) $inspection_id)->get(self::T_ITEMS)->result_array(), 'id');
        $ids = array_flip(array_map('intval', $ids));
        $batch = array();
        foreach ($ratings + $notes as $item_id => $_) {
            $item_id = (int) $item_id;
            if (!isset($ids[$item_id])) {
                continue;
            }
            $row = array('id' => $item_id);
            if (array_key_exists($item_id, $ratings)) {
                $r = (string) $ratings[$item_id];
                $row['rating'] = isset(self::RATINGS[$r]) ? $r : NULL;
            }
            if (array_key_exists($item_id, $notes)) {
                $n = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $notes[$item_id])), 0, 255);
                $row['note'] = $n === '' ? NULL : $n;
            }
            $batch[$item_id] = $row;
        }
        if ($batch) {
            // update_batch needs the same keys in every row
            $with_both = array_filter($batch, function ($r) { return array_key_exists('rating', $r) && array_key_exists('note', $r); });
            $rating_only = array_filter($batch, function ($r) { return array_key_exists('rating', $r) && !array_key_exists('note', $r); });
            $note_only = array_filter($batch, function ($r) { return !array_key_exists('rating', $r) && array_key_exists('note', $r); });
            foreach (array($with_both, $rating_only, $note_only) as $set) {
                if ($set) {
                    $this->db->update_batch(self::T_ITEMS, array_values($set), 'id');
                }
            }
        }
        $this->db->where('id', (int) $inspection_id)->update(self::T, array('updated_at' => date('Y-m-d H:i:s')));
        return count($batch);
    }

    public function update($id, array $data)
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return $this->db->where('id', (int) $id)->update(self::T, $data);
    }

    /** Throws the inspection away (draft only): starting again picks up the current point list. */
    public function discard($id)
    {
        $this->db->where('inspection_id', (int) $id)->delete(self::T_ITEMS);
        return $this->db->where('id', (int) $id)->where('status', 'draft')->delete(self::T);
    }

    /** One line for WhatsApp and the activity log. */
    public static function summary_line(array $c)
    {
        $parts = array($c['ok'].' OK');
        if ($c['soon']) {
            $parts[] = $c['soon'].' need attention soon';
        }
        if ($c['now']) {
            $parts[] = $c['now'].' need repair now';
        }
        return implode(', ', $parts);
    }

    protected function _token()
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        do {
            $t = '';
            for ($i = 0; $i < 24; $i++) {
                $t .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while ($this->db->where('token', $t)->count_all_results(self::T) > 0);
        return $t;
    }
}
