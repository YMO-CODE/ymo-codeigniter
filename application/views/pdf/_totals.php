<?php defined('BASEPATH') OR exit('No direct script access allowed');
/* Bottom summary: $left (HTML, already escaped) beside the totals. $rows: list of array(label, amount, class) where
   class '' | 'g' (blue grand total bar) | 'paid' | 'due'. Amounts are numbers. */
?>
<table class="sum"><tr>
  <td class="left"><?= $left; ?></td>
  <td><table class="tots">
    <?php foreach ($rows as $r): ?>
    <tr class="<?= $r[2]; ?>"><td><?= html_escape($r[0]); ?></td><td class="r nw"><?= $r[2] === 'g' || $r[2] === 'due' ? '&#8377; ' : ''; ?><?= number_format((float) $r[1], 2); ?></td></tr>
    <?php endforeach; ?>
  </table></td>
</tr></table>
