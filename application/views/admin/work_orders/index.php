<?php defined('BASEPATH') OR exit('No direct script access allowed');
$S = Crm_work_order_model::STATUSES;
$badge = array('draft' => 'bg-secondary', 'in_progress' => 'bg-primary', 'on_hold' => 'bg-warning text-dark', 'ready' => 'bg-info text-dark', 'delivered' => 'bg-success', 'returned' => 'bg-dark');
$est_label = Crm_work_order_model::EST_STATUS;
$tab_icon = array('open' => 'pending_actions', 'draft' => 'radio_button_unchecked', 'in_progress' => 'hourglass_top', 'on_hold' => 'pause_circle', 'ready' => 'check_circle', 'delivered' => 'task_alt', 'returned' => 'undo', 'closed' => 'delete_sweep', 'all' => 'list');
$tag_class = function ($t) { return 'am-tag-'.(abs(crc32(mb_strtolower($t))) % 8); };
$url = function (array $set = array()) use ($tab, $ws, $q) {
    $qs = array_merge(array('tab' => $tab === 'in_progress' ? NULL : $tab, 'ws' => $ws, 'q' => $q), $set);
    $qs = array_filter($qs, function ($v) { return $v !== NULL && $v !== ''; });
    return admin_url('job-cards'.($qs ? '?'.http_build_query($qs) : ''));
};
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <?php if (count($workshops) > 1): ?>
    <select class="form-select form-select-sm" style="width:auto" onchange="location.href=this.value" aria-label="Workshop">
        <option value="<?= html_escape($url(array('ws' => NULL, 'p' => NULL))); ?>">All workshops</option>
        <?php foreach ($workshops as $slug => $w): ?>
            <option value="<?= html_escape($url(array('ws' => $slug, 'p' => NULL))); ?>" <?= $ws === $slug ? 'selected' : ''; ?>><?= html_escape($w['label']); ?></option>
        <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <form method="get" action="<?= admin_url('job-cards'); ?>" class="flex-grow-1" style="min-width:12rem;max-width:24rem">
        <?php if ($tab !== 'in_progress'): ?><input type="hidden" name="tab" value="<?= html_escape($tab); ?>"><?php endif; ?>
        <?php if ($ws !== ''): ?><input type="hidden" name="ws" value="<?= html_escape($ws); ?>"><?php endif; ?>
        <input class="form-control form-control-sm" type="search" name="q" value="<?= html_escape($q); ?>" placeholder="RO, customer, mobile, car number or tag…">
    </form>
    <?php if (!empty($can_edit)): ?>
    <a href="<?= admin_url('work-orders/new'); ?>" class="btn btn-sm btn-primary ms-auto d-none d-md-inline-flex"><span class="mi mi-sm mi-leading">add</span>New work order</a>
    <?php endif; ?>
</div>

