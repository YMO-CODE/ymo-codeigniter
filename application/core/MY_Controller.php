<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Base controller for the booking app. Provides:
 *   - render($view, $data, $layout) — wraps the view in a chrome layout
 *   - flash($type, $msg)            — short helper for session flash messages
 *   - $this->user                   — currently signed-in customer (or NULL)
 *
 * Authenticated areas extend Customer_Controller; admin areas extend
 * Admin_Controller — both enforce auth in their constructors.
 */
class MY_Controller extends CI_Controller
{
    /** @var array|null Cached customer session row, or NULL if signed out. */
    public $user;

    public function __construct()
    {
        parent::__construct();
        ymo_load_db_settings();
        $this->user = $this->session->userdata('user') ?: NULL;
    }

    /**
     * Render a view inside the public layout.
     *
     * @param string $view   View name (e.g. 'auth/login')
     * @param array  $data   Data passed to the view
     * @param string $layout Layout to wrap with (defaults to 'layout/main')
     */
    protected function render($view, array $data = array(), $layout = 'layout/main')
    {
        $data['content'] = $this->load->view($view, $data, TRUE);
        $this->load->view($layout, $data);
    }

    /**
     * Set a flash message that survives one redirect.
     *
     * @param string $type One of: success, error, warning, info
     * @param string $msg
     */
    protected function flash($type, $msg)
    {
        $this->session->set_flashdata($type, $msg);
    }
}

/**
 * Base controller for routes that REQUIRE a signed-in customer.
 */
class Customer_Controller extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (empty($this->user) || empty($this->user['id'])) {
            $this->flash('error', 'Please sign in to continue.');
            redirect(site_url('login?next='.urlencode(uri_string())));
        }
        if (!ymo_user_is_verified($this->user)) {
            $this->flash('warning', 'Please verify your mobile to continue.');
            redirect(site_url('signup/verify'));
        }
    }
}

/**
 * Base controller for /admin routes. Requires an active admin session.
 */
class Admin_Controller extends CI_Controller
{
    /** @var array|null */
    public $admin;

    public function __construct()
    {
        parent::__construct();
        ymo_load_db_settings();
        // PHP sessions send "no-store", which stops phones keeping the previous page for the Back
        // button: going back then reloads it and shows a blank white screen while it loads.
        // "no-cache" still makes every new visit ask the server; Back can show the page instantly.
        if (!headers_sent()) {
            header_remove('Pragma');
            header_remove('Expires');
            header('Cache-Control: private, no-cache, max-age=0');
        }
        $this->admin = $this->session->userdata('admin') ?: NULL;
        if (empty($this->admin) || empty($this->admin['id'])) {
            // "Keep me signed in": restore from the device cookie instead of asking for the password.
            $this->load->model('admin_model');
            $row = $this->admin_model->remember_restore();
            if (!$row) {
                $this->_remember_next();
                redirect(admin_url('login'));
            }
            $this->admin = crm_admin_start_session($row, $row['login_at']);
        }
        // Signed out if their access changed since they signed in (role edited, role changed, switched off).
        if ($this->db->table_exists('crm_roles')) {
            $this->load->model('crm_rbac_model');
            if (!$this->crm_rbac_model->session_still_valid($this->admin)) {
                $this->load->model('admin_model');
                $this->admin_model->remember_clear((int) $this->admin['id']);
                $this->session->unset_userdata('admin');
                $this->session->set_flashdata('info', 'Your access was changed. Please sign in again.');
                $this->_remember_next();
                redirect(admin_url('login'));
            }
        }
        if (function_exists('crm_refresh_permissions')) {
            crm_refresh_permissions();
            $this->admin = $this->session->userdata('admin') ?: $this->admin;
        }
    }

