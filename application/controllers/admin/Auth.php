<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Admin sign-in / sign-out. Uses the same `admin_users` table as the rest of
 * the admin area; sessions are stored in the same `ci_sessions` table but
 * under a separate session key (`admin`).
 */
class Auth extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('admin_model');
    }

    public function login()
    {
        if ($this->session->userdata('admin')) {
            redirect(admin_url('dashboard'));
        }
        // "Keep me signed in" on this device: straight back in (also after an app update signs everyone out).
        if ($this->input->method() !== 'post' && ($row = $this->admin_model->remember_restore())) {
            crm_admin_start_session($row, $row['login_at']);
            $this->session->unset_userdata('info'); // drop "signed out because the app was updated"
            redirect(admin_url('dashboard'));
        }

        if ($this->input->method() === 'post') {
            $this->form_validation->set_rules('email',    'Email or employee ID', 'trim|required|max_length[180]');
            $this->form_validation->set_rules('password', 'Password', 'required');

            if ($this->form_validation->run()) {
                $row = $this->admin_model->find_by_login($this->input->post('email'));
                if (!$row || !$row['is_active']) {
                    $this->session->set_flashdata('error', 'No matching admin account.');
                } elseif ($this->admin_model->is_locked($row)) {
                    $minutes = ceil((strtotime($row['locked_until']) - time()) / 60);
                    $this->session->set_flashdata('error', "Account locked for $minutes more minute(s).");
                } elseif (!password_verify($this->input->post('password'), $row['password_hash'])) {
                    $this->admin_model->record_failed_login($row['id']);
                    $this->session->set_flashdata('error', 'Incorrect password.');
                } else {
                    $row = crm_admin_start_session($row);
                    if ($this->input->post('remember')) {
                        $this->admin_model->remember_issue((int) $row['id'], (int) $row['login_at']);
                    }
                    redirect(admin_url('dashboard'));
                }
            }
        }

        $this->load->view('admin/auth/login', array(
            'title' => 'Admin sign-in',
        ));
    }

    public function logout()
    {
        $this->admin_model->remember_clear();
        $this->session->unset_userdata(array('admin', '_admin_deploy_epoch', '_deploy_epoch'));
        redirect(admin_url('login'));
    }
}