<nav class="am-stabs" aria-label="Work order status">
    <?php foreach (Crm_work_order_model::TABS as $k => $label): $n = (int) ($counts[$k] ?? 0); ?>
        <a href="<?= $url(array('tab' => $k === 'in_progress' ? NULL : $k, 'p' => NULL)); ?>" class="<?= $tab === $k ? 'active' : ''; ?>" <?= $tab === $k ? 'aria-current="page"' : ''; ?>>
            <span class="mi" aria-hidden="true"><?= $tab_icon[$k]; ?></span><?= $label; ?>
            <span class="am-bub<?= $n ? '' : ' am-zero'; ?>"><?= number_format($n); ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<div id="list">
    <?php if (!$rows): ?>
        <div class="ymo-card"><p class="small ymo-muted mb-0"><?= $q !== '' ? 'No work order matches "'.html_escape($q).'".' : 'No work orders here yet.'; ?></p></div>
    <?php else: ?>
    <!-- Phones: one card per work order -->
    <div class="am-wo-list d-md-none">
        <?php foreach ($rows as $r):
            $total = (float) $r['grand_total']; $got = (float) $r['received']; $due = max(0, round(($r['invoice_number'] ? round($total) : $total) - $got, 2));
            $est = $r['estimate_info'] ? explode(':', $r['estimate_info'], 2) : NULL;
            $tags = Crm_work_order_model::split_tags($r['tags'] ?? ''); ?>
        <?php $gone = !empty($r['deleted_at']); ?>
        <<?= $gone ? 'div' : 'a'; ?> class="am-wo<?= $gone ? ' opacity-75' : ''; ?>"<?= $gone ? '' : ' href="'.admin_url('work-orders/'.(int) $r['id']).'"'; ?>>
            <div class="am-wo-top">
                <?php if ($gone): ?><span class="badge bg-danger mt-1" title="Deleted <?= html_escape(date('d M Y', strtotime($r['deleted_at']))); ?>">Deleted</span><?php else: ?>
                <span class="badge <?= $badge[$r['status']] ?? 'bg-light'; ?> mt-1"><?= $S[$r['status']] ?? $r['status']; ?></span><?php endif; ?>
                <div class="am-wo-nums"><?= html_escape($r['ro_number']); ?><?php if (!empty($r['invoice_number'])): ?> <span class="am-inv"><?= html_escape($r['invoice_number']); ?></span><?php endif; ?><?php if ($r['workshop'] !== '' && isset($workshops[$r['workshop']])): ?> · <?= html_escape($workshops[$r['workshop']]['label']); ?><?php endif; ?></div>
                <?php if ($est): ?><span class="am-wo-est am-est-<?= html_escape($est[1]); ?>">Est #<?= (int) $est[0]; ?> · <?= html_escape($est_label[$est[1]] ?? $est[1]); ?></span><?php endif; ?>
            </div>
            <div class="am-wo-name mt-1"><?= html_escape($r['customer_name']); ?> <span class="fw-normal ymo-muted">· <?= html_escape($r['customer_mobile']); ?></span></div>
            <div class="am-wo-car"><?= html_escape($r['vehicle_number']); ?> · <?= html_escape(trim($r['vehicle_make'].' '.$r['vehicle_variant'])); ?></div>
            <div class="am-amounts">
                <div><div class="am-k">Total</div><div class="am-v"><?= crm_inr($total, TRUE); ?></div></div>
                <div><div class="am-k">Received</div><div class="am-v am-green"><?= crm_inr($got, TRUE); ?></div></div>
                <div><?php if ($due > 0.5 && !in_array($r['status'], array('returned'), TRUE)): ?><div class="am-k">Outstanding</div><div class="am-v am-red"><?= crm_inr($due, TRUE); ?></div><?php elseif ($total > 0): ?><div class="am-k">&nbsp;</div><span class="mi am-paid-ok" title="Paid in full">price_check</span><?php endif; ?></div>
            </div>
            <?php if ($tags): ?><div class="am-tags"><?php foreach ($tags as $t): ?><span class="am-tag <?= $tag_class($t); ?>"><?= html_escape($t); ?></span><?php endforeach; ?></div><?php endif; ?>
            <div class="am-wo-foot">
                <span>Advisor: <?= html_escape($r['advisor_name'] ?: '—'); ?></span>
                <span class="text-end"><?= !empty($r['created_by_name']) ? 'By '.html_escape($r['created_by_name']).' · ' : ''; ?><?= html_escape(date('d M Y', strtotime($r['created_at']))); ?></span>
            </div>
            <?php if (!empty($r['expected_delivery_at']) && !in_array($r['status'], array('delivered', 'returned'), TRUE)): ?>
                <div class="small mt-1 <?= strtotime($r['expected_delivery_at']) < time() ? 'text-danger' : 'ymo-muted'; ?>">Promised <?= html_escape(date('d M, h:i A', strtotime($r['expected_delivery_at']))); ?></div>
            <?php endif; ?>
        </<?= $gone ? 'div' : 'a'; ?>>
        <?php endforeach; ?>
    </div>

    <!-- Tablets and desktop: table -->
    <div class="ymo-card p-0 d-none d-md-block">
    <div class="table-responsive">
    <table class="ymo-table mb-0" data-am-keep>
        <thead><tr><th>Work order</th><th>Customer &amp; car</th><th class="d-none d-lg-table-cell">Advisor</th><th class="d-none d-xl-table-cell">Opened</th><th class="text-end">Total</th><th class="text-end">Received</th><th class="text-end">Outstanding</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r):
            $total = (float) $r['grand_total']; $got = (float) $r['received']; $due = max(0, round(($r['invoice_number'] ? round($total) : $total) - $got, 2));
            $est = $r['estimate_info'] ? explode(':', $r['estimate_info'], 2) : NULL;
            $tags = Crm_work_order_model::split_tags($r['tags'] ?? ''); ?>
            <?php $gone = !empty($r['deleted_at']); ?>
            <tr<?= $gone ? ' class="opacity-75"' : ' style="cursor:pointer" onclick="if(!event.target.closest(\'a\'))location.href=\''.admin_url('work-orders/'.(int) $r['id']).'\'"'; ?>>
                <td>
                    <?php if ($gone): ?><span class="fw-semibold"><?= html_escape($r['ro_number']); ?></span><?php else: ?>
                    <a href="<?= admin_url('work-orders/'.(int) $r['id']); ?>" class="fw-semibold text-reset text-decoration-none"><?= html_escape($r['ro_number']); ?></a><?php endif; ?>
                    <?php if (!empty($r['invoice_number'])): ?><span class="small fw-semibold" style="color:var(--ymo-primary-dark)"><?= html_escape($r['invoice_number']); ?></span><?php endif; ?><br>
                    <?php if ($gone): ?><span class="badge bg-danger" title="Deleted <?= html_escape(date('d M Y', strtotime($r['deleted_at']))); ?>">Deleted</span><?php else: ?>
                    <span class="badge <?= $badge[$r['status']] ?? 'bg-light'; ?>"><?= $S[$r['status']] ?? $r['status']; ?></span><?php endif; ?>
                    <?php if ($r['workshop'] !== '' && isset($workshops[$r['workshop']])): ?><span class="small ymo-muted ms-1"><?= html_escape($workshops[$r['workshop']]['label']); ?></span><?php endif; ?>
                    <?php if ($est): ?><br><span class="am-wo-est am-est-<?= html_escape($est[1]); ?>" style="margin-left:0">Est #<?= (int) $est[0]; ?> · <?= html_escape($est_label[$est[1]] ?? $est[1]); ?></span><?php endif; ?>
                </td>
                <td>
                    <strong><?= html_escape($r['customer_name']); ?></strong> <span class="small ymo-muted"><?= html_escape($r['customer_mobile']); ?></span><br>
                    <span class="small"><?= html_escape($r['vehicle_number']); ?> · <?= html_escape(trim($r['vehicle_make'].' '.$r['vehicle_variant'])); ?></span>
                    <?php if (!empty($r['booking_reference'])): ?><span class="badge bg-light text-dark border ms-1"><?= html_escape($r['booking_reference']); ?></span><?php endif; ?>
                    <?php if ($tags): ?><div class="am-tags mt-1"><?php foreach ($tags as $t): ?><span class="am-tag <?= $tag_class($t); ?>"><?= html_escape($t); ?></span><?php endforeach; ?></div><?php endif; ?>
                </td>
                <td class="small d-none d-lg-table-cell"><?= html_escape($r['advisor_name'] ?: '—'); ?><?php if (!empty($r['created_by_name']) && $r['created_by_name'] !== $r['advisor_name']): ?><br><span class="ymo-muted">by <?= html_escape($r['created_by_name']); ?></span><?php endif; ?></td>
                <td class="small d-none d-xl-table-cell"><?= html_escape(date('d M Y', strtotime($r['created_at']))); ?>
                    <?php if (!empty($r['expected_delivery_at']) && !in_array($r['status'], array('delivered', 'returned'), TRUE)): ?>
                        <br><span class="<?= strtotime($r['expected_delivery_at']) < time() ? 'text-danger' : 'ymo-muted'; ?>">Due <?= html_escape(date('d M, H:i', strtotime($r['expected_delivery_at']))); ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-end text-nowrap"><?= crm_inr($total, TRUE); ?></td>
                <td class="text-end text-nowrap am-green"><?= crm_inr($got, TRUE); ?></td>
                <td class="text-end text-nowrap"><?php if ($due > 0.5 && $r['status'] !== 'returned'): ?><span class="am-red fw-semibold"><?= crm_inr($due, TRUE); ?></span><?php elseif ($total > 0): ?><span class="mi am-paid-ok" title="Paid in full">price_check</span><?php else: ?>—<?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    </div>
    <?php endif; ?>
</div>
<div class="px-1"><?= crm_list_pager($pager); ?></div>
