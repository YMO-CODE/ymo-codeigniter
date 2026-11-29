<?php defined('BASEPATH') OR exit('No direct script access allowed');
/*
 * Phone bottom bar (hidden on tablets and desktop). Four places picked from what the
 * signed-in role can open, plus a centre "+" for the thing that role creates most.
 * "More" opens the full menu drawer.
 */
$can = function ($perm) { return !function_exists('crm_can') || crm_can($perm); };
$crm = function_exists('crm_can');
$on = function () { foreach (func_get_args() as $s) { if (admin_nav_active($s)) { return TRUE; } } return FALSE; };
$slots = array();
if ($can('dashboard.view')) { $slots[] = array('dashboard', 'home', 'Home', $on('dashboard')); }
if ($can('bookings.view')) {
    $slots[] = array('work-orders', 'assignment', 'Work orders', $on('job-cards', 'work-orders'));
} elseif ($crm && crm_can('leads.view')) {
    $slots[] = array('leads', 'person_search', 'Leads', $on('leads'));
} elseif ($crm && crm_can('campaigns.view')) {
    $slots[] = array('campaigns', 'campaign', 'Campaigns', $on('campaigns'));
}
$plus = NULL;
if ($can('bookings.edit')) {
    $plus = array('work-orders/new', 'Work order');
} elseif ($crm && crm_can('leads.edit')) {
    $plus = array('leads/new', 'Lead');
} elseif ($crm && crm_can('campaigns.edit')) {
    $plus = array('campaigns/new', 'Campaign');
}
if ($can('bookings.view')) {
    $slots[] = array('invoices', 'receipt_long', 'Billing', $on('invoices', 'payments', 'billing-setup'));
} elseif ($crm && crm_can('leads.view')) {
    $slots[] = array('inbox', 'forum', 'Inbox', $on('inbox', 'ymochat'));
} elseif ($crm && crm_can('recruitment.view')) {
    $slots[] = array('recruitment', 'badge', 'Recruitment', $on('recruitment'));
}
if (count($slots) < 3 && $can('catalogue.view')) { $slots[] = array('catalogue', 'inventory_2', 'Items', $on('catalogue')); }
?>
<nav class="am-bottom" aria-label="Main">
    <?php foreach (array_slice($slots, 0, 2) as $s): ?>
        <a href="<?= admin_url($s[0]); ?>" class="<?= $s[3] ? 'active' : ''; ?>"><span class="mi" aria-hidden="true"><?= $s[1]; ?></span><?= $s[2]; ?></a>
    <?php endforeach; ?>
    <?php if ($plus): ?>
        <a href="<?= admin_url($plus[0]); ?>" class="am-plus" aria-label="New <?= html_escape(strtolower($plus[1])); ?>"><span class="mi" aria-hidden="true">add</span><?= html_escape($plus[1]); ?></a>
    <?php endif; ?>
    <?php foreach (array_slice($slots, 2, 2) as $s): ?>
        <a href="<?= admin_url($s[0]); ?>" class="<?= $s[3] ? 'active' : ''; ?>"><span class="mi" aria-hidden="true"><?= $s[1]; ?></span><?= $s[2]; ?></a>
    <?php endforeach; ?>
    <button type="button" data-bs-toggle="offcanvas" data-bs-target="#ymoAdminDrawer" aria-controls="ymoAdminDrawer"><span class="mi" aria-hidden="true">menu</span>More</button>
</nav>
