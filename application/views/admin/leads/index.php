<?php defined('BASEPATH') OR exit('No direct script access allowed');
$this->load->model('crm_ad_click_model');
$tab = (string) ($filters['stage_tab'] ?? 'open');
$who = (string) ($filters['who'] ?? 'me');
$qs_base = $_GET;
unset($qs_base['page']);
$url_with = function (array $changes) use ($qs_base) {
    $qs = array_merge($qs_base, $changes);
    foreach ($qs as $k => $v) {
        if ($v === NULL || $v === '') { unset($qs[$k]); }
    }
    return admin_url('leads'.($qs ? '?'.http_build_query($qs) : ''));
};
$open_count = (int) ($counts['new'] ?? 0) + (int) ($counts['contacted'] ?? 0) + (int) ($counts['quote_sent'] ?? 0);
$tabs = array('open' => array('Open', $open_count));
foreach ($stage_labels as $slug => $label) {
    $tabs[$slug] = array($label, (int) ($counts[$slug] ?? 0));
}
$tabs['all'] = array('All', NULL);
$active_filters = count(array_filter(array($filters['source_slug'] ?? '', $filters['assigned_to'] ?? '', $filters['due'] ?? '')));
$today_end = strtotime('today 23:59:59');
$lost_tab = $tab === 'lost';
$lost_reasons = crm_lead_lost_reasons();
$can_edit_lost = crm_can('leads.edit');
$can_edit_details = crm_can('leads.edit');
?>
<?php $this->load->view('admin/leads/_toolbar', array('mode' => 'list', 'sources' => $sources, 'filters' => $filters, 'can_edit' => $can_edit)); ?>

