<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** @var array $insp @var array $wo @var array $items @var array $counts */
$car = trim(($wo['vehicle_make'] ?? '').' '.($wo['vehicle_variant'] ?? ''));
$groups = array('now' => array(), 'soon' => array());
foreach ($items as $it) {
    if (isset($groups[$it['rating']])) {
        $groups[$it['rating']][] = $it;
    }
}
$by_section = Crm_inspection_model::by_section($items);
$when = $insp['completed_at'] ?: $insp['created_at'];
$label = array('ok' => 'OK', 'soon' => 'Soon', 'now' => 'Now', 'na' => 'N/A');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#2d6a4f">
<title>Inspection report <?= html_escape($wo['ro_number']); ?> · <?= html_escape($brand); ?></title>
<style>
:root { --g: #2d6a4f; --bg: #f4f6f5; --mut: #5f6b66; }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: #14211b; font: 16px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
.wrap { max-width: 560px; margin: 0 auto; padding: 18px 16px 40px; }
.brand { color: var(--g); font-weight: 800; font-size: 18px; }
.card { background: #fff; border-radius: 16px; padding: 16px; margin-top: 14px; box-shadow: 0 1px 3px rgba(0,0,0,.07); }
.mut { color: var(--mut); font-size: 14px; }
h1 { font-size: 22px; margin: 6px 0 2px; }
h2 { font-size: 17px; margin: 0 0 8px; }
.sum { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 12px; }
.sum div { border-radius: 12px; padding: 10px 6px; text-align: center; font-weight: 700; font-size: 13px; }
.sum b { display: block; font-size: 24px; }
.s-ok { background: #d1fae5; color: #065f46; } .s-soon { background: #fef3c7; color: #92400e; } .s-now { background: #fee2e2; color: #991b1b; }
.it { display: flex; gap: 10px; padding: 8px 0; border-top: 1px solid #f0f2f1; }
.it:first-of-type { border-top: 0; }
.dot { width: 12px; height: 12px; border-radius: 50%; flex: none; margin-top: 5px; }
.d-ok { background: #16a34a; } .d-soon { background: #f59e0b; } .d-now { background: #dc2626; } .d-na, .d-un { background: #c4c9c6; }
.note { font-size: 14px; color: #374151; }
details summary { cursor: pointer; font-weight: 700; padding: 4px 0; }
.tag { font-size: 12px; font-weight: 700; padding: 1px 8px; border-radius: 99px; margin-left: 4px; white-space: nowrap; }
.btn { display: block; width: 100%; text-align: center; padding: 14px; border-radius: 14px; font-weight: 800; font-size: 16px; text-decoration: none; margin-top: 10px; }
.b-pri { background: var(--g); color: #fff; }
.b-sec { background: #fff; color: var(--g); border: 2px solid var(--g); }
.remarks { white-space: pre-line; }
</style>
</head>
<body>
<div class="wrap">
  <div class="brand"><?= html_escape($brand); ?></div>
  <h1>Car inspection report</h1>
  <div class="mut"><?= html_escape($wo['ro_number']); ?><?= $wo['vehicle_number'] ? ' · '.html_escape($wo['vehicle_number']) : ''; ?><?= $car !== '' ? ' · '.html_escape($car) : ''; ?></div>
  <div class="mut">Checked on <?= html_escape(date('j M Y', strtotime($when))); ?><?= $wo['customer_name'] ? ' for '.html_escape($wo['customer_name']) : ''; ?></div>

  <div class="card">
    <h2><?= (int) $counts['total'] - (int) $counts['unchecked'] - (int) $counts['na']; ?> points checked</h2>
    <div class="sum">
      <div class="s-ok"><b><?= (int) $counts['ok']; ?></b>OK</div>
      <div class="s-soon"><b><?= (int) $counts['soon']; ?></b>Needs attention soon</div>
      <div class="s-now"><b><?= (int) $counts['now']; ?></b>Needs repair now</div>
    </div>
  </div>

  <?php foreach (array('now' => 'Needs repair now', 'soon' => 'Needs attention soon') as $k => $title): if (!$groups[$k]) { continue; } ?>
  <div class="card">
    <h2><?= $title; ?></h2>
    <?php foreach ($groups[$k] as $it): ?>
      <div class="it"><span class="dot d-<?= $k; ?>"></span><div><div><?= html_escape($it['label']); ?> <span class="mut">· <?= html_escape($it['section']); ?></span></div><?php if ($it['note']): ?><div class="note"><?= html_escape($it['note']); ?></div><?php endif; ?></div></div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>

  <?php if (trim((string) $insp['notes']) !== ''): ?>
  <div class="card"><h2>Remarks</h2><div class="remarks"><?= html_escape($insp['notes']); ?></div></div>
  <?php endif; ?>

  <div class="card">
    <h2>Everything we checked</h2>
    <?php foreach ($by_section as $section => $list): ?>
      <details>
        <summary><?= html_escape($section); ?>
          <?php $c = Crm_inspection_model::counts($list); ?>
          <?php if ($c['now']): ?><span class="tag s-now"><?= $c['now']; ?> now</span><?php endif; ?>
          <?php if ($c['soon']): ?><span class="tag s-soon"><?= $c['soon']; ?> soon</span><?php endif; ?>
        </summary>
        <?php foreach ($list as $it): $r = $it['rating'] ?: 'un'; ?>
          <div class="it"><span class="dot d-<?= $r; ?>"></span><div><?= html_escape($it['label']); ?> <span class="mut">· <?= $r === 'un' ? 'Not checked' : $label[$r]; ?></span><?php if ($it['note']): ?><div class="note"><?= html_escape($it['note']); ?></div><?php endif; ?></div></div>
        <?php endforeach; ?>
      </details>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="mut">Your service advisor will confirm the cost of any work before we do it.</div>
    <?php if ($wa_link !== ''): ?><a class="btn b-pri" href="<?= html_escape($wa_link); ?>" target="_blank" rel="noopener">Ask us on WhatsApp</a><?php endif; ?>
    <?php if ($phone_e164 !== ''): ?><a class="btn b-sec" href="tel:<?= html_escape($phone_e164); ?>">Call <?= html_escape($phone); ?></a><?php endif; ?>
  </div>
</div>
</body>
</html>
