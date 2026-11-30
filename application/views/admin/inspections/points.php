<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** @var array $sections section => points @var int $active */
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
    <h2 class="h5 mb-0">Inspection points</h2>
    <span class="ymo-muted small"><?= (int) $active; ?> in use</span>
</div>
<p class="small ymo-muted">These are the points checked at vehicle check-in. Changes apply to inspections started from now on; reports already done stay as they were. Switch a point off instead of deleting it.</p>

<div class="ymo-card mb-3">
    <h3 class="h6">Add a point</h3>
    <?= form_open(admin_url('inspection-points'), array('class' => 'row g-2 align-items-end')); ?>
        <div class="col-12 col-md-4">
            <label class="small ymo-muted" for="np_section">Section</label>
            <select class="form-select form-select-sm" name="section" id="np_section">
                <?php foreach (array_keys($sections) as $s): ?><option><?= html_escape($s); ?></option><?php endforeach; ?>
                <option value="__new">+ New section…</option>
            </select>
            <input class="form-control form-control-sm mt-1" name="new_section" id="np_new_section" maxlength="80" placeholder="New section name" hidden>
        </div>
        <div class="col-12 col-md-6"><label class="small ymo-muted" for="np_label">Point</label><input class="form-control form-control-sm" id="np_label" name="label" maxlength="160" required placeholder="e.g. Cabin air filter"></div>
        <div class="col-12 col-md-2"><button class="btn btn-sm btn-primary w-100">Add</button></div>
    <?= form_close(); ?>
</div>

<?php foreach ($sections as $section => $points): ?>
<div class="ymo-card p-0 mb-2">
    <div class="px-3 py-2 fw-bold border-bottom"><?= html_escape($section); ?> <span class="ymo-muted fw-normal small">(<?= count(array_filter($points, function ($p) { return (int) $p['active'] === 1; })); ?>)</span></div>
    <?php foreach ($points as $p): $id = (int) $p['id']; ?>
    <div class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom" id="p<?= $id; ?>" style="<?= (int) $p['active'] ? '' : 'opacity:.55'; ?>">
        <?= form_open(admin_url('inspection-points'), array('class' => 'd-flex flex-wrap align-items-center gap-2 flex-grow-1')); ?>
            <input type="hidden" name="id" value="<?= $id; ?>">
            <input type="hidden" name="section" value="<?= html_escape($section); ?>">
            <input class="form-control form-control-sm" style="max-width: 360px" name="label" maxlength="160" value="<?= html_escape($p['label']); ?>" aria-label="Point name">
            <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" role="switch" name="active" value="1" id="pa<?= $id; ?>" <?= (int) $p['active'] ? 'checked' : ''; ?>>
                <label class="form-check-label small" for="pa<?= $id; ?>">In use</label>
            </div>
            <button class="btn btn-sm btn-outline-secondary">Save</button>
        <?= form_close(); ?>
        <?php foreach (array('up' => 'arrow_upward', 'down' => 'arrow_downward') as $dir => $icon): ?>
            <?= form_open(admin_url('inspection-points/'.$id.'/move'), array('class' => 'd-inline')); ?>
                <input type="hidden" name="dir" value="<?= $dir; ?>">
                <button class="btn btn-sm btn-link px-1" title="Move <?= $dir; ?>" aria-label="Move <?= $dir; ?>"><span class="mi mi-sm"><?= $icon; ?></span></button>
            <?= form_close(); ?>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>
<script>
(function () {
    var s = document.getElementById('np_section'), n = document.getElementById('np_new_section');
    if (s) { s.addEventListener('change', function () { n.hidden = s.value !== '__new'; n.required = !n.hidden; }); }
})();
</script>
