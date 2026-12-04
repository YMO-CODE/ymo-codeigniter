<?php defined('BASEPATH') OR exit('No direct script access allowed');
$brand = $biz['brand_name'] ?? 'Your Mechanic Online'; ?>
<table class="top" cellpadding="0" cellspacing="0"><tr>
  <td>
    <div class="brand"><?= html_escape($brand); ?></div>
    <div class="muted"><?= html_escape($biz['legal_entity'] ?? ''); ?></div>
    <div class="muted"><?= $workshop !== '' ? html_escape($workshop).' workshop · ' : ''; ?>Calls <?= html_escape($biz['phone_display'] ?? '075587 83868'); ?> · WhatsApp <?= html_escape($biz['whatsapp_display'] ?? ''); ?></div>
  </td>
  <td class="ro">
    <div class="muted"><?= html_escape($doc_kind); ?></div>
    <div class="t"><?= html_escape($doc_no); ?></div>
    <div class="muted"><?= html_escape($doc_date); ?></div>
    <?php if (!empty($doc_extra)): ?><div class="muted"><?= html_escape($doc_extra); ?></div><?php endif; ?>
  </td>
</tr></table>
