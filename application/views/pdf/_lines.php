<?php defined('BASEPATH') OR exit('No direct script access allowed');
/*
 * Services and Parts tables in the OkMechanic layout. Accepts invoice lines (cgst/sgst/igst/hsn_sac)
 * or work order / estimate lines (tax_amount only: split into CGST + SGST, or IGST when $inter).
 * Expects: $lines, optional $inter, $sac (default SAC for services), $hsn (default HSN for parts), $show_done,
 * $no_prices (work order: # / name / qty / done only, full description, like the OkMechanic job card).
 */
$inter = !empty($inter);
$np = !empty($no_prices);
$f2 = function ($n) { return number_format((float) $n, 2); };
$num = function ($v) { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); };
$rows = array('service' => array(), 'part' => array());
foreach ($lines as $l) {
    $tax = isset($l['cgst']) ? (float) $l['cgst'] + (float) $l['sgst'] + (float) $l['igst'] : (float) ($l['tax_amount'] ?? 0);
    $type = ($l['type'] ?? 'service') === 'part' ? 'part' : 'service';
    $rows[$type][] = array(
        'name'  => $l['name'],
        'sub'   => trim((string) ($l['description'] ?? '')),
        'code'  => trim((string) ($l['hsn_sac'] ?? '')) !== '' ? $l['hsn_sac'] : ($type === 'part' ? ($hsn ?? '') : ($sac ?? '')),
        'qty'   => (float) $l['qty'],
        'rate'  => (float) $l['rate'],
        'disc'  => (float) ($l['discount_pct'] ?? 0),
        'pct'   => (float) $l['tax_pct'],
        'cgst'  => isset($l['cgst']) ? (float) $l['cgst'] : ($inter ? 0 : $tax / 2),
        'sgst'  => isset($l['sgst']) ? (float) $l['sgst'] : ($inter ? 0 : $tax / 2),
        'igst'  => isset($l['igst']) ? (float) $l['igst'] : ($inter ? $tax : 0),
        'amt'   => (float) $l['amount'],
        'done'  => !empty($l['done_at']),
        'wait'  => ($l['approval'] ?? '') === 'pending',
    );
}
foreach (array('service' => array('Services', 'SAC'), 'part' => array('Parts', 'HSN')) as $type => $hd):
    if (!$rows[$type]) { continue; }
    $t = array('qty' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'amt' => 0);
?>
<table class="items">
  <thead><tr>
    <?php if ($np): ?>
    <th style="width:5%">#</th><th><?= $hd[0]; ?></th><th class="r" style="width:8%">Qty</th><?php if (!empty($show_done)): ?><th class="c" style="width:8%">Done</th><?php endif; ?>
    <?php else: ?>
    <th style="width:4%">#</th><th><?= $hd[0]; ?></th><th style="width:9%"><?= $hd[1]; ?></th><th class="r" style="width:7%">Qty</th><th class="r" style="width:11%">Rate</th>
    <?php if ($inter): ?><th class="r" style="width:15%">IGST</th><?php else: ?><th class="r" style="width:12%">CGST</th><th class="r" style="width:12%">SGST/UGST</th><?php endif; ?>
    <th class="r" style="width:12%">Amount</th><?php if (!empty($show_done)): ?><th class="c" style="width:6%">Done</th><?php endif; ?>
    <?php endif; ?>
  </tr></thead>
  <tbody>
  <?php foreach ($rows[$type] as $i => $r): foreach ($t as $k => $_) { $t[$k] += $r[$k === 'amt' ? 'amt' : $k]; } $half = $num($r['pct'] / 2); ?>
    <tr class="<?= $i % 2 ? 'z' : ''; ?>">
      <td><?= $i + 1; ?></td>
      <td><div class="nm"><?= html_escape($r['name']); ?></div>
        <?php if ($r['sub'] !== ''): ?><div class="sub"><?= html_escape($np ? preg_replace('/\s+/', ' ', $r['sub']) : mb_strimwidth(preg_replace('/\s+/', ' ', $r['sub']), 0, 260, '…')); ?></div><?php endif; ?>
        <?php if ($r['disc'] > 0 && !$np): ?><div class="sub"><?= $num($r['disc']); ?>% discount</div><?php endif; ?>
        <?php if ($r['wait']): ?><div class="sub">Waiting for your approval</div><?php endif; ?></td>
      <?php if ($np): ?>
      <td class="r"><?= $num($r['qty']); ?></td>
      <?php else: ?>
      <td class="mut"><?= html_escape($r['code'] !== '' ? $r['code'] : 'N/A'); ?></td>
      <td class="r"><?= $num($r['qty']); ?></td>
      <td class="r"><?= $f2($r['rate']); ?></td>
      <?php if ($inter): ?><td class="r nw"><?= $f2($r['igst']); ?> <span class="mut">(<?= $num($r['pct']); ?>%)</span></td>
      <?php else: ?><td class="r nw"><?= $f2($r['cgst']); ?> <span class="mut">(<?= $half; ?>%)</span></td><td class="r nw"><?= $f2($r['sgst']); ?> <span class="mut">(<?= $half; ?>%)</span></td><?php endif; ?>
      <td class="r b"><?= $f2($r['amt']); ?></td>
      <?php endif; ?>
      <?php if (!empty($show_done)): ?><td class="c done"><?= $r['done'] ? '&#10003;' : ''; ?></td><?php endif; ?>
    </tr>
  <?php endforeach; ?>
    <?php if ($np): ?>
    <tr class="tot"><td></td><td>Total <?= strtolower($hd[0]); ?></td><td class="r"><?= $num($t['qty']); ?></td><?php if (!empty($show_done)): ?><td></td><?php endif; ?></tr>
    <?php else: ?>
    <tr class="tot">
      <td></td><td>Total <?= strtolower($hd[0]); ?></td><td></td><td class="r"><?= $num($t['qty']); ?></td><td></td>
      <?php if ($inter): ?><td class="r"><?= $f2($t['igst']); ?></td><?php else: ?><td class="r"><?= $f2($t['cgst']); ?></td><td class="r"><?= $f2($t['sgst']); ?></td><?php endif; ?>
      <td class="r"><?= $f2($t['amt']); ?></td><?php if (!empty($show_done)): ?><td></td><?php endif; ?>
    </tr>
    <?php endif; ?>
  </tbody>
</table>
<?php endforeach; ?>
