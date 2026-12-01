<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Digital fuel meter (0–100 %), like OkMechanic's: drag or tap the bar, or use the E–F marks.
 * Posts `fuel_pct` ('' while not set). Params: $value (int|null), $name (default fuel_pct), $id.
 */
$fg_name  = isset($name) ? (string) $name : 'fuel_pct';
$fg_id    = isset($id) ? (string) $id : 'fuel_'.substr(md5(uniqid('', TRUE)), 0, 6);
$fg_value = (isset($value) && $value !== NULL && $value !== '') ? max(0, min(100, (int) $value)) : NULL;
?>
<?php if (empty($GLOBALS['ymo_fuel_gauge_assets'])): $GLOBALS['ymo_fuel_gauge_assets'] = TRUE; ?>
<style>
.fg{--fg-c:var(--ymo-primary,#3a6f37);--fg-soft:var(--ymo-primary-soft,#e8f1e7);user-select:none;margin-bottom:1.25rem}
.fg-head{display:flex;justify-content:space-between;align-items:baseline;font-size:.875rem;color:#555;margin-bottom:.35rem}
.fg-head b{color:#1b1f1c;font-variant-numeric:tabular-nums}
.fg-head .fg-unset{color:#b3261e;font-weight:600}
.fg-row{display:flex;align-items:center;gap:.75rem}
.fg-row .mi{font-size:1.6rem;color:#444}
.fg-track{position:relative;flex:1;height:34px;border-radius:17px;cursor:pointer;touch-action:none;outline:none;
  background:var(--fg-soft) radial-gradient(circle,rgba(0,0,0,.28) 1.3px,transparent 1.6px) 0 50%/9px 9px repeat-x}
.fg-track:focus-visible{box-shadow:0 0 0 3px rgba(58,111,55,.35)}
.fg-fill{position:absolute;left:0;top:0;bottom:0;border-radius:17px;min-width:0;
  background:var(--fg-c) radial-gradient(circle,#fff 1.4px,transparent 1.7px) 0 50%/9px 9px repeat-x;transition:width .08s linear}
.fg-fill.low{background-color:#c0392b}
.fg-thumb{position:absolute;top:-6px;bottom:-6px;width:5px;margin-left:-2.5px;border-radius:3px;background:#1b1f1c;box-shadow:0 0 0 2px #fff}
.fg.unset .fg-fill,.fg.unset .fg-thumb{display:none}
.fg-marks{display:flex;justify-content:space-between;margin:.3rem 0 0 2.35rem;font-size:.75rem}
.fg-marks button{border:0;background:none;padding:.25rem .35rem;color:#666;font-weight:600;border-radius:6px}
.fg-marks button:hover,.fg-marks button:focus{background:var(--fg-soft);color:#1b1f1c}
</style>
<script>
window.ymoFuelGauge = window.ymoFuelGauge || function (root) {
    var track = root.querySelector('.fg-track'), fill = root.querySelector('.fg-fill'), thumb = root.querySelector('.fg-thumb');
    var input = root.querySelector('input[type=hidden]'), out = root.querySelector('.fg-val');
    function set(v, user) {
        if (v === null || v === '') {
            root.classList.add('unset'); input.value = ''; out.innerHTML = '<span class="fg-unset">tap to set</span>'; track.setAttribute('aria-valuetext', 'Not set'); return;
        }
        v = Math.max(0, Math.min(100, Math.round(v)));
        root.classList.remove('unset');
        input.value = v; fill.style.width = v + '%'; thumb.style.left = v + '%';
        fill.classList.toggle('low', v <= 15);
        out.textContent = v + '%';
        track.setAttribute('aria-valuenow', v); track.setAttribute('aria-valuetext', v + '%');
        if (user) { input.dispatchEvent(new Event('change', { bubbles: true })); }
    }
    function fromEvent(e) {
        var r = track.getBoundingClientRect(), x = (e.touches ? e.touches[0].clientX : e.clientX) - r.left;
        return x / r.width * 100;
    }
    var dragging = false;
    track.addEventListener('pointerdown', function (e) { dragging = true; track.setPointerCapture(e.pointerId); set(fromEvent(e), true); e.preventDefault(); });
    track.addEventListener('pointermove', function (e) { if (dragging) { set(fromEvent(e), true); } });
    track.addEventListener('pointerup', function () { dragging = false; });
    track.addEventListener('pointercancel', function () { dragging = false; });
    track.addEventListener('keydown', function (e) {
        var v = input.value === '' ? 50 : +input.value, step = e.shiftKey ? 10 : 1;
        if (e.key === 'ArrowRight' || e.key === 'ArrowUp') { set(v + step, true); e.preventDefault(); }
        if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') { set(v - step, true); e.preventDefault(); }
        if (e.key === 'Home') { set(0, true); e.preventDefault(); }
        if (e.key === 'End') { set(100, true); e.preventDefault(); }
    });
    root.querySelectorAll('.fg-marks button').forEach(function (b) {
        b.addEventListener('click', function () { set(+b.getAttribute('data-v'), true); });
    });
    set(input.value === '' ? null : +input.value, false);
};
</script>
<?php endif; ?>
<div class="fg<?= $fg_value === NULL ? ' unset' : ''; ?>" id="<?= html_escape($fg_id); ?>">
    <div class="fg-head"><span>Fuel indicator</span><b class="fg-val"><?= $fg_value === NULL ? '' : $fg_value.'%'; ?></b></div>
    <div class="fg-row">
        <span class="mi" aria-hidden="true">local_gas_station</span>
        <div class="fg-track" role="slider" tabindex="0" aria-label="Fuel level" aria-valuemin="0" aria-valuemax="100"
             aria-valuenow="<?= (int) $fg_value; ?>">
            <div class="fg-fill" style="width:<?= (int) $fg_value; ?>%"></div>
            <div class="fg-thumb" style="left:<?= (int) $fg_value; ?>%"></div>
        </div>
    </div>
    <div class="fg-marks">
        <?php foreach (array(0 => 'E', 25 => '¼', 50 => '½', 75 => '¾', 100 => 'F') as $v => $l): ?>
            <button type="button" data-v="<?= $v; ?>" aria-label="<?= $v; ?>%"><?= $l; ?></button>
        <?php endforeach; ?>
    </div>
    <input type="hidden" name="<?= html_escape($fg_name); ?>" value="<?= $fg_value === NULL ? '' : $fg_value; ?>">
</div>
<script>window.ymoFuelGauge(document.getElementById(<?= json_encode($fg_id); ?>));</script>
