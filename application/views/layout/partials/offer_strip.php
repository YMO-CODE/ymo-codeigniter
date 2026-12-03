<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Standing-offer strip at the very top of public pages.
 * Text lives in config/marketing_business.php ('standing_offer'). Hidden on luxury pages.
 */
$ymo_offer = function_exists('marketing_business_config') ? marketing_business_config() : array();
$ymo_offer = (isset($ymo_offer['standing_offer']) && is_array($ymo_offer['standing_offer'])) ? $ymo_offer['standing_offer'] : array();
$ymo_offer_path = isset($current) ? (string) $current : trim((string) get_instance()->uri->uri_string(), '/');
if (empty($ymo_offer['show']) || empty($ymo_offer['text']) || strpos($ymo_offer_path, 'luxury') !== FALSE) {
    return;
}
$ymo_offer_wa = function_exists('marketing_business_whatsapp_url')
    ? marketing_business_whatsapp_url(!empty($ymo_offer['whatsapp']) ? $ymo_offer['whatsapp'] : 'Hi YMO, I would like to book a car service')
    : 'https://wa.me/917744065904';
$ymo_offer_short = !empty($ymo_offer['short']) ? $ymo_offer['short'] : $ymo_offer['text'];
?>
<style>
.ymo-offer-strip{background:#ffd23f;color:#14230f;font-size:.875rem;line-height:1.35}
.ymo-offer-strip .container{display:flex;align-items:center;justify-content:center;gap:.6rem;padding-top:.45rem;padding-bottom:.45rem;text-align:center;flex-wrap:wrap}
.ymo-offer-strip__tag{background:#14230f;color:#ffd23f;font-weight:700;font-size:.7rem;letter-spacing:.08em;text-transform:uppercase;border-radius:999px;padding:.15rem .55rem}
.ymo-offer-strip__text{font-weight:600}
.ymo-offer-strip__cta{color:#14230f;font-weight:700;text-decoration:underline;text-underline-offset:2px;white-space:nowrap}
.ymo-offer-strip__cta:hover,.ymo-offer-strip__cta:focus{color:#000}
.ymo-offer-strip__short{display:none}
@media (max-width:575.98px){.ymo-offer-strip{font-size:.8125rem}.ymo-offer-strip .container{gap:.4rem}.ymo-offer-strip__full{display:none}.ymo-offer-strip__short{display:inline}.ymo-offer-strip__tag{display:none}}
</style>
<div class="ymo-offer-strip" role="region" aria-label="Current offer">
    <div class="container">
        <span class="ymo-offer-strip__tag"><?= html_escape(!empty($ymo_offer['label']) ? $ymo_offer['label'] : 'Offer'); ?></span>
        <span class="ymo-offer-strip__text"><span class="ymo-offer-strip__full"><?= html_escape($ymo_offer['text']); ?></span><span class="ymo-offer-strip__short"><?= html_escape($ymo_offer_short); ?></span></span>
        <a class="ymo-offer-strip__cta" href="<?= html_escape($ymo_offer_wa); ?>" target="_blank" rel="noopener" data-track="whatsapp-cta" data-track-label="offer-strip"><?= html_escape(!empty($ymo_offer['cta']) ? $ymo_offer['cta'] : 'Book now'); ?></a>
    </div>
</div>
