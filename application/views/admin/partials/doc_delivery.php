<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Red banner when a document sent on WhatsApp has not reached the customer.
 * @var array|null $ds    Crm_doc_send_model::latest() row
 * @var string     $label "This invoice", "This job card"…
 */
if (empty($ds) || !in_array($ds['status'], array('retry', 'sending', 'failed'), TRUE)) {
    return;
}
$ci =& get_instance();
$ci->load->library('booking_status_service');
$why = $ds['error'] ? $ci->booking_status_service->friendly_send_error((string) $ds['error']) : '';
$sent_on = date('d M, h:i A', strtotime($ds['created_at']));
?>
<div class="alert alert-danger small py-2 px-3 mb-2 d-flex gap-2 align-items-start" role="alert">
    <span class="mi mi-sm">error</span>
    <div>
        <strong><?= html_escape($label); ?> has not reached the customer on WhatsApp</strong> (sent <?= html_escape($sent_on); ?>).
        <?php if ($ds['status'] === 'retry' && !empty($ds['next_retry_at'])): ?>
            WhatsApp is limiting messages from the YMO number, so the CRM will resend it by itself at <?= html_escape(date('h:i A', strtotime($ds['next_retry_at']))); ?> (try <?= (int) $ds['attempts'] + 1; ?> of <?= count(Crm_doc_send_model::RETRY_MIN) + 1; ?>).
        <?php elseif ($ds['status'] === 'sending'): ?>
            The CRM is resending it now.
        <?php else: ?>
            <?= $why !== '' ? html_escape($why).'. ' : ''; ?>Send it again, or use <em>Share PDF</em> to send it from the workshop phone.
        <?php endif; ?>
    </div>
</div>
