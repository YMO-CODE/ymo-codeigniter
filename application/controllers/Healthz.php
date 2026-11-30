<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Health check for uptime monitors: GET /healthz on every host.
 *
 * 200 {"status":"ok"} when the app can serve requests; 503 {"status":"fail"} when
 * the database is down, the storage folder is not writable or the disk is nearly full.
 * "warn" lists things worth a look that should not page anyone (daily cron or backup
 * log not written in the last 26 hours). Only check names are returned, no details.
 *
 * No session is started for this URI (see config/autoload.php), so monitors pinging
 * every minute do not fill ci_sessions.
 */
class Healthz extends CI_Controller
{
    /** Not loaded for this URI; declared so hooks that look for it get NULL. */
    public $session = NULL;

    const DISK_MIN_FREE_PCT = 10;
    const DISK_MIN_FREE_BYTES = 1073741824; // 1 GB
    const DAILY_JOB_MAX_AGE = 93600;        // 26 hours

    public function index()
    {
        $started = microtime(TRUE);
        $fail = array();
        $warn = array();

        // Database: a real query on a real table, not just a connection.
        $db_ms = NULL;
        try {
            $t = microtime(TRUE);
            $this->db->db_debug = FALSE;
            $q = $this->db->query('SELECT 1 AS ok');
            if (!$q || (int) ($q->row()->ok ?? 0) !== 1) {
                $fail[] = 'db';
            } else {
                $db_ms = (int) round((microtime(TRUE) - $t) * 1000);
                if ($db_ms > 2000) {
                    $warn[] = 'db_slow';
                }
            }
        } catch (Throwable $e) {
            $fail[] = 'db';
        }

        // Storage: uploads, logs, backups and session epoch live here.
        $storage = realpath(FCPATH.'../storage');
        if ($storage === FALSE || !is_dir($storage)) {
            $fail[] = 'storage_missing';
        } else {
            // Probe where the app really writes (logs, uploads); the storage/ root
            // itself is owned by the deploy user on the VM, not the container.
            $probe_dir = is_dir($storage.'/logs') ? $storage.'/logs' : $storage;
            $probe = $probe_dir.'/.healthz_probe';
            if (@file_put_contents($probe, (string) time()) === FALSE) {
                $fail[] = 'storage_not_writable';
            } else {
                @unlink($probe);
            }

            // Disk space on the volume that holds storage/.
            $free = @disk_free_space($storage);
            $total = @disk_total_space($storage);
            if ($free !== FALSE && $total) {
                $pct = $free / $total * 100;
                if ($pct < self::DISK_MIN_FREE_PCT || $free < self::DISK_MIN_FREE_BYTES) {
                    $fail[] = 'disk_full';
                } elseif ($pct < 20) {
                    $warn[] = 'disk_low';
                }
            }

            // Daily jobs (cron 07:00, backup 02:30) append to these logs.
            foreach (array('cron' => 'logs/cron.log', 'backup' => 'logs/backup.log') as $name => $rel) {
                $f = $storage.'/'.$rel;
                if (!is_file($f)) {
                    $warn[] = $name.'_log_missing';
                } elseif (time() - (int) @filemtime($f) > self::DAILY_JOB_MAX_AGE) {
                    $warn[] = $name.'_stale';
                }
            }
        }

        $body = array(
            'status' => $fail ? 'fail' : 'ok',
            'fail'   => $fail,
            'warn'   => $warn,
            'db_ms'  => $db_ms,
            'ms'     => (int) round((microtime(TRUE) - $started) * 1000),
            'time'   => date('c'),
        );

        $this->output
            ->set_status_header($fail ? 503 : 200)
            ->set_content_type('application/json')
            ->set_header('Cache-Control: no-store, max-age=0')
            ->set_header('X-Robots-Tag: noindex, nofollow')
            ->set_output(json_encode($body));
    }
}
