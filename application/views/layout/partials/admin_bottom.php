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
    <?php if ($plus && $can('bookings.edit')): ?>
        <button type="button" class="am-plus" data-bs-toggle="offcanvas" data-bs-target="#okPlus" aria-controls="okPlus" aria-label="New"><span class="mi" aria-hidden="true">add</span>New</button>
    <?php elseif ($plus): ?>
        <a href="<?= admin_url($plus[0]); ?>" class="am-plus" aria-label="New <?= html_escape(strtolower($plus[1])); ?>"><span class="mi" aria-hidden="true">add</span><?= html_escape($plus[1]); ?></a>
    <?php endif; ?>
    <?php foreach (array_slice($slots, 2, 2) as $s): ?>
        <a href="<?= admin_url($s[0]); ?>" class="<?= $s[3] ? 'active' : ''; ?>"><span class="mi" aria-hidden="true"><?= $s[1]; ?></span><?= $s[2]; ?></a>
    <?php endforeach; ?>
    <button type="button" data-bs-toggle="offcanvas" data-bs-target="#ymoAdminDrawer" aria-controls="ymoAdminDrawer"><span class="mi" aria-hidden="true">menu</span>More</button>
</nav>
<?php if ($plus && $can('bookings.edit')): /* OkMechanic-style "+" sheet */ ?>
<div class="offcanvas offcanvas-bottom ok-plus" tabindex="-1" id="okPlus" aria-label="Create new">
    <div class="ok-grab"></div>
    <nav class="ok-sheet-list pb-3">
        <a href="<?= admin_url('estimates/new'); ?>"><span class="mi" style="color:#f28b82">calculate</span>Estimate</a>
        <a href="<?= admin_url('work-orders/new'); ?>"><span class="mi" style="color:#8ab4f8">assignment</span>Work order</a>
        <?php if ($can('bookings.manage')): ?><hr><a href="<?= admin_url('bookings/new'); ?>"><span class="mi" style="color:#e8eaed">calendar_month</span>Appointment (booking)</a><?php endif; ?>
        <?php if ($crm && crm_can('leads.edit')): ?><a href="<?= admin_url('leads/new'); ?>"><span class="mi" style="color:#e8eaed">filter_alt</span>Lead</a><?php endif; ?>
        <?php if ($crm && crm_can('tasks.edit')): ?><a href="<?= admin_url('tasks/new'); ?>"><span class="mi" style="color:#e8eaed">task_alt</span>To do</a><?php endif; ?>
    </nav>
</div>
<?php endif; ?>
