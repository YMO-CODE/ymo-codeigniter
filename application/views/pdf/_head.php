<?php defined('BASEPATH') OR exit('No direct script access allowed');
/*
 * Shared top of every customer PDF (invoice, estimate, work order) in the OkMechanic layout:
 * fixed header (logo + company) and footer (acknowledgment + seal & sign + page x of y) on every page,
 * then Bill To | Vehicle | big blue title with number and date.
 * Expects: $seller (name, brand, address, phone, email, gstin), $title, $no_label, $no, $date,
 *          $meta (label => value, more rows under the number), $party (name, mobile, address, gstin),
 *          $car (plate, line, odometer), optional $stamp ('' | 'PAID' | 'CANCELLED').
 */
$logo_file = FCPATH.'assets/img/logo.png';
$logo = is_file($logo_file) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logo_file)) : '';
$web = 'www.yourmechaniconline.com';
$meta = isset($meta) ? array_filter($meta, function ($v) { return $v !== '' && $v !== NULL; }) : array();
?>
<div id="hdr">
  <table><tr>
    <td style="width:40%"><?php if ($logo !== ''): ?><img class="logo" src="<?= $logo; ?>" alt=""><?php else: ?><div style="font-size:16px;font-weight:bold;color:#2e7d32">YOUR MECHANIC ONLINE</div><?php endif; ?></td>
    <td class="co">
      <div class="nm"><?= html_escape(mb_strtoupper($seller['brand'] ?? 'Your Mechanic Online')); ?></div>
      <?php if (!empty($seller['name']) && ($seller['name'] ?? '') !== ($seller['brand'] ?? '')): ?><div><?= html_escape($seller['name']); ?></div><?php endif; ?>
      <?php if (!empty($seller['address'])): ?><div><?= html_escape(preg_replace('/\s*\R\s*/', ', ', trim($seller['address']))); ?></div><?php endif; ?>
      <div><?= html_escape(trim(($seller['phone'] ?? '').(!empty($seller['email']) ? '  ·  '.$seller['email'] : ''))); ?></div>
      <div><?= $web; ?><?= !empty($seller['gstin']) ? '  ·  <b>GSTIN '.html_escape($seller['gstin']).'</b>' : ''; ?></div>
    </td>
  </tr></table>
  <div class="rule"></div>
</div>

<div id="ftr">
  <table class="ack"><tr>
    <td><b><?= html_escape($party['name'] ?? ''); ?></b><div class="sig">Receiver's Seal &amp; Sign</div></td>
    <td class="c"><b>ACKNOWLEDGMENT</b><br><?= html_escape(mb_strtoupper($seller['brand'] ?? 'Your Mechanic Online')); ?></td>
    <td class="r"><b><?= html_escape($no_label); ?> : <?= html_escape($no); ?></b><br><b>Date : <?= html_escape($date); ?></b><div class="sig" style="padding-top:2px">Workshop Seal &amp; Sign</div></td>
  </tr></table>
</div>

<?php if (!empty($stamp)): ?><div class="stamp <?= $stamp === 'PAID' ? 'ok' : ''; ?>"><?= html_escape($stamp); ?></div><?php endif; ?>

<table class="info"><tr>
  <td style="width:30%">
    <div class="lbl">Bill To</div>
    <div class="big"><?= html_escape($party['name'] ?? ''); ?></div>
    <?php if (!empty($party['mobile'])): ?><div>Contact No. : <?= html_escape($party['mobile']); ?></div><?php endif; ?>
    <?php if (!empty($party['address'])): ?><div class="mut"><?= nl2br(html_escape($party['address'])); ?></div><?php endif; ?>
    <?php if (!empty($party['gstin'])): ?><div>GSTIN : <b><?= html_escape($party['gstin']); ?></b></div><?php endif; ?>
  </td>
  <td style="width:34%">
    <div class="lbl">Vehicle</div>
    <div class="big"><?= html_escape($car['plate'] ?? ''); ?></div>
    <?php if (!empty($car['line'])): ?><div><?= html_escape($car['line']); ?></div><?php endif; ?>
    <?php if (isset($car['odometer']) && $car['odometer'] !== NULL && $car['odometer'] !== ''): ?><div>Odometer : <?= number_format((int) $car['odometer']); ?> km</div><?php endif; ?>
    <?php if (!empty($car['extra'])): ?><div class="mut"><?= html_escape($car['extra']); ?></div><?php endif; ?>
  </td>
  <td class="ttl">
    <div class="t"><?= html_escape($title); ?></div>
    <table style="width:auto;margin-left:auto;margin-top:4px">
      <tr><td class="k"><?= html_escape($no_label); ?></td><td class="v"><?= html_escape($no); ?></td></tr>
      <tr><td class="k">Date</td><td class="v"><?= html_escape($date); ?></td></tr>
      <?php foreach ($meta as $k => $v): ?><tr><td class="k"><?= html_escape($k); ?></td><td class="v"><?= html_escape($v); ?></td></tr><?php endforeach; ?>
    </table>
  </td>
</tr></table>
