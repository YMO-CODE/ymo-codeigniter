<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * YMOChat website API (public, same-site only). Called by assets/js/ymochat.js.
 *
 *  POST /api/ymochat/beat     page view / heartbeat; returns new chat messages
 *  POST /api/ymochat/send     visitor sends a chat message
 *  POST /api/ymochat/contact  visitor leaves name + mobile → CRM lead
 *
 * Bodies are JSON. Visitors are identified by a random id kept in their browser.
 */
class Ymochat extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('ymochat_model');
        // These calls never need the session; release its lock so push alerts
        // (sent below) can't slow down the visitor's page loads.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public function beat()
    {
        if (!$this->_guard()) {
            return;
        }
        $in = $this->_body();
        $v = $this->ymochat_model->beat($in, $this->input->ip_address(), (string) $this->input->user_agent());
        if (!$v) {
            return $this->_json(array('ok' => FALSE));
        }
        if (!empty($in['evt']) && is_string($in['evt'])) {
            $this->ymochat_model->event((int) $v['id'], $in['evt']);
        }
        // Visits from outside India are almost always data-centre crawlers: no greeting, no alert.
        $country = strtoupper((string) ($v['country'] ?? ''));
        $real = !empty($v['is_new_visit']) && ($country === '' || $country === 'IN');
        if ($real && $this->_greet_now((string) ($v['current_url'] ?? ''))) {
            // Goes back in this same reply, so the visitor sees it straight away.
            $this->ymochat_model->auto_greet($v, (string) $this->config->item('ymochat_auto_greet_text'));
        }
        $this->_json($this->_state($v, isset($in['after']) ? (int) $in['after'] : 0));
        if ($real) {
            $this->_send_now();
            $this->ymochat_model->push_notify('visit', $v);
        }
    }

    public function send()
    {
        if (!$this->_guard()) {
            return;
        }
        $in = $this->_body();
        $v = $this->ymochat_model->visitor_by_vid(isset($in['vid']) ? $in['vid'] : '');
        if (!$v) {
            return $this->_json(array('ok' => FALSE, 'error' => 'unknown'));
        }
        $res = $this->ymochat_model->visitor_message($v, isset($in['text']) ? $in['text'] : '');
        if (!is_int($res)) {
            return $this->_json(array('ok' => FALSE, 'error' => $res));
        }
        // A phone number typed into the chat is as good as the contact form.
        $text = (string) $in['text'];
        if (empty($v['mobile']) && preg_match('/(?:\+?91[\s-]*)?([6-9](?:[\s-]*\d){9})/', $text, $m)) {
            $mobile = ymo_indian_mobile($m[0]);
            if ($mobile !== '') {
                $this->ymochat_model->save_contact($v, '', $mobile);
            }
        }
        $this->_json($this->_state($v, isset($in['after']) ? (int) $in['after'] : 0));
        $this->_send_now();
        $this->ymochat_model->push_notify('chat', $v, $text);
    }

    public function contact()
    {
        if (!$this->_guard()) {
            return;
        }
        $in = $this->_body();
        $v = $this->ymochat_model->visitor_by_vid(isset($in['vid']) ? $in['vid'] : '');
        $mobile = ymo_indian_mobile(isset($in['mobile']) ? $in['mobile'] : '');
        if (!$v || $mobile === '') {
            return $this->_json(array('ok' => FALSE, 'error' => $v ? 'mobile' : 'unknown'));
        }
        $name = isset($in['name']) ? (string) $in['name'] : '';
        $after = $this->_after_hours();
        $this->ymochat_model->save_contact($v, $name, $mobile, array(
            'city'        => isset($in['city']) ? (string) $in['city'] : '',
            'car'         => isset($in['car']) ? (string) $in['car'] : '',
            'need'        => isset($in['need']) ? (string) $in['need'] : '',
            'after_hours' => $after,
        ));
        $this->ymochat_model->system_message((int) $v['id'], 'Thanks'.($name !== '' ? ' '.trim(strip_tags($name)) : '')
            .'! We will call you on '.substr($mobile, 0, 5).' '.substr($mobile, 5)
            .($after ? ' after '.$this->_reopen_label().' in the morning.' : ' shortly.'));
        $v = $this->ymochat_model->visitor((int) $v['id']);
        $this->_json($this->_state($v, isset($in['after']) ? (int) $in['after'] : 0));
        $this->_send_now();
        $this->ymochat_model->push_notify('contact', $v, trim(strip_tags($name)).($name !== '' ? ' · ' : '').$mobile.' – call them back');
    }

    /** GET /ymochat.webmanifest — lets the CRM be installed on a phone's home screen. */
    public function manifest()
    {
        $start = admin_url('dashboard'); // Home; it adapts to the signed-in person's role
        $icon = function ($size, $purpose) {
            return array('src' => base_url('assets/img/crm-icon-'.$size.'.png?v=2'), 'sizes' => (int) $size.'x'.(int) $size, 'type' => 'image/png', 'purpose' => $purpose);
        };
        $this->output->set_content_type('application/manifest+json', 'utf-8')
            ->set_header('Cache-Control: public, max-age=3600')
            ->set_output(json_encode(array(
                'id'               => '/ymo-crm',
                'name'             => 'YMO CRM',
                'short_name'       => 'YMO CRM',
                'description'      => 'YMO CRM: work orders, billing, customers and live website visitor alerts.',
                'start_url'        => $start,
                'scope'            => '/',
                'display'          => 'standalone',
                'orientation'      => 'portrait',
                'background_color' => '#1d2026',
                'theme_color'      => '#1b5e20',
                'icons'            => array($icon(192, 'any'), $icon(512, 'any'), $icon('512m', 'maskable')),
            ), JSON_UNESCAPED_SLASHES));
    }

    // --- internals -------------------------------------------------------------

    /** Auto greeting: switched on, open hours (9 AM-8 PM IST), and not on login/account pages. */
    protected function _greet_now($url)
    {
        if (!$this->config->item('ymochat_auto_greet')) {
            return FALSE;
        }
        $hour = (int) (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('G');
        if ($hour < 9 || $hour >= 20) {
            return FALSE;
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        return !preg_match('#^/(account|login|logout|auth|admin|otp)(/|$)#i', $path);
    }

    /**
     * Send the reply to the visitor's browser right now, then keep running: push alerts to the
     * team's phones take a second or two and must not hold up the visitor.
     */
    protected function _send_now()
    {
        $body = (string) $this->output->get_output();
        $this->output->set_output('');
        if (headers_sent()) {
            echo $body;
            return;
        }
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1'); // a compressed reply would wait for the script to finish
        }
        @ini_set('zlib.output_compression', '0');
        ignore_user_abort(TRUE);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('Content-Encoding: identity');
        header('Content-Length: '.strlen($body));
        header('Connection: close');
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        echo $body;
        flush();
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
    }

    protected function _state(array $v, $after)
    {
        $this->load->driver('cache', array('adapter' => 'file', 'backup' => 'dummy'));
        $seen = (int) $this->cache->get('ymochat_agent_seen');
        $ist = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
        $hour = (int) $ist->format('G');
        return array(
            'ok'           => TRUE,
            'msgs'         => $this->ymochat_model->messages((int) $v['id'], $after, 200, FALSE),
            'known'        => !empty($v['mobile']),
            'agent_online' => $seen > 0 && (time() - $seen) < 90,
            'open_hours'   => $hour >= 9 && $hour < 20,
            'after_hours'  => $this->_after_hours(),
            'reopen'       => $this->_reopen_label(),
        );
    }

    /** Late night (default 11 PM to 9 AM IST): chat shows "we're not available" and asks for details. */
    protected function _after_hours()
    {
        $from = (int) ($this->config->item('ymochat_offline_from') ?? 23);
        $until = (int) ($this->config->item('ymochat_offline_until') ?? 9);
        $hour = (int) (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('G');
        return $from > $until ? ($hour >= $from || $hour < $until) : ($hour >= $from && $hour < $until);
    }

    protected function _reopen_label()
    {
        $h = (int) ($this->config->item('ymochat_offline_until') ?? 9);
        return ($h % 12 ?: 12).' '.($h < 12 ? 'AM' : 'PM');
    }

    /** POST only, from our own pages. */
    protected function _guard()
    {
        $this->output->set_header('Cache-Control: no-store');
        $this->output->set_header('X-Robots-Tag: noindex, nofollow');
        if ($this->input->method() !== 'post') {
            $this->output->set_status_header(405);
            return FALSE;
        }
        $origin = (string) $this->input->get_request_header('Origin', TRUE);
        if ($origin !== '') {
            $host = strtolower((string) parse_url($origin, PHP_URL_HOST));
            $mine = strtolower((string) $this->input->server('HTTP_HOST'));
            $mine = preg_replace('/:\d+$/', '', $mine);
            if ($host !== $mine) {
                $this->output->set_status_header(403);
                return FALSE;
            }
        }
        return TRUE;
    }

    protected function _body()
    {
        $raw = (string) file_get_contents('php://input');
        if (strlen($raw) > 20000) {
            return array();
        }
        $in = json_decode($raw, TRUE);
        return is_array($in) ? $in : array();
    }

    protected function _json(array $data)
    {
        $this->output->set_content_type('application/json', 'utf-8')->set_output(json_encode($data));
    }
}
