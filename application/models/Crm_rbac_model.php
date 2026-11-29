<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Maps admin_users + crm_roles to permission keys for crm_can().
 */
class Crm_rbac_model extends CI_Model
{
    public function crm_role_slug_for_admin(array $admin)
    {
        if (!$this->db->table_exists('crm_roles')) {
            return (!empty($admin['role']) && $admin['role'] === 'admin') ? 'admin' : 'staff';
        }
        $rid = isset($admin['crm_role_id']) ? (int) $admin['crm_role_id'] : 0;
        if ($rid > 0) {
            $row = $this->db->get_where('crm_roles', array('id' => $rid))->row_array();

            return $row ? $row['slug'] : '';
        }

        return (!empty($admin['role']) && $admin['role'] === 'admin') ? 'admin' : 'sales_executive';
    }

    /**
     * @return string[] permission keys or ['*'] for superuser
     */
    public function permission_keys_for_admin(array $admin)
    {
        if (!$this->db->table_exists('crm_permissions')) {
            return array('*');
        }
        $this->ensure_permissions();

        $slug = $this->crm_role_slug_for_admin($admin);
        if ($slug === 'admin') {
            $q = $this->db->select('perm_key')->get('crm_permissions');

            return array_column($q->result_array(), 'perm_key');
        }

        $role_id = isset($admin['crm_role_id']) ? (int) $admin['crm_role_id'] : 0;
        if ($role_id <= 0) {
            $r = $this->db->get_where('crm_roles', array('slug' => $slug))->row_array();
            $role_id = $r ? (int) $r['id'] : 0;
        }
        if ($role_id <= 0) {
            return array('leads.view');
        }

        $rows = $this->db
            ->select('p.perm_key')
            ->from('crm_role_permissions rp')
            ->join('crm_permissions p', 'p.id = rp.permission_id')
            ->where('rp.role_id', $role_id)
            ->get()
            ->result_array();

        return array_column($rows, 'perm_key');
    }

    /**
     * Permissions added after the first RBAC release. A new key is granted to the roles that
     * already had the permission it was split out of, so nobody loses access when it appears;
     * the Service advisor role is left out of Bookings, Technicians and Packages on purpose
     * (advisors work from work orders; decided 29 Nov 2026).
     */
    const ADDED = array(
        // key => array(label, granted to roles holding any of these, roles left out)
        'bookings.manage'    => array('Open the Bookings list (website / phone bookings)', array('bookings.view'), array('service_advisor', 'service-advisor')),
        'technicians.manage' => array('Manage technicians (add, PINs, sign out phones)', array('team.view', 'team.manage', 'bookings.edit'), array('service_advisor', 'service-advisor')),
        'catalogue.view'     => array('View items (services & spare parts)', array('packages.view'), array()),
        'catalogue.edit'     => array('Edit items (services & spare parts)', array('packages.edit'), array()),
    );
    const RELABEL = array(
        'bookings.view' => 'View work orders, invoices & payments',
        'bookings.edit' => 'Create & update work orders, invoices & payments',
    );

    public function ensure_permissions()
    {
        static $done = FALSE;
        if ($done || !$this->db->table_exists('crm_permissions')) {
            return;
        }
        $done = TRUE;
        $have = array_column($this->db->select('id, perm_key')->get('crm_permissions')->result_array(), 'id', 'perm_key');
        $missing = array_diff_key(self::ADDED, $have);
        if ($missing) {
            $has_rp = $this->db->table_exists('crm_role_permissions') && $this->db->table_exists('crm_roles');
            $next = (int) $this->db->select_max('id', 'm')->get('crm_permissions')->row()->m;
            foreach ($missing as $key => $def) {
                $next++;
                $this->db->insert('crm_permissions', array('id' => $next, 'perm_key' => $key, 'label' => $def[0]));
                if (!$has_rp) {
                    continue;
                }
                $from = array_values(array_intersect_key($have, array_flip($def[1])));
                if (!$from) {
                    continue;
                }
                $this->db->select('DISTINCT rp.role_id', FALSE)->from('crm_role_permissions rp')
                    ->join('crm_roles r', 'r.id = rp.role_id')->where_in('rp.permission_id', $from);
                if ($def[2]) {
                    $this->db->where_not_in('r.slug', $def[2]);
                }
                foreach ($this->db->get()->result_array() as $r) {
                    $this->db->insert('crm_role_permissions', array('role_id' => (int) $r['role_id'], 'permission_id' => $next));
                }
            }
        }
        foreach (self::RELABEL as $key => $label) {
            if (isset($have[$key])) {
                $this->db->where('perm_key', $key)->where('label <>', $label)->update('crm_permissions', array('label' => $label));
            }
        }
    }
}
