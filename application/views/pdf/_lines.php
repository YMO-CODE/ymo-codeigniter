<?php defined('BASEPATH') OR exit('No direct script access allowed');
$money = function ($n) { return 'Rs. '.number_format((float) $n, 2); };
$num = function ($v) { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); };
foreach (array('service' => 'Services / labour', 'part' => 'Spare parts') as $type => $title):
    $rows = array_values(array_filter($lines, function ($l) use ($type) { return $l['type'] === $type; }));
    if (!$rows) { continue; } ?>
<h3><?= $title; ?></h3>
<table class="items">
  <thead><tr><th style="width:4%">#</th><th>Item</th><th class="r" style="width:8%">Qty</th><th class="r" style="width:15%">Rate</th><th class="r" style="width:12%">GST</th><th class="r" style="width:16%">Amount</th><?php if (!empty($show_done)): ?><th style="width:6%">Done</th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($rows as $i => $l): ?>
    <tr>
      <td><?= $i + 1; ?></td>
      <td><?= html_escape($l['name']); ?><?php if ((float) $l['discount_pct'] > 0): ?> <span class="muted"><?= $num($l['discount_pct']); ?>% off</span><?php endif; ?>
        <?php if (!empty($l['approval']) && $l['approval'] === 'pending'): ?> <span class="muted">(waiting for your OK)</span><?php endif; ?>
        <?php if (trim((string) $l['description']) !== ''): ?><div class="muted small"><?= html_escape(mb_strimwidth($l['description'], 0, 300, '…')); ?></div><?php endif; ?></td>
      <td class="r"><?= $num($l['qty']); ?></td>
      <td class="r"><?= $money($l['rate']); ?></td>
      <td class="r"><?= (float) $l['tax_pct'] > 0 ? $num($l['tax_pct']).'% '.((int) $l['tax_inclusive'] ? 'incl.' : 'extra') : '-'; ?></td>
      <td class="r"><?= $money($l['amount']); ?></td>
      <?php if (!empty($show_done)): ?><td><?= !empty($l['done_at']) ? 'Yes' : ''; ?></td><?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endforeach;
$sum = function ($k) use ($lines) { return array_sum(array_map(function ($l) use ($k) { return (float) $l[$k]; }, $lines)); }; ?>
<table class="tot">
  <tr><td class="muted">Taxable value</td><td class="r"><?= $money($sum('taxable')); ?></td></tr>
  <tr><td class="muted">GST</td><td class="r"><?= $money($sum('tax_amount')); ?></td></tr>
  <tr class="big"><td><?= html_escape($total_label); ?></td><td class="r"><?= $money($sum('amount')); ?></td></tr>
</table>
