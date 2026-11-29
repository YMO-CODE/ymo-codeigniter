<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Admin_model extends CI_Model
{
    const TABLE = 'admin_users';

    public function find($id)
    {
        return $this->db->get_where(self::TABLE, array('id' => (int) $id))->row_array();
    }

    public function find_detailed($id)
    {
        return $this->db
            ->select('a.*, r.label AS crm_role_label, r.slug AS crm_role_slug', FALSE)
            ->from(self::TABLE.' a')
            ->join('crm_roles r', 'r.id = a.crm_role_id', 'left')
            ->where('a.id', (int) $id)
            ->get()
            ->row_array();
    }

    public function find_by_email($email)
    {
        return $this->db->get_where(self::TABLE, array('email' => strtolower($email)))->row_array();
    }

    /** Employee ID column (OkMechanic numbers kept; new people get the next number). */
    public function ensure_employee_code()
    {
        static $ok = NULL;
        if ($ok === NULL) {
            if (!$this->db->field_exists('employee_code', self::TABLE)) {
                $this->db->query('ALTER TABLE `'.self::TABLE.'` ADD COLUMN `employee_code` VARCHAR(20) NULL, ADD UNIQUE KEY `uq_admin_employee_code` (`employee_code`)');
            }
            $ok = TRUE;
        }
        return $ok;
    }

    /** Employee IDs are compared without dashes/spaces, so YMO-2019-0009, ymo20190009 and "YMO 2019 0009" all match. */
    public static function norm_code($code)
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
    }

    /** Sign-in by email or by employee ID. */
    public function find_by_login($login)
    {
        $login = trim((string) $login);
        if ($login === '') {
            return NULL;
        }
        if (strpos($login, '@') !== FALSE) {
            return $this->find_by_email($login);
        }
        $this->ensure_employee_code();
        $n = self::norm_code($login);
        if ($n === '') {
            return NULL;
        }
        return $this->db->where("UPPER(REPLACE(REPLACE(employee_code, '-', ''), ' ', '')) =", $n)->get(self::TABLE)->row_array() ?: NULL;
    }

    public function employee_code_taken($code, $except_id = 0)
    {
        $this->ensure_employee_code();
        return $this->db->where("UPPER(REPLACE(REPLACE(employee_code, '-', ''), ' ', '')) =", self::norm_code($code))
            ->where('id <>', (int) $except_id)->count_all_results(self::TABLE) > 0;
    }

    /** Next ID in the YMO-<year>-<number> series: YMO-2026-0011 after YMO-2019-0010. */
    public function next_employee_code()
    {
        $this->ensure_employee_code();
        $max = 0;
        foreach ($this->db->select('employee_code')->where('employee_code IS NOT NULL', NULL, FALSE)->get(self::TABLE)->result_array() as $r) {
            if (preg_match('/(\d+)$/', (string) $r['employee_code'], $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        return 'YMO-'.date('Y').'-'.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    // ---- "Keep me signed in" -------------------------------------------------------

    const RM_COOKIE = 'ymo_admin_rm';
    const RM_DAYS = 30;

    protected function ensure_remember()
    {
        static $ok = NULL;
        if ($ok === NULL) {
            $ok = $this->db->table_exists('admin_remember') || $this->db->query("CREATE TABLE IF NOT EXISTS `admin_remember` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id`   INT UNSIGNED NOT NULL,
  `selector`   CHAR(24) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `login_at`   INT UNSIGNED NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `user_agent` VARCHAR(200) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rm_selector` (`selector`),
  KEY `idx_rm_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        return (bool) $ok;
    }

    protected function _rm_cookie($value, $expires)
    {
        $secure = (bool) $this->config->item('cookie_secure') || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie(self::RM_COOKIE, $value, array('expires' => $expires, 'path' => '/', 'secure' => $secure, 'httponly' => TRUE, 'samesite' => 'Lax'));
    }

    /** Issue a remember-me cookie (random selector + secret; only a hash of the secret is stored). */
    public function remember_issue($admin_id, $login_at)
    {
        if (!$this->ensure_remember()) {
            return;
        }
        $selector = bin2hex(random_bytes(12));
        $secret = bin2hex(random_bytes(32));
        $exp = time() + self::RM_DAYS * 86400;
        $this->db->where('expires_at <', date('Y-m-d H:i:s'))->delete('admin_remember');
        $this->db->insert('admin_remember', array(
            'admin_id'   => (int) $admin_id,
            'selector'   => $selector,
            'token_hash' => hash('sha256', $secret),
            'login_at'   => (int) $login_at,
            'expires_at' => date('Y-m-d H:i:s', $exp),
            'user_agent' => mb_substr((string) $this->input->user_agent(), 0, 200),
            'created_at' => date('Y-m-d H:i:s'),
        ));
        $this->_rm_cookie($selector.':'.$secret, $exp);
    }

    /**
     * Valid remember-me cookie → the admin row plus 'login_at' (when they first signed in, so an
     * access change since then still forces a fresh sign-in). The cookie is rotated each use.
     */
    public function remember_restore()
    {
        $raw = (string) $this->input->cookie(self::RM_COOKIE, FALSE);
        if ($raw === '' || strpos($raw, ':') === FALSE || !$this->ensure_remember()) {
            return NULL;
        }
        list($selector, $secret) = explode(':', $raw, 2);
        $t = $this->db->get_where('admin_remember', array('selector' => substr($selector, 0, 24)))->row_array();
        if (!$t || !hash_equals($t['token_hash'], hash('sha256', $secret)) || strtotime($t['expires_at']) < time()) {
            if ($t) {
                $this->db->where('id', $t['id'])->delete('admin_remember'); // wrong secret: possible theft
            }
            $this->_rm_cookie('', time() - 3600);
            return NULL;
        }
        $row = $this->find((int) $t['admin_id']);
        $this->db->where('id', $t['id'])->delete('admin_remember');
        if (!$row || !(int) $row['is_active']) {
            $this->_rm_cookie('', time() - 3600);
            return NULL;
        }
        $this->remember_issue((int) $row['id'], (int) $t['login_at']);
        $row['login_at'] = (int) $t['login_at'];
        return $row;
    }

    /** Sign-out: forget this device (or every device of $admin_id). */
    public function remember_clear($admin_id = 0)
    {
        if ($this->ensure_remember()) {
            if ($admin_id) {
                $this->db->where('admin_id', (int) $admin_id)->delete('admin_remember');
            } else {
                $raw = (string) $this->input->cookie(self::RM_COOKIE, FALSE);
                if (strpos($raw, ':') !== FALSE) {
                    $this->db->where('selector', substr(strtok($raw, ':'), 0, 24))->delete('admin_remember');
                }
            }
        }
        $this->_rm_cookie('', time() - 3600);
    }

    public function paginate($q, $limit, $offset)
    {
        $this->ensure_employee_code();
        if ($q) {
            $like = $this->db->escape_like_str($q);
            $this->db->group_start()
                ->like('a.name', $like)
                ->or_like('a.email', $like)
                ->or_like('a.employee_code', $like)
                ->group_end();
        }
        $rows = $this->db
            ->select('a.*, r.label AS crm_role_label', FALSE)
            ->from(self::TABLE.' a')
            ->join('crm_roles r', 'r.id = a.crm_role_id', 'left')
            ->order_by('a.name', 'ASC')
            ->limit((int) $limit, (int) $offset)
            ->get()
            ->result_array();

        if ($q) {
            $like = $this->db->escape_like_str($q);
            $this->db->group_start()
                ->like('a.name', $like)
                ->or_like('a.email', $like)
                ->or_like('a.employee_code', $like)
                ->group_end();
        }
        $this->db->from(self::TABLE.' a');
        $total = (int) $this->db->count_all_results();

        return array('rows' => $rows, 'total' => $total);
    }

    public function create(array $payload)
    {
        $payload['password_hash'] = password_hash($payload['password'], PASSWORD_BCRYPT);
        unset($payload['password']);
        $payload['email']      = strtolower($payload['email']);
        $payload['created_at'] = date('Y-m-d H:i:s');
        $payload['updated_at'] = date('Y-m-d H:i:s');
        $this->db->insert(self::TABLE, $payload);
        return (int) $this->db->insert_id();
    }

    public function update($id, array $payload)
    {
        unset($payload['password'], $payload['password_hash']);
        $payload['updated_at'] = date('Y-m-d H:i:s');
        if (isset($payload['email'])) {
            $payload['email'] = strtolower($payload['email']);
        }
        $this->db->where('id', (int) $id)->update(self::TABLE, $payload);
    }

    public function update_password($id, $plain)
    {
        $this->db->where('id', (int) $id)->update(self::TABLE, array(
            'password_hash'      => password_hash($plain, PASSWORD_BCRYPT),
            'failed_login_count' => 0,
            'locked_until'       => NULL,
            'updated_at'         => date('Y-m-d H:i:s'),
        ));
    }

    public function record_login($id)
    {
        $this->db->where('id', (int) $id)->update(self::TABLE, array(
            'last_login_at'      => date('Y-m-d H:i:s'),
            'failed_login_count' => 0,
            'locked_until'       => NULL,
        ));
    }

    public function record_failed_login($id)
    {
        $ci      = &get_instance();
        $limit   = (int) $ci->config->item('auth_login_attempts');
        $minutes = (int) $ci->config->item('auth_lockout_minutes');

        $row = $this->find($id);
        if (!$row) { return; }
        $count = (int) $row['failed_login_count'] + 1;
        $patch = array('failed_login_count' => $count);
        if ($count >= $limit) {
            $patch['locked_until'] = date('Y-m-d H:i:s', time() + $minutes * 60);
        }
        $this->db->where('id', (int) $id)->update(self::TABLE, $patch);
    }

    public function is_locked(array $admin)
    {
        return !empty($admin['locked_until']) && strtotime($admin['locked_until']) > time();
    }

    public function count_active()
    {
        return (int) $this->db->where('is_active', 1)->count_all_results(self::TABLE);
    }

    /** @return array[] Active admins for lead assignment dropdowns. */
    public function list_active()
    {
        return $this->db
            ->select('id, name, email, crm_role_id')
            ->where('is_active', 1)
            ->order_by('name', 'ASC')
            ->get(self::TABLE)
            ->result_array();
    }
}