    /** Page to come back to after signing in (e.g. the lead an alert was about). GET pages only. */
    protected function _remember_next()
    {
        if ($this->input->method() === 'get' && !$this->input->is_ajax_request()) {
            $uri = (string) $this->input->server('REQUEST_URI');
            if ($uri !== '' && $uri[0] === '/' && strpos($uri, '//') !== 0) {
                $this->session->set_userdata('admin_next', mb_substr($uri, 0, 500));
            }
        }
    }

    protected function render($view, array $data = array(), $layout = 'layout/admin')
    {
        $data['content'] = $this->load->view($view, $data, TRUE);
        $this->load->view($layout, $data);
    }

    protected function flash($type, $msg)
    {
        $this->session->set_flashdata($type, $msg);
    }

    /** @param string $perm_key e.g. bookings.view */
    protected function require_perm($perm_key)
    {
        if (!$this->db->table_exists('crm_permissions')) {
            return;
        }
        if (!function_exists('crm_can') || !crm_can($perm_key)) {
            // Opening a page (a link, a bookmark, the installed app's start page) they no longer
            // have: go Home with a note instead of a dead end. Form posts and AJAX still get 403.
            $uri = trim((string) $this->uri->uri_string(), '/');
            $home = in_array($uri, array('', 'dashboard', 'admin', 'admin/dashboard'), TRUE);
            if ($this->input->method() === 'get' && !$this->input->is_ajax_request() && !$home) {
                $this->session->set_flashdata('warning', "You don't have access to that page.");
                redirect(admin_url('dashboard'));
            }
            show_error('You do not have permission to access this area.', 403, 'Forbidden');
        }
    }
}

/**
 * Public marketing site (www host). No customer auth; links out to booking subdomain.
 */
class Marketing_Controller extends MY_Controller
{
    /** @var array SEO + content defaults for the active page */
    protected $page_meta = array();

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('marketing');
    }

    protected function render_marketing($view, array $data = array())
    {
        $this->output->set_header('Cache-Control: no-cache, must-revalidate');
        $this->output->set_header('Pragma: no-cache');
        $data = array_merge($this->page_meta, $data);
        if (!empty($data['meta_robots'])) {
            $this->output->set_header('X-Robots-Tag: '.$data['meta_robots']);
        }
        if (empty($data['canonical_path'])) {
            $data['canonical_path'] = trim($this->uri->uri_string(), '/');
        }
        $page_for_og = (isset($data['page']) && is_array($data['page'])) ? $data['page'] : $data;
        $resolved_og = marketing_resolve_og_image($data['canonical_path'], $page_for_og);
        $data['og_image'] = $resolved_og;
        if (isset($data['page']) && is_array($data['page'])) {
            $data['page']['og_image'] = $resolved_og;
        }
        $path = isset($data['canonical_path']) ? (string) $data['canonical_path'] : '';
        $page_row = (isset($data['page']) && is_array($data['page'])) ? $data['page'] : array();
        $view = marketing_marketing_view($view, $path, $page_row);
        $theme_v2 = marketing_is_theme_v2($path, $page_row);
        $data['marketing_theme_v2'] = $theme_v2;
        if (empty($data['page_class'])) {
            $page_class = $theme_v2
                ? 'ymo-marketing md-theme ymo-theme-v2'
                : 'ymo-marketing md-theme';
            if ($theme_v2 && function_exists('marketing_v2_card_skin') && marketing_v2_card_skin() === 'instrument') {
                $page_class .= ' ymo-v2-skin-instrument';
            }
            $data['page_class'] = $page_class;
        }
        $data['marketing_card_skin'] = ($theme_v2 && function_exists('marketing_v2_card_skin'))
            ? marketing_v2_card_skin()
            : 'default';
        $data['content'] = $this->load->view($view, $data, TRUE);
        $this->load->view('layout/marketing', $data);
    }
}

/**
 * Base controller for CRM admin modules. Ensures CRM tables exist.
 */
class Crm_Controller extends Admin_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->db->table_exists('crm_leads')) {
            show_error(
                'CRM tables are not installed. Run database/crm_migration_v1.sql on your database.',
                503,
                'CRM not installed'
            );
        }
    }
}
