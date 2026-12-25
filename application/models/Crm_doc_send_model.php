<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Delivery of documents (invoice, estimate, work order PDFs) to the customer on WhatsApp.
 *
 * Meta can accept a message and fail it a second later (webhook), e.g. 130429 "rate limit
 * hit" after a big campaign. The CRM used to show "sent" in that case. Each customer send
 * is now tracked here: a speed-limit failure is resent by cron (cli/cron docs) after
 * 5, 30 and 120 minutes, and the job card / invoice / estimate shows a red banner when
 * a document has not reached the customer.
 */
class Crm_doc_send_model extends CI_Model
{
    const TABLE = 'crm_doc_sends';
    /** Minutes to wait before each automatic resend. */
    const RETRY_MIN = array(5, 30, 120);
    const SQL = "
CREATE TABLE IF NOT EXISTS crm_doc_sends (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_type VARCHAR(20) NOT NULL,
  doc_id INT UNSIGNED NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT '',
  wa_message_id VARCHAR(100) NULL,
  admin_id INT UNSIGNED NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 1,
  status VARCHAR(20) NOT NULL DEFAULT 'sent',
  error VARCHAR(500) NULL,
  next_retry_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_doc (doc_type, doc_id, id),
  KEY idx_wa (wa_message_id),
  KEY idx_retry (status, next_retry_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";
    protected $ready = NULL;

    public function ensure_schema()
    {
        if ($this->ready === NULL) {
            if (!$this->db->table_exists(self::TABLE)) {
                $this->db->query(self::SQL);
            }
            $this->ready = $this->db->table_exists(self::TABLE);
        }
        return $this->ready;
    }

    /** Speed limits that clear by themselves: worth resending later. */
    public static function retryable($error)
    {
        return preg_match('/\b(130429|131056)\b/', (string) $error) === 1;
    }

    /**
     * After a customer send: $wa_message_id when Meta accepted it, else the raw $error.
     * $row_id continues an earlier row (an automatic resend).
     * @return int row id
     */
    public function record($doc_type, $doc_id, $kind, $admin_id, $wa_message_id, $error = '', $row_id = 0)
    {
        if (!$this->ensure_schema()) {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $row_id = (int) $row_id;
        if ($row_id <= 0) {
            $this->db->insert(self::TABLE, array(
                'doc_type' => (string) $doc_type, 'doc_id' => (int) $doc_id, 'kind' => (string) $kind,
                'admin_id' => $admin_id ? (int) $admin_id : NULL, 'attempts' => 1, 'status' => 'sent',
                'created_at' => $now, 'updated_at' => $now,
            ));
            $row_id = (int) $this->db->insert_id();
        }
        if ($wa_message_id) {
            $this->db->where('id', $row_id)->update(self::TABLE, array(
                'wa_message_id' => (string) $wa_message_id, 'status' => 'sent', 'error' => NULL,
                'next_retry_at' => NULL, 'updated_at' => $now,
            ));
        } else {
            $this->_failed($row_id, (string) $error);
        }
        return $row_id;
    }

    /** Webhook receipt for any outgoing message (only tracked document sends change). */
    public function on_status($wa_message_id, $status, $error = '')
    {
        if ($wa_message_id === '' || !$this->ensure_schema()) {
            return;
        }
        $row = $this->db->where('wa_message_id', (string) $wa_message_id)->order_by('id', 'DESC')->limit(1)
            ->get(self::TABLE)->row_array();
        if (!$row) {
            return;
        }
        if (in_array($status, array('delivered', 'read'), TRUE)) {
            if ($row['status'] !== 'delivered') {
                $this->db->where('id', (int) $row['id'])->update(self::TABLE, array(
                    'status' => 'delivered', 'error' => NULL, 'next_retry_at' => NULL, 'updated_at' => date('Y-m-d H:i:s'),
                ));
            }
        } elseif ($status === 'failed' && $row['status'] === 'sent') {
            $this->_failed((int) $row['id'], (string) $error);
        }
    }

    protected function _failed($row_id, $error)
    {
        $row = $this->db->get_where(self::TABLE, array('id' => (int) $row_id))->row_array();
        if (!$row) {
            return;
        }
        $n = (int) $row['attempts'];
        $patch = array('error' => mb_substr($error !== '' ? $error : 'WhatsApp did not deliver it.', 0, 500), 'updated_at' => date('Y-m-d H:i:s'));
        if (self::retryable($error) && $n <= count(self::RETRY_MIN)) {
            $patch['status'] = 'retry';
            $patch['next_retry_at'] = date('Y-m-d H:i:s', time() + self::RETRY_MIN[$n - 1] * 60);
        } else {
            $patch['status'] = 'failed';
            $patch['next_retry_at'] = NULL;
        }
        $this->db->where('id', (int) $row_id)->update(self::TABLE, $patch);
    }

    /** Resends that are due; each is claimed (status "sending", attempts + 1) before it is returned. */
    public function claim_due($limit = 10)
    {
        if (!$this->ensure_schema()) {
            return array();
        }
        $rows = $this->db->where('status', 'retry')->where('next_retry_at <=', date('Y-m-d H:i:s'))
            ->order_by('next_retry_at', 'ASC')->limit((int) $limit)->get(self::TABLE)->result_array();
        $out = array();
        foreach ($rows as $r) {
            $this->db->where('id', (int) $r['id'])->where('status', 'retry')
                ->set('attempts', 'attempts + 1', FALSE)
                ->update(self::TABLE, array('status' => 'sending', 'updated_at' => date('Y-m-d H:i:s')));
            if ($this->db->affected_rows() > 0) {
                $r['attempts'] = (int) $r['attempts'] + 1;
                $out[] = $r;
            }
        }
        return $out;
    }

    /** The document can no longer be resent (deleted, cancelled…). */
    public function give_up($row_id, $reason)
    {
        if ($this->ensure_schema()) {
            $this->db->where('id', (int) $row_id)->update(self::TABLE, array(
                'status' => 'failed', 'error' => mb_substr((string) $reason, 0, 500), 'next_retry_at' => NULL, 'updated_at' => date('Y-m-d H:i:s'),
            ));
        }
    }

    /** Latest send of a document, or NULL. */
    public function latest($doc_type, $doc_id)
    {
        if (!$this->ensure_schema()) {
            return NULL;
        }
        return $this->db->where('doc_type', (string) $doc_type)->where('doc_id', (int) $doc_id)
            ->order_by('id', 'DESC')->limit(1)->get(self::TABLE)->row_array() ?: NULL;
    }

    /** Documents waiting for an automatic resend (campaigns hold back meanwhile). */
    public function pending_count()
    {
        if (!$this->ensure_schema()) {
            return 0;
        }
        return (int) $this->db->where_in('status', array('retry', 'sending'))
            ->where('created_at >=', date('Y-m-d H:i:s', time() - 4 * 3600))
            ->count_all_results(self::TABLE);
    }
}
