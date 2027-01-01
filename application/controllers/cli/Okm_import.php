<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Move OkMechanic data into the CRM. Sends nothing to customers.
 *
 *   php index.php cli/okm_import preview [name]   dry run: shows what would be added / matched (saves nothing)
 *   php index.php cli/okm_import apply   [name]   does the import (safe to run again: skips what is already in)
 *
 * [name] is a file in storage/import/okm/ (default okm-export.json.gz): one JSON (optionally gzipped) holding
 * {"main": <okm-export-main.json>, "workorder_details": <okm-export-workorder-details.json>}.
 */
class Okm_import extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->input->is_cli_request()) {
            show_error('CLI only', 403);
        }
        ini_set('memory_limit', '1024M');
        set_time_limit(0);
        $this->load->database();
    }

    public function index()
    {
        $this->preview();
    }

    public function preview($file = '')
    {
        $this->_go($file, FALSE);
    }

    public function apply($file = '')
    {
        $this->_go($file, TRUE);
    }

    /**
     * Like preview/apply, and also brings over job cards imported before that changed in OkMechanic since
     * (new payments, or a new status / total, e.g. an open job that was later invoiced).
     *   php index.php cli/okm_import refresh [name]          dry run
     *   php index.php cli/okm_import refresh [name] apply    save
     * A changed job card whose CRM copy nobody worked on (or that was deleted in the CRM) is imported again
     * and the old copy is kept, deleted, as RO…-old. One that was worked on in the CRM only gets its new payments.
     */
    public function refresh($file = '', $mode = '')
    {
        if ($file === 'apply') {
            list($file, $mode) = array('', 'apply');
        }
        $this->refresh = TRUE;
        $this->_go($file, $mode === 'apply');
    }

    protected $refresh = FALSE;

    /**
     * Fill the Service advisor on imported job cards from the OkMechanic advisor name.
     *   php index.php cli/okm_import advisors          preview
     *   php index.php cli/okm_import advisors apply    save
     * A name matches a Team account when it equals the account's full name or its first name
     * (only if that first name belongs to one active account). Job cards that already have an
     * advisor are left alone. Nothing is sent to anyone.
     */
    public function advisors($mode = '')
    {
        $apply = $mode === 'apply';
        if (!$this->db->table_exists('crm_okm_archive')) {
            echo "Nothing imported from OkMechanic yet.\n";
            exit(1);
        }
        $full = $first = array();
        foreach ($this->db->select('id, name')->where('is_active', 1)->get('admin_users')->result_array() as $a) {
            $n = strtolower(trim(preg_replace('/\s+/', ' ', $a['name'])));
            $full[$n] = (int) $a['id'];
            $f = strtok($n, ' ');
            $first[$f] = isset($first[$f]) ? 0 : (int) $a['id']; // 0 = ambiguous
        }
        $names = array();
        foreach ($this->db->select('id, name')->get('admin_users')->result_array() as $a) {
            $names[(int) $a['id']] = $a['name'];
        }

        $rows = $this->db->select('a.work_order_id, a.data')
            ->from('crm_okm_archive a')
            ->join('crm_work_orders w', 'w.id = a.work_order_id')
            ->where('a.entity', 'work_order')->where('w.advisor_id IS NULL', NULL, FALSE)
            ->get()->result_array();

        $by = $skip = array();
        $this->db->trans_begin();
        foreach ($rows as $r) {
            $d = json_decode($r['data'], TRUE);
            $raw = trim((string) ($d['service_advisor'] ?? ''));
            if ($raw === '') {
                continue;
            }
            $k = strtolower(preg_replace('/\s+/', ' ', $raw));
            $id = $full[$k] ?? ($first[$k] ?? ($first[strtok($k, ' ')] ?? 0));
            if (!$id) {
                $skip[$raw] = ($skip[$raw] ?? 0) + 1;
                continue;
            }
            $this->db->where('id', (int) $r['work_order_id'])->update('crm_work_orders', array('advisor_id' => $id));
            $label = $raw.' → '.$names[$id];
            $by[$label] = ($by[$label] ?? 0) + 1;
        }
        if ($apply && $this->db->trans_status() !== FALSE) {
            $this->db->trans_commit();
        } else {
            $this->db->trans_rollback();
        }

        echo ($apply ? 'LINKED' : 'PREVIEW (nothing saved)')."\n\nWill set Service advisor:\n";
        arsort($by);
        foreach ($by as $k => $n) {
            printf("  %-45s %s work orders\n", $k, number_format($n));
        }
        echo "\nNo Team account (name stays in the activity note):\n";
        arsort($skip);
        foreach ($skip as $k => $n) {
            printf("  %-45s %s work orders\n", $k, number_format($n));
        }
        if (!$apply) {
            echo "\nRun \"cli/okm_import advisors apply\" to save.\n";
        }
    }

    /**
     * Copy OkMechanic work order tags (PUNE G1, REPEAT, Online …) onto imported work orders that have none.
     *   php index.php cli/okm_import tags          preview
     *   php index.php cli/okm_import tags apply    save
     */
    public function tags($mode = '')
    {
        $apply = $mode === 'apply';
        $this->load->model('crm_work_order_model');
        if (!$this->crm_work_order_model->ensure_schema() || !$this->db->table_exists('crm_okm_archive')) {
            echo "Nothing imported from OkMechanic yet.\n";
            exit(1);
        }
        $rows = $this->db->select('a.work_order_id, a.data')
            ->from('crm_okm_archive a')
            ->join('crm_work_orders w', 'w.id = a.work_order_id')
            ->where('a.entity', 'work_order')->where('w.tags', '')
            ->get()->result_array();
        $n = 0;
        $count = array();
        $this->db->trans_begin();
        foreach ($rows as $r) {
            $d = json_decode($r['data'], TRUE);
            $titles = array();
            foreach ((array) ($d['repair_tag_list'] ?? array()) as $t) {
                if (trim((string) ($t['title'] ?? '')) !== '') {
                    $titles[] = trim($t['title']);
                }
            }
            $tags = Crm_work_order_model::join_tags(implode(',', $titles));
            if ($tags === '') {
                continue;
            }
            $this->db->where('id', (int) $r['work_order_id'])->update('crm_work_orders', array('tags' => $tags));
            $n++;
            foreach (Crm_work_order_model::split_tags($tags) as $t) {
                $count[$t] = ($count[$t] ?? 0) + 1;
            }
        }
        if ($apply && $this->db->trans_status() !== FALSE) {
            $this->db->trans_commit();
        } else {
            $this->db->trans_rollback();
        }
        echo ($apply ? 'TAGGED' : 'PREVIEW (nothing saved)').": {$n} work orders\n\n";
        arsort($count);
        foreach ($count as $t => $c) {
            printf("  %-30s %s\n", $t, number_format($c));
        }
        if (!$apply) {
            echo "\nRun \"cli/okm_import tags apply\" to save.\n";
        }
    }

    protected function _go($file, $apply)
    {
        $name = $file !== '' ? basename($file) : 'okm-export.json.gz';
        $path = realpath(FCPATH.'../storage') .'/import/okm/'.$name;
        if (!is_file($path)) {
            echo "File not found: {$path}\n";
            exit(1);
        }
        $raw = file_get_contents($path);
        if (substr($raw, 0, 2) === "\x1f\x8b") {
            $raw = gzdecode($raw);
        }
        $data = json_decode($raw, TRUE);
        unset($raw);
        if (!is_array($data) || !isset($data['main'], $data['workorder_details'])) {
            echo "That file is not an OkMechanic export (needs \"main\" and \"workorder_details\").\n";
            exit(1);
        }

        // Anything that could message imported customers on its own?
        if ($this->db->table_exists('crm_campaigns')) {
            $live = $this->db->where_in('status', array('scheduled', 'sending'))->count_all_results('crm_campaigns');
            if ($live) {
                echo "STOP: {$live} campaign(s) are scheduled or sending. Their recipient lists are built when they go out,\n";
                echo "so newly imported customers could receive them. Pause or finish those campaigns first.\n";
                exit(1);
            }
        }

        echo ($apply ? 'IMPORTING' : 'PREVIEW (dry run)').' from '.$path."\n";
        echo 'Export taken: '.($data['main']['exported_at'] ?? '?')."\n";
        $t = microtime(TRUE);
        $this->load->library('okm_importer');
        // Jobs to leave out (already in the CRM): storage/import/okm/skip.txt, one OkMechanic RO number per line.
        $skip_file = dirname($path).'/skip.txt';
        if (is_file($skip_file)) {
            $lines = preg_replace('/#.*$/', '', file($skip_file, FILE_IGNORE_NEW_LINES));
            $this->okm_importer->set_skip($lines);
            echo 'Skip list: '.count(array_filter(array_map('trim', $lines)))." RO number(s) from {$skip_file}\n";
        }
        $this->okm_importer->set_refresh($this->refresh);
        list($stats, $notes) = $this->okm_importer->run($data['main'], $data['workorder_details'], $apply);

        ksort($stats);
        echo "\n-- Counts --\n";
        foreach ($stats as $k => $v) {
            printf("  %-40s %s\n", str_replace('_', ' ', $k), number_format($v));
        }
        $dupes = $this->okm_importer->duplicates;
        if ($dupes) {
            echo "\n-- Possibly the same job in both systems (same car within 3 days) --\n";
            echo "   To leave the OkMechanic copy out, put its RO number in skip.txt next to the export and run again.\n";
            foreach ($dupes as $line) {
                echo '  '.$line."\n";
            }
        }
        echo "\n-- Notes --\n";
        foreach ($notes as $n) {
            echo '  '.$n."\n";
        }
        printf("\nTook %.1fs\n", microtime(TRUE) - $t);
    }
}
