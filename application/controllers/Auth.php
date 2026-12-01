<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Customer authentication: signup with mobile OTP, optional email OTP, login,
 * forgot/reset password. Sessions live in `ci_sessions` (DB-backed).
 *
 * Routes (see config/routes.php):
 *   GET/POST /signup           Auth::signup
 *   GET/POST /signup/verify    Auth::verify_otp
 *   POST     /signup/resend    Auth::resend_otp
 *   GET/POST /login            Auth::login
 *   POST     /logout           Auth::logout
 *   GET/POST /forgot-password  Auth::forgot  (SMS OTP to registered mobile)
 *   GET/POST /reset-password   Auth::reset
 *   POST     /reset-password/resend Auth::resend_reset_otp
 */
class Auth extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('user_model');
        $this->load->library('otp_service');
    }

    // --- Signup ------------------------------------------------------------

    public function signup()
    {
        if (!empty($this->user)) {
            redirect(site_url('account'));
        }

        $this->form_validation->set_rules('name',     'Name',     'trim|required|min_length[2]|max_length[120]');
        $this->form_validation->set_rules('mobile',   'Mobile',   'trim|required|regex_match[/^[6-9]\d{9}$/]');
        $this->form_validation->set_rules('email',    'Email',    'trim|required|valid_email|max_length[180]');
        $this->form_validation->set_rules('area',     'Area',     'trim|required|max_length[120]');
        $allowed_cities = (array) $this->config->item('ymo_service_cities');
        $this->form_validation->set_rules('city', 'City',
            'trim|required|max_length[80]|in_list['.implode(',', $allowed_cities).']',
            array('in_list' => 'Please pick one of our serviceable cities.')
        );
        $this->form_validation->set_rules('password', 'Password', 'required|min_length['.(int) $this->config->item('auth_password_min').']');
        $this->form_validation->set_rules('confirm',  'Confirm Password', 'required|matches[password]');
        $this->form_validation->set_rules('terms',    'Terms',    'required');

        if ($this->input->method() !== 'post' || !$this->form_validation->run()) {
            return $this->render('auth/signup', array('title' => 'Sign up'), 'layout/auth');
        }

        $mobile = $this->input->post('mobile');
        $email  = strtolower($this->input->post('email'));

        if ($existing = $this->user_model->find_by_mobile($mobile)) {
            if (empty($existing['last_login_at'])) {
                // Made for them when they booked by phone, WhatsApp or Quick book: let them set a password.
                $this->session->set_userdata('reset_prefill', $mobile);
                $this->flash('info', 'You already have an account with us from an earlier booking. Verify your mobile and set a password to sign in.');
                redirect(site_url('forgot-password'));
            }
            $this->flash('error', 'An account with that mobile number already exists. Please sign in.');
            redirect(site_url('login'));
        }
        if ($this->user_model->find_by_email($email)) {
            $this->flash('error', 'An account with that email already exists. Please sign in.');
            redirect(site_url('login'));
        }

        $user_id = $this->user_model->create(array(
            'name'     => $this->input->post('name'),
            'mobile'   => $mobile,
            'email'    => $email,
            'area'     => $this->input->post('area'),
            'city'     => $this->input->post('city'),
            'password' => $this->input->post('password'),
        ));

        // Dev shortcut - skip OTP entirely (config-gated, off in production).
        if (ENVIRONMENT !== 'production' && $this->config->item('dev_auto_verify_otp')) {
            $this->user_model->mark_mobile_verified($user_id);
            $this->_set_session($user_id);
            $this->flash('success', 'Welcome! (Dev mode: mobile auto-verified, OTP skipped.)');
            redirect(site_url('account'));
        }

        $this->_set_session($user_id);

        $issued = $this->_otp_send('signup', $mobile, $email);
        $this->flash($issued['ok'] ? 'success' : 'warning', $issued['message']);
        redirect(site_url('signup/verify'));
    }

    public function verify_otp()
    {
        $user = $this->_require_session_user();
        if (!empty($user['mobile_verified_at'])) {
            redirect(site_url('account'));
        }

        if ($this->input->method() === 'post') {
            $this->form_validation->set_rules('code', 'Code', 'trim|required|exact_length[6]|numeric');
            if ($this->form_validation->run()) {
                $r = $this->_otp_check('signup', $user['mobile'], $this->input->post('code'));
                if ($r['ok']) {
                    $this->user_model->mark_mobile_verified($user['id']);
                    $this->_set_session($user['id']);
                    $this->flash('success', 'Mobile verified - welcome aboard!');
                    redirect(site_url('account'));
                }
                $this->flash('error', $r['reason']);
            }
        }

        $this->render('auth/verify', array(
            'title'     => 'Verify your mobile',
            'mobile'    => $user['mobile'],
            'via'       => $this->_otp_via('signup'),
            'email_hint'=> $this->_usable_email($user['email'] ?? '') ? self::mask_email($user['email']) : '',
            'cooldown'  => (int) $this->config->item('otp_resend_cooldown'),
        ), 'layout/auth');
    }

    public function resend_otp()
    {
        $user = $this->_require_session_user();
        $via = in_array($this->input->post('via'), array('sms', 'whatsapp', 'email'), TRUE) ? $this->input->post('via') : 'sms';
        $r = $this->_otp_send('signup', $user['mobile'], $user['email'] ?? '', $via);
        $this->flash($r['ok'] ? 'success' : 'error', $r['message']);
        redirect(site_url('signup/verify'));
    }

    // --- Login -------------------------------------------------------------

    public function login()
    {
        if (!empty($this->user)) {
            redirect(site_url('account'));
        }

        if ($this->input->method() === 'post') {
            $this->form_validation->set_rules('identifier', 'Mobile or email', 'trim|required');
            $this->form_validation->set_rules('password',   'Password',        'required');

            if ($this->form_validation->run()) {
                $u = $this->user_model->find_by_login(trim($this->input->post('identifier')));

                if (!$u || !$u['is_active']) {
                    $this->flash('error', 'No account found with those details.');
                } elseif ($this->user_model->is_locked($u)) {
                    $minutes = ceil((strtotime($u['locked_until']) - time()) / 60);
                    $this->flash('error', "Account temporarily locked. Try again in $minutes minute(s).");
                } elseif (!password_verify($this->input->post('password'), $u['password_hash'])) {
                    $this->user_model->record_failed_login($u['id']);
                    $this->flash('error', 'Incorrect password.');
                } else {
                    $this->user_model->record_login($u['id']);

                    // Dev shortcut: backfill verification on login too, so
                    // accounts created before dev_auto_verify_otp was on
                    // don't get stuck at the OTP wall.
                    if (ENVIRONMENT !== 'production'
                        && $this->config->item('dev_auto_verify_otp')
                        && empty($u['mobile_verified_at'])) {
                        $this->user_model->mark_mobile_verified($u['id']);
                    }

                    $this->_set_session($u['id']);

                    if (!ymo_user_is_verified($this->user)) {
                        $sent = $this->_otp_send('signup', $this->user['mobile'], $this->user['email'] ?? '');
                        $this->flash($sent['ok'] ? 'warning' : 'error', 'Please verify your mobile to continue. '.$sent['message']);
                        redirect(site_url('signup/verify'));
                    }

                    $next = $this->input->get('next') ?: $this->input->post('next');
                    redirect($next ? site_url($next) : site_url('account'));
                }
            }
        }

        $this->render('auth/login', array(
            'title' => 'Sign in',
            'next'  => $this->input->get('next'),
        ), 'layout/auth');
    }

    public function logout()
    {
        $this->session->sess_destroy();
        $this->flash('success', 'Signed out. Drive safe!');
        redirect(site_url('/'));
    }

    // --- Forgot / reset password (SMS OTP) ---------------------------------

    public function forgot()
    {
        if ($this->input->method() === 'post') {
            $this->form_validation->set_rules('mobile', 'Mobile', 'trim|required|regex_match[/^[6-9]\d{9}$/]');
            if ($this->form_validation->run()) {
                $mobile = trim($this->input->post('mobile'));
                $u = $this->user_model->find_by_mobile($mobile);
                $this->session->set_userdata('reset_mobile', $mobile);
                $this->session->unset_userdata('reset_prefill');
                if ($u && $u['is_active']) {
                    $issued = $this->_otp_send('reset', $mobile, $u['email'] ?? '');
                    if (!$issued['ok']) {
                        log_message('error', '[auth] Password reset OTP failed for '.$mobile.': '.$issued['message']);
                    }
                    if ($issued['ok'] && $issued['via'] !== 'sms') {
                        $this->flash('info', $issued['message']);
                        redirect(site_url('reset-password'));
                    }
                }
                // Don't leak account existence.
                $this->flash('info', 'If an account exists for that mobile, we sent a verification code by SMS.');
                redirect(site_url('reset-password'));
            }
        }
        $this->render('auth/forgot', array(
            'title'   => 'Reset password',
            'prefill' => (string) $this->session->userdata('reset_prefill'),
        ), 'layout/auth');
    }

    public function reset()
    {
        $mobile = trim((string) $this->session->userdata('reset_mobile'));
        if ($mobile === '' || !preg_match('/^[6-9]\d{9}$/', $mobile)) {
            redirect(site_url('forgot-password'));
        }

        if ($this->input->method() === 'post') {
            $this->form_validation->set_rules('code',     'Code',     'trim|required|exact_length[6]|numeric');
            $this->form_validation->set_rules('password', 'Password', 'required|min_length['.(int) $this->config->item('auth_password_min').']');
            $this->form_validation->set_rules('confirm',  'Confirm',  'required|matches[password]');

            if ($this->form_validation->run()) {
                $r = $this->_otp_check('reset', $mobile, $this->input->post('code'));
                if ($r['ok']) {
                    $u = $this->user_model->find_by_mobile($mobile);
                    if ($u) {
                        $this->user_model->update_password($u['id'], $this->input->post('password'));
                        if (empty($u['mobile_verified_at']) && $r['via'] !== 'email') {
                            $this->user_model->mark_mobile_verified($u['id']); // an SMS/WhatsApp code proves the number
                        }
                    }
                    $this->session->unset_userdata('reset_mobile');
                    $this->flash('success', 'Password updated. Please sign in.');
                    redirect(site_url('login'));
                }
                $this->flash('error', $r['reason']);
            }
        }

        $this->render('auth/reset', array(
            'title'    => 'Set a new password',
            'mobile'   => $mobile,
            'via'      => $this->_otp_via('reset'),
            'email_hint' => (string) $this->session->userdata('otp_email_hint_reset'),
            'cooldown' => (int) $this->config->item('otp_resend_cooldown'),
        ), 'layout/auth');
    }

    public function resend_reset_otp()
    {
        $mobile = trim((string) $this->session->userdata('reset_mobile'));
        if ($mobile === '' || !preg_match('/^[6-9]\d{9}$/', $mobile)) {
            redirect(site_url('forgot-password'));
        }

        $via = in_array($this->input->post('via'), array('sms', 'whatsapp', 'email'), TRUE) ? $this->input->post('via') : 'sms';
        $u = $this->user_model->find_by_mobile($mobile);
        if ($u && $u['is_active']) {
            $r = $this->_otp_send('reset', $mobile, $u['email'] ?? '', $via);
            $this->flash($r['ok'] ? 'success' : 'error', $r['message']);
        } else {
            $this->flash('info', 'If an account exists for that mobile, we sent a verification code.');
        }
        redirect(site_url('reset-password'));
    }

    // --- OTP delivery: SMS, then WhatsApp, then email ----------------------

    /**
     * Send an OTP for $purpose ('signup' | 'reset').
     * Default order: SMS, then WhatsApp, then email (each only when the previous
     * could not be sent). $via forces where to start: 'whatsapp' tries WhatsApp
     * then email; 'email' goes straight to email.
     * The channel used is kept in the session so the check looks in the same place.
     *
     * @return array ok, via ('sms'|'whatsapp'|'email'|''), message
     */
    protected function _otp_send($purpose, $mobile, $email, $via = 'sms')
    {
        $email = strtolower(trim((string) $email));
        $chain = array('sms', 'whatsapp', 'email');
        $start = array_search($via, $chain, TRUE);
        $chain = array_slice($chain, $start === FALSE ? 0 : $start);
        if (!$this->_usable_email($email)) {
            $chain = array_values(array_diff($chain, array('email')));
        }
        if (!$chain) {
            return array('ok' => FALSE, 'via' => '', 'message' => 'There is no email address on this account. Please try SMS or WhatsApp, or call us.');
        }

        $failed = array();
        $last_error = '';
        foreach ($chain as $ch) {
            $r = $this->otp_service->issue($ch, $ch === 'email' ? $email : $mobile, $purpose);
            if ($r['ok']) {
                $this->_otp_remember($purpose, $ch, $ch === 'email' ? $email : '');
                $where = array(
                    'sms'      => 'by SMS to your mobile',
                    'whatsapp' => 'on WhatsApp to +91 '.substr(preg_replace('/\D/', '', (string) $mobile), -10),
                    'email'    => 'by email to '.self::mask_email($email).' (check spam too)',
                );
                $lead = $failed ? 'We could not send an '.($failed[0] === 'sms' ? 'SMS' : 'WhatsApp message').' right now, so we sent' : 'We sent';
                return array('ok' => TRUE, 'via' => $ch, 'message' => $lead.' a 6-digit code '.$where[$ch].'.');
            }
            $last_error = (string) $r['reason'];
            // Rate limits and cooldowns are deliberate: don't side-step them on another channel.
            if (!empty($r['cooldown']) || stripos($last_error, 'Too many') !== FALSE) {
                return array('ok' => FALSE, 'via' => '', 'message' => $last_error);
            }
            log_message('error', '[auth] '.$purpose.' OTP via '.$ch.' failed for '.$mobile.': '.$last_error);
            $failed[] = $ch;
        }
        return array('ok' => FALSE, 'via' => '', 'message' => $last_error ?: 'Could not send the code. Please try again.');
    }

    /** @return array ok, reason, via */
    protected function _otp_check($purpose, $mobile, $code)
    {
        $via = $this->_otp_via($purpose);
        $dest = $via === 'email' ? (string) $this->session->userdata('otp_email_'.$purpose) : $mobile;
        $r = $this->otp_service->verify($via, $dest, $purpose, $code);
        $r['via'] = $via;
        if ($r['ok']) {
            $this->session->unset_userdata(array('otp_via_'.$purpose, 'otp_email_'.$purpose, 'otp_email_hint_'.$purpose));
        }
        return $r;
    }

    protected function _otp_via($purpose)
    {
        $v = (string) $this->session->userdata('otp_via_'.$purpose);
        return in_array($v, array('sms', 'whatsapp', 'email'), TRUE) ? $v : 'sms';
    }

    protected function _otp_remember($purpose, $via, $email)
    {
        $this->session->set_userdata(array(
            'otp_via_'.$purpose        => $via,
            'otp_email_'.$purpose      => $email,
            'otp_email_hint_'.$purpose => $via === 'email' ? self::mask_email($email) : '',
        ));
    }

    protected function _usable_email($email)
    {
        $email = strtolower(trim((string) $email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return FALSE;
        }
        return !(function_exists('ymo_is_placeholder_email') && ymo_is_placeholder_email($email));
    }

    public static function mask_email($email)
    {
        $email = (string) $email;
        $at = strpos($email, '@');
        if ($at === FALSE) {
            return '';
        }
        $user = substr($email, 0, $at);
        $keep = mb_substr($user, 0, min(2, max(1, mb_strlen($user) - 1)));
        return $keep.str_repeat('*', max(2, mb_strlen($user) - mb_strlen($keep))).substr($email, $at);
    }

    // --- helpers -----------------------------------------------------------

    /**
     * Hydrate the session with the freshly persisted user row (so changes
     * to verification flags and name propagate immediately).
     */
    protected function _set_session($user_id)
    {
        $u = $this->user_model->find($user_id);
        if (!$u) {
            return;
        }
        unset($u['password_hash']);
        $this->session->set_userdata('user', $u);
        // Force a domain-scoped session cookie and drop stale host-only cookies.
        $this->session->sess_regenerate(FALSE);
        if (function_exists('ymo_expire_host_only_auth_cookies')) {
            ymo_expire_host_only_auth_cookies();
        }
        $this->user = $u;
    }

    protected function _require_session_user()
    {
        if (empty($this->user) || empty($this->user['id'])) {
            redirect(site_url('login'));
        }
        return $this->user;
    }
}
