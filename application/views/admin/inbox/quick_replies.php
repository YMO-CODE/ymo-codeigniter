<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div style="max-width:760px">
<a href="<?= admin_url('inbox'); ?>" class="small"><span class="mi mi-sm mi-leading">arrow_back</span>Inbox</a>
<h1 class="h4 mt-2 mb-1">Quick replies</h1>
<p class="small ymo-muted">Tap one above the reply box, or type <strong>/</strong> and the shortcut (e.g. <code>/call</code>). The text goes into the box so you can change it before sending.
Use <code>{sir}</code> for sir / ma'am (the switch above the reply box), <code>{name}</code> for the customer's first name, <code>{car}</code> and <code>{ro}</code> for the car in the workshop.</p>

<?= form_open(admin_url('inbox/quick-replies'), array('class' => 'ymo-card mb-3', 'id' => 'qrForm')); ?>
    <input type="hidden" name="id" value="">
    <div class="row g-2">
        <div class="col-sm-3"><label class="form-label small mb-1">Shortcut</label><div class="input-group input-group-sm"><span class="input-group-text">/</span><input class="form-control" name="shortcut" maxlength="30" required placeholder="call"></div></div>
        <div class="col-sm-9"><label class="form-label small mb-1">Message</label><textarea class="form-control form-control-sm" name="body" rows="3" maxlength="2000" required placeholder="Sure {sir}, you will receive a call from our team shortly."></textarea></div>
    </div>
    <div class="d-flex gap-2 mt-2"><button class="btn btn-sm btn-primary" id="qrSave">Add quick reply</button><button type="button" class="btn btn-sm btn-link d-none" id="qrCancel">Cancel</button></div>
<?= form_close(); ?>

<div class="ymo-card p-0">
    <?php if (!$rows): ?><p class="small ymo-muted p-3 mb-0">No quick replies yet.</p><?php endif; ?>
    <?php foreach ($rows as $i => $r): ?>
    <div class="d-flex gap-2 align-items-start p-3 <?= $i ? 'border-top' : ''; ?>">
        <code class="flex-shrink-0" style="min-width:6.5rem">/<?= html_escape($r['shortcut']); ?></code>
        <div class="flex-grow-1 small" style="white-space:pre-line"><?= html_escape($r['body']); ?><?php if ((int) $r['uses']): ?><div class="ymo-muted mt-1">Used <?= (int) $r['uses']; ?> time<?= (int) $r['uses'] === 1 ? '' : 's'; ?></div><?php endif; ?></div>
        <div class="d-flex flex-shrink-0 align-items-center">
            <?= form_open(admin_url('inbox/quick-replies/'.(int) $r['id'].'/move'), array('class' => 'd-inline')); ?><input type="hidden" name="dir" value="-1"><button class="btn btn-sm btn-link p-1" title="Move up" <?= $i ? '' : 'disabled'; ?>><span class="mi mi-sm">arrow_upward</span></button><?= form_close(); ?>
            <?= form_open(admin_url('inbox/quick-replies/'.(int) $r['id'].'/move'), array('class' => 'd-inline')); ?><input type="hidden" name="dir" value="1"><button class="btn btn-sm btn-link p-1" title="Move down" <?= $i < count($rows) - 1 ? '' : 'disabled'; ?>><span class="mi mi-sm">arrow_downward</span></button><?= form_close(); ?>
            <button type="button" class="btn btn-sm btn-link p-1 qr-edit" title="Edit" data-id="<?= (int) $r['id']; ?>" data-shortcut="<?= html_escape($r['shortcut']); ?>" data-body="<?= html_escape($r['body']); ?>"><span class="mi mi-sm">edit</span></button>
            <?= form_open(admin_url('inbox/quick-replies/'.(int) $r['id'].'/delete'), array('class' => 'd-inline', 'onsubmit' => "return confirm('Delete /".html_escape($r['shortcut'])."?');")); ?><button class="btn btn-sm btn-link p-1 text-danger" title="Delete"><span class="mi mi-sm">delete</span></button><?= form_close(); ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
</div>
<script>
(function () {
    var f = document.getElementById('qrForm'), save = document.getElementById('qrSave'), cancel = document.getElementById('qrCancel');
    document.querySelectorAll('.qr-edit').forEach(function (b) {
        b.addEventListener('click', function () {
            f.id.value = b.getAttribute('data-id');
            f.shortcut.value = b.getAttribute('data-shortcut');
            f.body.value = b.getAttribute('data-body');
            save.textContent = 'Save changes'; cancel.classList.remove('d-none');
            f.scrollIntoView({ behavior: 'smooth' }); f.body.focus();
        });
    });
    cancel.addEventListener('click', function () { f.reset(); f.id.value = ''; save.textContent = 'Add quick reply'; cancel.classList.add('d-none'); });
})();
</script>