<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
    <div class="btn-group btn-group-sm" role="group" aria-label="Whose leads">
        <a href="<?= $url_with(array('who' => NULL)); ?>" class="btn <?= $who === 'me' ? 'btn-primary' : 'btn-outline-secondary'; ?>" title="Assigned to you, plus leads nobody owns yet">My leads</a>
        <a href="<?= $url_with(array('who' => 'all')); ?>" class="btn <?= $who === 'all' ? 'btn-primary' : 'btn-outline-secondary'; ?>">Everyone</a>
    </div>
    <form method="get" action="<?= admin_url('leads'); ?>" class="flex-grow-1" style="min-width:12rem;max-width:22rem">
        <?php foreach (array('stage', 'who', 'source', 'assigned_to', 'due', 'sort', 'luxury') as $keep): if (!empty($_GET[$keep])): ?>
            <input type="hidden" name="<?= $keep; ?>" value="<?= html_escape($_GET[$keep]); ?>">
        <?php endif; endforeach; ?>
        <input class="form-control form-control-sm" type="search" name="q" placeholder="Search name, mobile, car, area…" value="<?= html_escape((string) $filters['q']); ?>">
    </form>
    <?php $sort = (string) ($filters['sort'] ?? 'newest'); ?>
    <div class="btn-group btn-group-sm" role="group" aria-label="Sort leads">
        <a href="<?= $url_with(array('sort' => NULL)); ?>" class="btn <?= $sort !== 'call_first' ? 'btn-primary' : 'btn-outline-secondary'; ?>" title="Latest enquiry at the top">Newest</a>
        <a href="<?= $url_with(array('sort' => 'call_first')); ?>" class="btn <?= $sort === 'call_first' ? 'btn-primary' : 'btn-outline-secondary'; ?>" title="Overdue calls first, then new leads, then calls due today">Call first</a>
    </div>
    <a href="<?= $url_with(array('luxury' => empty($filters['luxury']) ? 1 : NULL)); ?>" class="btn btn-sm <?= !empty($filters['luxury']) ? 'btn-dark' : 'btn-outline-secondary'; ?>" title="Mercedes, BMW, Audi, JLR, Volvo, Porsche and other luxury makes">Luxury</a>
    <details class="ymo-filter-menu">
        <summary class="btn btn-sm <?= $active_filters ? 'btn-primary' : 'btn-outline-secondary'; ?>"><span class="mi mi-sm mi-leading">filter_list</span>Filter<?= $active_filters ? ' ('.$active_filters.')' : ''; ?></summary>
        <form method="get" action="<?= admin_url('leads'); ?>" class="ymo-card ymo-filter-pop">
            <?php foreach (array('stage', 'who', 'q', 'sort', 'luxury') as $keep): if (!empty($_GET[$keep])): ?>
                <input type="hidden" name="<?= $keep; ?>" value="<?= html_escape($_GET[$keep]); ?>">
            <?php endif; endforeach; ?>
            <label class="small ymo-muted mb-1">Source</label>
            <select name="source" class="form-select form-select-sm mb-2">
                <option value="">Any source</option>
                <?php foreach ($sources as $s): ?>
                    <option value="<?= html_escape($s['slug']); ?>" <?= ($filters['source_slug'] ?? '') === $s['slug'] ? 'selected' : ''; ?>><?= html_escape($s['label']); ?></option>
                <?php endforeach; ?>
            </select>
            <label class="small ymo-muted mb-1">Owner</label>
            <select name="assigned_to" class="form-select form-select-sm mb-2">
                <option value="">Any owner</option>
                <option value="unassigned" <?= ($filters['assigned_to'] ?? '') === 'unassigned' ? 'selected' : ''; ?>>Unassigned</option>
                <?php foreach ($admins as $a): ?>
                    <option value="<?= (int) $a['id']; ?>" <?= (string) ($filters['assigned_to'] ?? '') === (string) $a['id'] ? 'selected' : ''; ?>><?= html_escape($a['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <label class="small ymo-muted mb-1">Next call</label>
            <select name="due" class="form-select form-select-sm mb-3">
                <option value="">Any</option>
                <option value="overdue" <?= ($filters['due'] ?? '') === 'overdue' ? 'selected' : ''; ?>>Overdue</option>
                <option value="today" <?= ($filters['due'] ?? '') === 'today' ? 'selected' : ''; ?>>Due today</option>
                <option value="none" <?= ($filters['due'] ?? '') === 'none' ? 'selected' : ''; ?>>No next call set</option>
            </select>
            <div class="d-flex gap-2">
                <button class="btn btn-primary btn-sm flex-grow-1">Apply</button>
                <a class="btn btn-outline-secondary btn-sm" href="<?= $url_with(array('source' => NULL, 'assigned_to' => NULL, 'due' => NULL)); ?>">Clear</a>
            </div>
        </form>
    </details>
</div>

<div class="ymo-tabs mb-3">
    <?php foreach ($tabs as $slug => $t): ?>
        <a href="<?= $url_with(array('stage' => $slug === 'open' ? NULL : $slug)); ?>" class="<?= $tab === $slug ? 'active' : ''; ?>">
            <?= html_escape($t[0]); ?><?php if ($t[1] !== NULL): ?> <span class="count"><?= (int) $t[1]; ?></span><?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="ymo-card p-0">
    <table class="ymo-table mb-0">
        <thead><tr><th>Lead</th><th><?= $lost_tab ? 'Lost reason' : 'Next call'; ?></th><th>Location</th><th>Car</th><th>Stage</th><th>Source</th><th>Owner</th><th class="text-end"></th></tr></thead>
        <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="8" class="text-center py-4 ymo-muted"><?= $who === 'me' ? 'Nothing to call. Switch to Everyone to see the whole team\'s leads.' : 'No leads here.'; ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $l):
            $due = !empty($l['next_follow_up_at']) ? strtotime($l['next_follow_up_at']) : NULL;
            $is_open = in_array($l['stage'], crm_lead_open_stages(), TRUE);
            $tel = crm_tel_link($l['mobile']);
        ?>
            <tr class="ymo-row-link" data-href="<?= admin_url('leads/'.$l['id']); ?>">
                <td class="small">
                    <a href="<?= admin_url('leads/'.$l['id']); ?>" class="fw-semibold"><?= html_escape($l['name']); ?></a>
                    <?php if ((int) $l['priority'] > 0): ?><span class="badge badge-priority-high ms-1">!</span><?php endif; ?>
                    <br><span class="ymo-muted"><?= $l['mobile'] ? html_escape($l['mobile']) : '-'; ?></span>
                </td>
                <?php if ($l['stage'] === 'lost'): $lr = (string) ($l['lost_reason'] ?? ''); $ln = (string) ($l['lost_note'] ?? ''); ?>
                <td class="small ymo-lost" style="min-width:13rem">
                    <?php if ($lost_tab && $can_edit_lost): ?>
                        <select class="form-select form-select-sm ymo-lost-r" data-id="<?= (int) $l['id']; ?>" aria-label="Lost reason">
                            <?php if (!isset($lost_reasons[$lr])): ?><option value="" selected>Pick a reason</option><?php endif; ?>
                            <?php foreach ($lost_reasons as $k => $lab): ?><option value="<?= $k; ?>" <?= $k === $lr ? 'selected' : ''; ?>><?= html_escape($lab); ?></option><?php endforeach; ?>
                        </select>
                        <input type="text" class="form-control form-control-sm mt-1 ymo-lost-n" data-id="<?= (int) $l['id']; ?>" maxlength="500" placeholder="Details (optional)" value="<?= html_escape($ln); ?>" aria-label="Lost reason details">
                        <span class="ymo-lost-s ymo-muted" style="font-size:.75rem"></span>
                    <?php else: ?>
                        <span class="text-danger fw-semibold"><?= html_escape($lost_reasons[$lr] ?? 'Not given'); ?></span>
                        <?php if ($ln !== ''): ?><br><span class="ymo-muted"><?= html_escape($ln); ?></span><?php endif; ?>
                    <?php endif; ?>
                </td>
                <?php else: ?>
                <td class="small">
                    <?php if ($is_open && $due && $due < time()): ?>
                        <span class="text-danger fw-semibold">Overdue</span><br><span class="ymo-muted"><?= html_escape(date('d M, h:i A', $due)); ?></span>
                    <?php elseif ($is_open && $l['stage'] === 'new' && !$due): ?>
                        <span class="fw-semibold">Call now</span><br><span class="ymo-muted">new <?= html_escape(crm_time_ago($l['created_at'])); ?></span>
                    <?php elseif ($is_open && $due): ?>
                        <span class="<?= $due <= $today_end ? 'fw-semibold' : ''; ?>"><?= $due <= $today_end ? 'Today' : html_escape(date('D d M', $due)); ?></span><br><span class="ymo-muted"><?= html_escape(date('h:i A', $due)); ?></span>
                    <?php elseif ($is_open): ?>
                        <span class="text-warning fw-semibold">No date set</span>
                    <?php else: ?>
                        <span class="ymo-muted">-</span>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
                <?php
                $loc = crm_lead_field($l, 'address');
                $mk = (string) ($l['car_make'] ?? ''); $md = (string) ($l['car_model'] ?? '');
                if ($mk === '' && $md === '' && crm_lead_field($l, 'car_type') !== '') {
                    list($mk, $md) = $this->crm_lead_model->split_car(crm_lead_field($l, 'car_type'));
                }
                ?>
                <td class="small ymo-det" data-id="<?= (int) $l['id']; ?>" data-k="address" data-v="<?= html_escape($loc); ?>" style="min-width:8rem">
                    <span class="ymo-det-t"><?= $loc !== '' ? html_escape($loc) : '<span class="ymo-muted">'.($can_edit_details ? '+ add' : '-').'</span>'; ?></span>
                </td>
                <td class="small ymo-det ymo-det-car" data-id="<?= (int) $l['id']; ?>" data-make="<?= html_escape($mk); ?>" data-model="<?= html_escape($md); ?>" style="min-width:8rem">
                    <span class="ymo-det-t"><?php if ($mk !== '' || $md !== ''): ?><?= $mk !== '' ? '<span class="fw-semibold">'.html_escape($mk).'</span>'.(Crm_ad_click_model::is_luxury_make($mk) ? ' <span class="badge text-bg-dark">Luxury</span>' : '') : ''; ?><?= $md !== '' ? ($mk !== '' ? '<br>' : '').html_escape($md) : ''; ?><?php else: ?><span class="ymo-muted"><?= $can_edit_details ? '+ add' : '-'; ?></span><?php endif; ?></span>
                </td>
                <td><span class="badge <?= crm_lead_stage_badge($l['stage']); ?>"><?= html_escape(crm_lead_stage_label($l['stage'])); ?></span></td>
                <td class="small"><?= html_escape($l['source_label']); ?></td>
                <td class="small"><?= $l['assignee_name'] ? html_escape($l['assignee_name']) : '<span class="ymo-muted">Unassigned</span>'; ?></td>
                <td class="text-end text-nowrap">
                    <?php if ($tel): ?><a href="<?= $tel; ?>" class="btn btn-sm btn-outline-secondary" title="Call"><span class="mi mi-sm">call</span></a><?php endif; ?>
                    <a href="<?= admin_url('leads/'.$l['id'].'#log'); ?>" class="btn btn-sm btn-outline-primary">Log call</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($pages > 1): ?>
    <nav class="mt-3"><ul class="pagination flex-wrap">
    <?php for ($i = 1; $i <= $pages; $i++): $qs = $_GET; $qs['page'] = $i; ?>
        <li class="page-item <?= $i === $page ? 'active' : ''; ?>"><a class="page-link" href="<?= admin_url('leads?'.http_build_query($qs)); ?>"><?= $i; ?></a></li>
    <?php endfor; ?>
    </ul></nav>
<?php endif; ?>
<p class="ymo-muted small mt-2"><?= (int) $total; ?> lead<?= $total === 1 ? '' : 's'; ?><?= $who === 'me' ? ' (yours and unassigned)' : ''; ?>, in the order to call them.</p>
<script>
(function () {
    document.querySelectorAll('tr.ymo-row-link').forEach(function (row) {
        row.style.cursor = 'pointer';
        row.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, select, label')) { return; }
            if (window.getSelection && String(window.getSelection()).length) { return; }
            if (e.ctrlKey || e.metaKey) { window.open(row.dataset.href, '_blank'); return; }
            window.location.href = row.dataset.href;
        });
    });

    // Location / Make / Model: click the cell to edit, Enter or click away to save, Esc to cancel.
    var canEditDetails = <?= $can_edit_details ? 'true' : 'false'; ?>;
    var makes = <?= json_encode(array_values($car_makes ?? array())); ?>;
    if (canEditDetails && !document.getElementById('ymoMakes')) {
        var dl = document.createElement('datalist'); dl.id = 'ymoMakes';
        makes.forEach(function (m) { var o = document.createElement('option'); o.value = m; dl.appendChild(o); });
        document.body.appendChild(dl);
    }
    function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }
    function postDetails(id, data, done) {
        var fd = new FormData(); fd.append(csrfName, csrfHash);
        Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        fetch(base + id + '/details', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (d.csrf) { csrfHash = d.csrf; } done(d.ok, d.error, d); })
            .catch(function () { done(false, 'Could not save. Reload and try again.'); });
    }
    function showCell(td) {
        var t = td.querySelector('.ymo-det-t'), add = '<span class="ymo-muted">+ add</span>';
        if (td.classList.contains('ymo-det-car')) {
            var mk = td.dataset.make, md = td.dataset.model;
            t.innerHTML = (mk || md) ? ((mk ? '<span class="fw-semibold">' + esc(mk) + '</span>' : '') + (md ? (mk ? '<br>' : '') + esc(md) : '')) : add;
        } else {
            t.innerHTML = td.dataset.v ? esc(td.dataset.v) : add;
        }
        t.style.display = '';
    }
    function openEditor(td) {
        if (td.querySelector('input')) { return; }
        var t = td.querySelector('.ymo-det-t'); t.style.display = 'none';
        var box = document.createElement('div'), inputs = [];
        function mk(name, val, ph, list, max) {
            var i = document.createElement('input');
            i.className = 'form-control form-control-sm mb-1'; i.name = name; i.value = val; i.placeholder = ph; i.maxLength = max;
            if (list) { i.setAttribute('list', list); i.autocomplete = 'off'; }
            box.appendChild(i); inputs.push(i); return i;
        }
        var car = td.classList.contains('ymo-det-car');
        if (car) { mk('car_make', td.dataset.make, 'Make (e.g. Hyundai)', 'ymoMakes', 60); mk('car_model', td.dataset.model, 'Model (e.g. Creta)', null, 80); }
        else { mk('address', td.dataset.v, 'Area, city', null, 255); }
        var st = document.createElement('span'); st.className = 'ymo-muted'; st.style.fontSize = '.75rem'; box.appendChild(st);
        td.appendChild(box); inputs[0].focus();
        var closing = false;
        function finish(saveIt) {
            if (closing) { return; } closing = true;
            var data = {}, changed = false;
            inputs.forEach(function (i) {
                var old = car ? (i.name === 'car_make' ? td.dataset.make : td.dataset.model) : td.dataset.v;
                data[i.name] = i.value.trim(); if (data[i.name] !== old) { changed = true; }
            });
            if (!saveIt || !changed) { box.remove(); showCell(td); return; }
            st.textContent = 'Saving…';
            postDetails(td.dataset.id, data, function (ok, err, d) {
                if (!ok) { st.textContent = err || 'Could not save'; st.className = 'text-danger'; closing = false; return; }
                // Show what the server actually saved (it may split "Hyundai i10" into make + model).
                if (car) { td.dataset.make = d.car_make; td.dataset.model = d.car_model; } else { td.dataset.v = d.address; }
                box.remove(); showCell(td);
            });
        }
        inputs.forEach(function (i) {
            i.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); finish(true); }
                if (e.key === 'Escape') { e.preventDefault(); finish(false); }
            });
        });
        box.addEventListener('focusout', function () {
            setTimeout(function () { if (!box.contains(document.activeElement)) { finish(true); } }, 150);
        });
    }
    if (canEditDetails) {
        document.querySelectorAll('td.ymo-det').forEach(function (td) {
            td.style.cursor = 'text'; td.title = 'Click to edit';
            td.addEventListener('click', function (e) { e.stopPropagation(); if (!e.target.closest('input')) { openEditor(td); } });
        });
    }

    // Lost reason: edit in place, saved as soon as it changes.
    var csrfName = <?= json_encode($this->security->get_csrf_token_name()); ?>;
    var csrfHash = <?= json_encode($this->security->get_csrf_hash()); ?>;
    var base = <?= json_encode(admin_url('leads/')); ?>;
    function save(el, field) {
        var cell = el.closest('td'), st = cell.querySelector('.ymo-lost-s');
        var fd = new FormData();
        fd.append(csrfName, csrfHash);
        fd.append(field, el.value);
        st.textContent = 'Saving…';
        fetch(base + el.dataset.id + '/lost-reason', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.csrf) { csrfHash = d.csrf; }
                st.textContent = d.ok ? 'Saved' : (d.error || 'Could not save');
                st.className = 'ymo-lost-s ' + (d.ok ? 'text-success' : 'text-danger');
                if (d.ok) { el.dataset.saved = el.value; setTimeout(function () { if (st.textContent === 'Saved') { st.textContent = ''; } }, 2000); }
            })
            .catch(function () { st.textContent = 'Could not save. Reload and try again.'; st.className = 'ymo-lost-s text-danger'; });
    }
    document.querySelectorAll('.ymo-lost-r').forEach(function (sel) {
        sel.addEventListener('change', function () { if (sel.value) { save(sel, 'lost_reason'); } });
    });
    document.querySelectorAll('.ymo-lost-n').forEach(function (inp) {
        inp.dataset.saved = inp.value;
        inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); inp.blur(); } });
        inp.addEventListener('blur', function () { if (inp.value !== inp.dataset.saved) { save(inp, 'lost_note'); } });
    });
})();
</script>
