<?php defined('BASEPATH') OR exit('No direct script access allowed');
$fmt = function ($n) { return '₹'.number_format((float) $n, 2); };
$open = in_array($est['status'], array('draft', 'sent'), TRUE);
$brand = $biz['brand'] ?? ($biz['name'] ?? 'Your Mechanic Online');
$call = '+917558783868';
$by = array('service' => array(), 'part' => array());
foreach ($lines as $l) { $by[$l['type']][] = $l; }
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#2d6a4f">
<title>Estimate <?= html_escape($est['es_number']); ?> · Your Mechanic Online</title>
<style>
:root { --g: #2d6a4f; --bg: #f4f6f5; --mut: #5f6b66; }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: #14211b; font: 16px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
.wrap { max-width: 520px; margin: 0 auto; padding: 18px 16px 120px; }
.brand { color: var(--g); font-weight: 800; font-size: 18px; }
.card { background: #fff; border-radius: 16px; padding: 16px 18px; margin-top: 14px; box-shadow: 0 1px 3px rgba(0,0,0,.07); }
.mut { color: var(--mut); font-size: 14px; }
h2 { font-size: 17px; margin: 0 0 6px; }
.line { display: flex; gap: 12px; align-items: flex-start; padding: 10px 0; border-top: 1px solid #eef1ef; }
.line:first-of-type { border-top: 0; }
.line input { width: 22px; height: 22px; margin-top: 2px; accent-color: var(--g); flex: 0 0 auto; }
.line .n { flex: 1 1 auto; }
.line .a { white-space: nowrap; font-weight: 600; }
.line .d { font-size: 13px; color: var(--mut); }
.line.off .n, .line.off .a { color: #9aa39f; text-decoration: line-through; }
.tot { display: flex; justify-content: space-between; font-size: 20px; font-weight: 800; }
.bar { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; box-shadow: 0 -2px 12px rgba(0,0,0,.08); padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); }
.bar .in { max-width: 520px; margin: 0 auto; display: flex; gap: 10px; }
.btn { flex: 1 1 auto; border: 0; border-radius: 14px; padding: 15px; font-weight: 800; font-size: 17px; cursor: pointer; text-align: center; text-decoration: none; }
.b-ok { background: var(--g); color: #fff; }
.b-no { background: #fff; color: #b42318; border: 2px solid #f1c3bf; flex: 0 0 auto; padding: 15px 18px; }
.badge { display: inline-block; padding: 4px 10px; border-radius: 99px; font-weight: 700; font-size: 13px; }
.ok { background: #d1fae5; color: #065f46; } .no { background: #fee2e2; color: #991b1b; } .wait { background: #fef3c7; color: #92400e; }
.note { border-radius: 12px; padding: 12px 14px; margin-top: 14px; font-weight: 600; }
@media print { .bar, .noprint { display: none !important; } .wrap { padding-bottom: 0; } }
</style>
</head>
<body>
<div class="wrap">
  <div class="brand">Your Mechanic Online</div>
  <div class="mut"><?= html_escape($workshop !== '' ? $workshop.' workshop' : 'Multi-brand car workshop'); ?> · <a href="tel:<?= $call; ?>" style="color:var(--g)">075587 83868</a></div>

  <?php if ($done === 'approved'): ?><div class="note ok">Thank you! We have your approval and will go ahead with the work.</div><?php endif; ?>
  <?php if ($done === 'refused'): ?><div class="note no">Noted. Our service advisor will call you if needed.</div><?php endif; ?>
  <?php if ($done === 'none'): ?><div class="note wait">Please tick at least one item to approve.</div><?php endif; ?>

  <div class="card">
    <div style="display:flex;justify-content:space-between;gap:10px;align-items:center">
      <h2>Estimate <?= html_escape($est['es_number']); ?></h2>
      <?php if ($est['status'] === 'approved' || $est['status'] === 'converted'): ?><span class="badge ok">Approved</span>
      <?php elseif ($est['status'] === 'refused'): ?><span class="badge no">Not approved</span>
      <?php else: ?><span class="badge wait">Waiting for your OK</span><?php endif; ?>
    </div>
    <div class="mut"><?= html_escape(date('d M Y', strtotime($est['created_at']))); ?></div>
    <div style="margin-top:8px"><strong><?= html_escape($est['customer_name']); ?></strong><br>
      <?= html_escape(trim($est['vehicle_number'].' · '.$est['vehicle_make'].' '.$est['vehicle_variant'], ' ·')); ?>
      <?= $est['odometer_km'] !== NULL ? '<br><span class="mut">Odometer '.number_format((int) $est['odometer_km']).' km</span>' : ''; ?></div>
    <?php if (trim((string) $est['remark']) !== ''): ?><div class="mut" style="margin-top:6px">Your remark: <?= html_escape($est['remark']); ?></div><?php endif; ?>
  </div>

  <form method="post" action="<?= html_escape(current_url().'/respond'); ?>" id="f">
    <input type="hidden" name="<?= $this->security->get_csrf_token_name(); ?>" value="<?= $this->security->get_csrf_hash(); ?>">
    <?php foreach (array('service' => 'Services', 'part' => 'Spare parts') as $t => $title): if (!$by[$t]) { continue; } ?>
    <div class="card">
      <h2><?= $title; ?></h2>
      <?php foreach ($by[$t] as $l): $on = (int) $l['selected'] === 1; ?>
      <label class="line <?= $on ? '' : 'off'; ?>">
        <?php if ($open): ?><input type="checkbox" name="lines[]" value="<?= (int) $l['id']; ?>" data-amt="<?= (float) $l['amount']; ?>" <?= $on ? 'checked' : ''; ?>><?php endif; ?>
        <span class="n"><?= html_escape($l['name']); ?>
          <?php if ((float) $l['qty'] != 1): ?><span class="d"> × <?= rtrim(rtrim(number_format((float) $l['qty'], 2, '.', ''), '0'), '.'); ?></span><?php endif; ?>
          <?php if (trim((string) $l['description']) !== ''): ?><span class="d" style="display:block"><?= html_escape(mb_strimwidth($l['description'], 0, 220, '…')); ?></span><?php endif; ?>
        </span>
        <span class="a"><?= $fmt($l['amount']); ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>

    <div class="card">
      <div class="tot"><span>Total</span><span id="tot"><?= $fmt($est['grand_total']); ?></span></div>
      <div class="mut">Including GST where shown. Free wheel alignment or wiper blades with every service.</div>
    </div>
    <?php if ($open): ?>
    <div class="bar"><div class="in">
      <button class="btn b-no" name="action" value="refuse" type="submit" onclick="return confirm('Not go ahead with this estimate?')">Not now</button>
      <button class="btn b-ok" name="action" value="approve" type="submit">Approve</button>
    </div></div>
    <?php endif; ?>
  </form>
  <p class="noprint" style="margin-top:16px"><a href="<?= html_escape(current_url().'/estimate.pdf'); ?>" style="color:var(--g);font-weight:700">Download PDF</a></p>
  <p class="mut noprint" style="margin-top:16px">Questions? Call <a href="tel:<?= $call; ?>" style="color:var(--g)">075587 83868</a> or <a href="https://wa.me/917744065904" style="color:var(--g)">WhatsApp us</a>.</p>
</div>
<script>
(function () {
  var boxes = document.querySelectorAll('input[name="lines[]"]'), tot = document.getElementById('tot');
  function upd() {
    var s = 0;
    boxes.forEach(function (b) { b.closest('.line').classList.toggle('off', !b.checked); if (b.checked) { s += parseFloat(b.getAttribute('data-amt')) || 0; } });
    tot.textContent = '₹' + s.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  boxes.forEach(function (b) { b.addEventListener('change', upd); });
})();
</script>
</body>
</html>
