<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="ymo-card">
            <h1 class="h4 mb-1"><span class="mi mi-leading">verified</span>Verify your mobile</h1>
            <?php
            $via = isset($via) ? $via : 'sms';
            $email_hint = isset($email_hint) ? $email_hint : '';
            $m10 = substr(preg_replace('/\D/', '', (string) $mobile), -10);
            ?>
            <p class="ymo-muted mb-4">
                <?php if ($via === 'email' && $email_hint !== ''): ?>
                    We've emailed a 6-digit code to <strong><?= html_escape($email_hint); ?></strong> (check spam too).
                <?php elseif ($via === 'whatsapp'): ?>
                    We've sent a 6-digit code on <strong>WhatsApp</strong> to <strong>+91 <?= html_escape($m10); ?></strong>.
                <?php else: ?>
                    We've sent a 6-digit code by SMS to <strong>+91 <?= html_escape($m10); ?></strong>.
                <?php endif; ?>
                Enter it below to continue.
            </p>

            <?php echo validation_errors('<div class="alert alert-danger">', '</div>'); ?>

            <?= form_open(site_url('signup/verify')); ?>
                <label class="form-label small ymo-muted">Verification code</label>
                <input class="form-control form-control-lg text-center" name="code"
                       inputmode="numeric" maxlength="6" pattern="\d{6}"
                       autofocus required style="letter-spacing:8px;font-weight:700;">
                <button class="btn btn-primary btn-lg w-100 mt-3" type="submit">
                    <span class="mi mi-leading">check_circle</span>Verify &amp; continue
                </button>
            <?= form_close(); ?>

            <hr class="ymo-divider">

            <?php
            $alts = array('sms' => array('sms', 'Send by SMS'), 'whatsapp' => array('chat', 'Get it on WhatsApp'));
            if ($email_hint !== '') {
                $alts['email'] = array('mail', 'Email it to me');
            }
            unset($alts[$via]);
            ?>
            <div class="d-flex flex-wrap gap-3 align-items-center">
                <?= form_open(site_url('signup/resend')); ?>
                    <input type="hidden" name="via" value="<?= html_escape($via); ?>">
                    <button class="btn btn-link p-0" type="submit" data-otp-resend="<?= (int) $cooldown; ?>">
                        <span class="mi mi-sm mi-leading">refresh</span>Resend code
                    </button>
                <?= form_close(); ?>
                <?php foreach ($alts as $k => $a): ?>
                    <?= form_open(site_url('signup/resend')); ?>
                        <input type="hidden" name="via" value="<?= $k; ?>">
                        <button class="btn btn-link p-0" type="submit">
                            <span class="mi mi-sm mi-leading"><?= $a[0]; ?></span><?= $a[1]; ?>
                        </button>
                    <?= form_close(); ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
