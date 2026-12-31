<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Saved WhatsApp replies for the inbox ("Sure {sir}, you will receive a call from our team shortly.").
 * Placeholders, filled in the reply box before sending:
 *   {sir}  → sir / ma'am (the Sir / Ma'am switch above the reply box)
 *   {name} → the customer's first name   {car} → car number of the open work order   {ro} → its RO number
 */
class Crm_quick_reply_model extends CI_Model
{
    const T = 'crm_quick_replies';

    const DEFAULTS = array(
        array('call', 'Sure {sir}, you will receive a call from our team shortly.'),
        array('hi', "Hello {sir}, thank you for contacting Your Mechanic Online. How can we help you with your car today?"),
        array('details', 'Sure {sir}. Please share your car model, fuel type (petrol / diesel / CNG) and your area, and we will send you the exact price.'),
        array('price', "Car service starts from ₹2,499 {sir} (the price depends on the car model).\nWith every service you get FREE wheel alignment or FREE wiper blades."),
        array('pickup', 'We provide free pick-up and drop {sir}. Please share your address and a convenient time.'),
        array('hinjewadi', "Our Hinjewadi workshop {sir}: Phase 1, Hinjewadi, Pune.\nLocation: https://share.google/zdztabyzbml7l1uvZ\nOpen every day, 9 AM to 8 PM (Sunday from 8:30 AM)."),
        array('warje', "Our Warje workshop {sir}: Shree Control Chowk Road, behind Kakade Laser, Dhayari Phata, Pune.\nLocation: https://share.google/lZb0ckzoHzb9NrFMV\nOpen every day, 9 AM to 8 PM."),
        array('punawale', "Our Punawale workshop {sir}: Kate Wasti Road, Koyate Nagar, Punawale, Pune 411033.\nLocation: https://maps.google.com/?q=18.6219996,73.7303064\nOpen 9:30 AM to 8 PM, closed on Tuesday."),
        array('booked', 'Your booking is confirmed {sir}. Our team will call you before the pick-up.'),
        array('estimate', 'Sure {sir}, we will share the estimate shortly for your approval.'),
        array('ready', 'Hello {sir}, your car {car} is ready for delivery.'),
        array('wait', 'Please give us a few minutes {sir}, we will get back to you shortly.'),
        array('thanks', 'Thank you {sir}! It was a pleasure serving you.'),
    );

    protected $ready = NULL;

    public function ensure_schema()
    {
        if ($this->ready !== NULL) {
            return $this->ready;
        }
        if (!$this->db->table_exists(self::T)) {
            $ok = $this->db->query("CREATE TABLE IF NOT EXISTS `crm_quick_replies` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `shortcut`   VARCHAR(30) NOT NULL,
  `body`       TEXT NOT NULL,
  `sort`       INT NOT NULL DEFAULT 0,
  `uses`       INT UNSIGNED NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_qr_shortcut` (`shortcut`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if (!$ok) {
                log_message('error', '[quick_replies] schema: '.$this->db->error()['message']);
                return $this->ready = FALSE;
            }
            foreach (self::DEFAULTS as $i => $d) {
                $this->db->insert(self::T, array('shortcut' => $d[0], 'body' => $d[1], 'sort' => ($i + 1) * 10, 'created_at' => date('Y-m-d H:i:s')));
            }
        }
        // Dec 2026: Punawale workshop added after the table was seeded.
        $this->db->query('INSERT IGNORE INTO `'.self::T.'` (shortcut, body, sort, created_at) VALUES (?, ?, ?, ?)', array(
            'punawale', "Our Punawale workshop {sir}: Kate Wasti Road, Koyate Nagar, Punawale, Pune 411033.\nLocation: https://maps.google.com/?q=18.6219996,73.7303064\nOpen 9:30 AM to 8 PM, closed on Tuesday.",
            75, date('Y-m-d H:i:s')));
        // Dec 2026: all workshops open every day. Updates only replies still using the old wording.
        foreach (array(
            ', closed on Thursday.' => '.',
            'Open 9 AM to 8 PM, closed on Tuesday.' => 'Open every day, 9 AM to 8 PM.',
            'Open 9 AM to 8 PM (Sunday from 8:30 AM).' => 'Open every day, 9 AM to 8 PM (Sunday from 8:30 AM).',
        ) as $old => $new) {
            $this->db->query('UPDATE `'.self::T.'` SET body = REPLACE(body, ?, ?) WHERE body LIKE ?',
                array($old, $new, '%'.$this->db->escape_like_str($old).'%'));
        }
        return $this->ready = TRUE;
    }

    /** Most used first, then the set order. */
    public function all()
    {
        if (!$this->ensure_schema()) {
            return array();
        }
        return $this->db->order_by('sort', 'ASC')->order_by('id', 'ASC')->get(self::T)->result_array();
    }

    public function find($id)
    {
        return $this->ensure_schema() ? $this->db->where('id', (int) $id)->get(self::T)->row_array() : NULL;
    }

    public static function clean_shortcut($s)
    {
        return mb_substr(preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string) $s, " /\t"))), 0, 30);
    }

    /** @return string '' on success, else the problem */
    public function save($id, $shortcut, $body, $admin_id)
    {
        $this->ensure_schema();
        $shortcut = self::clean_shortcut($shortcut);
        $body = trim(str_replace("\r\n", "\n", (string) $body));
        if ($shortcut === '' || $body === '') {
            return 'Give it a shortcut (letters or numbers) and the message.';
        }
        if (mb_strlen($body) > 2000) {
            return 'Keep the message under 2000 characters.';
        }
        $dup = $this->db->where('shortcut', $shortcut)->where('id !=', (int) $id)->count_all_results(self::T);
        if ($dup) {
            return 'The shortcut /'.$shortcut.' is already used.';
        }
        if ($id) {
            $this->db->where('id', (int) $id)->update(self::T, array('shortcut' => $shortcut, 'body' => $body, 'updated_at' => date('Y-m-d H:i:s')));
        } else {
            $max = (int) ($this->db->select_max('sort')->get(self::T)->row()->sort ?? 0);
            $this->db->insert(self::T, array('shortcut' => $shortcut, 'body' => $body, 'sort' => $max + 10, 'created_by' => (int) $admin_id ?: NULL, 'created_at' => date('Y-m-d H:i:s')));
        }
        return '';
    }

    public function delete($id)
    {
        $this->ensure_schema();
        $this->db->where('id', (int) $id)->delete(self::T);
    }

    /** Move one up (-1) or down (+1) in the list. */
    public function move($id, $dir)
    {
        $rows = $this->all();
        $ids = array_map('intval', array_column($rows, 'id'));
        $i = array_search((int) $id, $ids, TRUE);
        $j = $i === FALSE ? FALSE : $i + ($dir < 0 ? -1 : 1);
        if ($i === FALSE || $j < 0 || $j >= count($ids)) {
            return;
        }
        list($ids[$i], $ids[$j]) = array($ids[$j], $ids[$i]);
        foreach ($ids as $k => $rid) {
            $this->db->where('id', $rid)->update(self::T, array('sort' => ($k + 1) * 10));
        }
    }

    public function used($id)
    {
        if ($this->ensure_schema()) {
            $this->db->set('uses', 'uses + 1', FALSE)->where('id', (int) $id)->update(self::T);
        }
    }
}
