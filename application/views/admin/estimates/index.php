<?php defined('BASEPATH') OR exit('No direct script access allowed');
$S = Crm_estimate_model::STATUSES;
$tab_icon = array('draft' => 'radio_button_unchecked', 'sent' => 'send', 'refused' => 'thumb_down', 'approved' => 'thumb_up', 'converted' => 'move_down', 'all' => 'list');
$st_icon = array('draft' => 'radio_button_checked', 'sent' => 'send', 'refused' => 'thumb_down', 'approved' => 'thumb_up', 'converted' => 'task_alt');
$url = function (array $set = array()) use ($tab, $q) {
    $qs = array_filter(array_merge(array('tab' => $tab === 'draft' ? NULL : $tab, 'q' => $q), $set), function ($v) { return $v !== NULL && $v !== ''; });
    return admin_url('estimates'.($qs ? '?'.http_build_query($qs) : ''));
};
?>
<style>
.es-card { display: flex; gap: .9rem; background: #fff; border-radius: 1rem; padding: .95rem 1rem; box-shadow: var(--ymo-shadow-sm); text-decoration: none; color: inherit; position: relative; }
.es-card:hover { box-shadow: var(--ymo-shadow); }
.es-card .es-ic { font-size: 2.4rem; flex: 0 0 auto; }
.es-card .es-no { font-size: .85rem; color: #5f6368; }
.es-card .es-name { font-size: 1.1rem; font-weight: 500; line-height: 1.3; }
.es-card .es-car { font-size: .95rem; line-height: 1.35; }
.es-card .es-by { font-size: .82rem; color: #5f6368; margin-top: .3rem; }
.es-card .es-sup { font-size: .82rem; color: #1f4fbf; }
.es-card .es-ro { position: absolute; top: .8rem; right: .9rem; background: #0b57d0; color: #fff; border-radius: 1rem; font-size: .78rem; font-weight: 600; padding: .12rem .6rem; }
.es-card .es-amt { position: absolute; bottom: .8rem; right: .9rem; font-weight: 600; }
</style>
<div class="okw">
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <form method="get" action="<?= admin_url('estimates'); ?>" class="flex-grow-1" style="min-width:12rem">
        <?php if ($tab !== 'draft'): ?><input type="hidden" name="tab" value="<?= html_escape($tab); ?>"><?php endif; ?>
        <input class="form-control form-control-sm" type="search" name="q" value="<?= html_escape($q); ?>" placeholder="ES, RO, customer, mobile or car number…">
    </form>
    <?php if (crm_can('bookings.edit')): ?><a href="<?= admin_url('estimates/new'); ?>" class="btn btn-sm btn-primary d-none d-md-inline-flex"><span class="mi mi-sm mi-leading">add</span>Estimate</a><?php endif; ?>
</div>

<nav class="am-stabs" aria-label="Estimate status">
    <?php foreach ($S + array('all' => 'All') as $k => $label): $n = (int) ($counts[$k] ?? 0); ?>
        <a href="<?= $url(array('tab' => $k === 'draft' ? NULL : $k, 'p' => NULL)); ?>" class="<?= $tab === $k ? 'active' : ''; ?>">
            <span class="mi" aria-hidden="true"><?= $tab_icon[$k]; ?></span><?= $label; ?>
            <span class="am-bub<?= $n ? '' : ' am-zero'; ?>"><?= number_format($n); ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<div id="list" class="d-flex flex-column gap-2">
    <?php if (!$rows): ?>
        <div class="ymo-card"><p class="small ymo-muted mb-0"><?= $q !== '' ? 'No estimate matches "'.html_escape($q).'".' : 'No estimates here.'; ?></p></div>
    <?php endif; ?>
    <?php foreach ($rows as $r): ?>
    <a class="es-card" href="<?= admin_url('estimates/'.(int) $r['id']); ?>">
        <span class="mi es-ic ok-s-<?= html_escape($r['status']); ?>" aria-hidden="true"><?= $st_icon[$r['status']] ?? 'radio_button_checked'; ?></span>
        <span class="flex-grow-1" style="min-width:0;padding-right:4.5rem">
            <span class="es-no d-block"><?= html_escape($r['es_number']); ?></span>
            <span class="es-name d-block"><?= html_escape($r['customer_name']); ?></span>
            <span class="es-car d-block"><?= html_escape(trim($r['vehicle_number'].' • '.$r['vehicle_make'].' • '.$r['vehicle_variant'], ' •')); ?></span>
            <span class="es-by d-block">Created by: <?= html_escape($r['created_by_name'] ?: '—'); ?> on: <?= html_escape(date('D - d M Y', strtotime($r['created_at']))); ?></span>
            <span class="es-sup d-block">Supervisor: <?= html_escape($r['advisor_name'] ?: '—'); ?></span>
        </span>
        <?php if (!empty($r['ro_number'])): ?><span class="es-ro"><?= html_escape($r['ro_number']); ?></span><?php endif; ?>
        <span class="es-amt"><?= crm_inr($r['grand_total'], TRUE); ?></span>
    </a>
    <?php endforeach; ?>
</div>
<div class="px-1"><?= crm_list_pager($pager); ?></div>
</div>
