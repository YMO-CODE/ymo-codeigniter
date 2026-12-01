<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Luxury pages (hub + brand). Content: config/marketing_luxury.php, keyed by $page['luxury_key'].
 * Styles: assets/css/marketing-luxury.css (scoped to .lx).
 */
$lx_all = require APPPATH.'config/marketing_luxury.php';
$lx_key = isset($page['luxury_key']) && isset($lx_all[$page['luxury_key']]) ? $page['luxury_key'] : 'hub';
$lx = $lx_all[$lx_key];
$c  = $lx_all['common'];
$is_hub = $lx_key === 'hub';

$wa = function_exists('marketing_business_whatsapp_url')
    ? marketing_business_whatsapp_url($lx['wa'])
    : 'https://wa.me/917744065904?text='.rawurlencode($lx['wa']);
$phone_disp = function_exists('marketing_business_phone_display') ? marketing_business_phone_display() : '+91 75587 83868';
$phone_tel  = function_exists('marketing_business_field') ? marketing_business_field('phone_e164', '+917558783868') : '+917558783868';
$parts      = function_exists('marketing_business_field') ? marketing_business_field('parts_policy', '') : '';
$warranty   = function_exists('marketing_business_field') ? marketing_business_field('warranty_badge', '') : '';

$reviews = array();
$rev_file = APPPATH.'config/marketing_reviews.php';
if (is_file($rev_file)) {
    $all = require $rev_file;
    if (is_array($all)) {
        $reviews = array_slice(array_values(array_filter($all, function ($r) {
            return (int) ($r['rating'] ?? 0) >= 5 && trim((string) ($r['text'] ?? '')) !== '';
        })), 0, 3);
    }
}
$faq_items = isset($faq) && is_array($faq) ? $faq : (isset($page['faq']) ? $page['faq'] : array());
$css_file = FCPATH.'assets/css/marketing-luxury.css';
$css_v = is_file($css_file) ? (int) filemtime($css_file) : 1;
$wa_icon = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.39-1.47-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.07.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2-1.41.25-.7.25-1.29.18-1.41-.08-.13-.27-.2-.57-.35M12.05 21.8h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.89-9.88 2.64 0 5.12 1.03 6.99 2.9a9.83 9.83 0 0 1 2.89 7c0 5.45-4.44 9.88-9.88 9.88m8.41-18.3A11.82 11.82 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.95L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.69 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.18-1.24-6.16-3.49-8.41z"/></svg>';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&display=swap">
<link rel="stylesheet" href="<?= html_escape(base_url('assets/css/marketing-luxury.css?v='.$css_v)); ?>">

<div class="lx">
    <section class="lx-hero">
        <img class="lx-hero__bg" src="<?= html_escape($c['hero_image']); ?>" alt="" width="1600" height="900" fetchpriority="high" decoding="async">
        <div class="container">
            <p class="lx-eyebrow"><?= html_escape($lx['eyebrow']); ?></p>
            <h1 class="lx-display"><?= html_escape($lx['h1']); ?></h1>
            <p class="lx-lead"><?= html_escape($lx['lead']); ?></p>
            <div class="lx-actions">
                <a href="<?= html_escape($wa); ?>" class="lx-btn lx-btn--primary" target="_blank" rel="noopener" data-track="whatsapp-cta">
                    <?= $wa_icon; ?>Get a quote on WhatsApp
                </a>
                <a href="tel:<?= html_escape($phone_tel); ?>" class="lx-btn lx-btn--ghost" data-track="call-cta">
                    <span class="mi" aria-hidden="true">call</span>Call <?= html_escape($phone_disp); ?>
                </a>
            </div>
            <?php if (!empty($lx['from'])): ?>
                <p class="lx-hero-note">Periodic service from <strong><?= html_escape($lx['from']); ?></strong>, depending on model and what is due.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="lx-trust" aria-label="Why owners choose us">
        <div class="container">
            <ul>
                <?php foreach ($c['trust'] as $t): ?>
                    <li><span class="mi" aria-hidden="true"><?= html_escape($t['icon']); ?></span><?= html_escape($t['label']); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>

    <section class="lx-section">
        <div class="container">
            <div class="lx-split">
                <div>
                    <p class="lx-kicker">Before you pay the dealer</p>
                    <h2 class="lx-h2">Got a dealer estimate for your <?= html_escape($lx['brand']); ?>?</h2>
                    <p class="lx-body">Send a photo of it on WhatsApp. It costs nothing to ask.</p>
                    <ul class="lx-checks">
                        <?php foreach ($c['estimate_points'] as $pt): ?>
                            <li><?= html_escape($pt); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <a href="<?= html_escape($wa); ?>" class="lx-btn lx-btn--primary" target="_blank" rel="noopener" data-track="whatsapp-cta">
                        <?= $wa_icon; ?>Send my estimate on WhatsApp
                    </a>
                </div>
                <div class="lx-estimate" aria-label="Example of how we mark up an estimate">
                    <div class="lx-estimate__head">
                        <span>Estimate review</span><span class="lx-estimate__tag">Example</span>
                    </div>
                    <ul>
                        <?php foreach ($c['estimate_example'] as $row): ?>
                            <?php $cls = $row['tag'] === 'Due now' ? 'is-due' : ($row['tag'] === 'Can wait' ? 'is-wait' : 'is-no'); ?>
                            <li><span><?= html_escape($row['item']); ?></span><em class="<?= $cls; ?>"><?= html_escape($row['tag']); ?></em></li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="lx-estimate__foot">Every line explained. You decide what we do.</p>
                </div>
            </div>
        </div>
    </section>

    <?php if ($is_hub): ?>
        <section class="lx-section lx-section--alt">
            <div class="container">
                <p class="lx-kicker">Brands</p>
                <h2 class="lx-h2">What we service</h2>
                <div class="lx-brands">
                    <?php foreach ($lx['brands'] as $b): ?>
                        <a class="lx-brand" href="<?= html_escape($b['href']); ?>">
                            <span class="lx-brand__name"><?= html_escape($b['name']); ?></span>
                            <span class="lx-brand__models"><?= html_escape($b['models']); ?></span>
                            <span class="lx-brand__from">Periodic service from <?= html_escape($b['from']); ?></span>
                            <span class="lx-brand__go">View <?= html_escape($b['name']); ?> service <span class="mi" aria-hidden="true">arrow_forward</span></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <p class="lx-body lx-muted mt-4 mb-0">We also service <?= html_escape($lx['other_brands']); ?>. <a href="<?= html_escape($wa); ?>" target="_blank" rel="noopener">Tell us your model on WhatsApp</a> and we will confirm before booking.</p>
            </div>
        </section>
    <?php else: ?>
        <section class="lx-section lx-section--alt">
            <div class="container">
                <div class="lx-split lx-split--even">
                    <div>
                        <p class="lx-kicker">Models</p>
                        <h2 class="lx-h2"><?= html_escape($lx['brand']); ?> models we service</h2>
                        <ul class="lx-chips">
                            <?php foreach ($lx['models'] as $m): ?><li><?= html_escape($m); ?></li><?php endforeach; ?>
                            <li>and more</li>
                        </ul>
                        <p class="lx-body"><?= html_escape($lx['jobs_intro']); ?></p>
                    </div>
                    <div>
                        <p class="lx-kicker">Services</p>
                        <h2 class="lx-h2">Typical work</h2>
                        <ul class="lx-list">
                            <li>Periodic / scheduled maintenance</li>
                            <li>Brake and suspension work</li>
                            <li>AC diagnosis and repair</li>
                            <li>Engine and electrical diagnostics</li>
                            <li>Denting, painting and detailing</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <section class="lx-section">
        <div class="container">
            <p class="lx-kicker">How it works</p>
            <h2 class="lx-h2">How a luxury job runs</h2>
            <ol class="lx-steps">
                <?php foreach ($c['process'] as $i => $s): ?>
                    <li>
                        <span class="lx-steps__n"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT); ?></span>
                        <h3><?= html_escape($s['title']); ?></h3>
                        <p><?= html_escape($s['text']); ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </section>

    <section class="lx-section lx-section--alt">
        <div class="container">
            <div class="lx-split lx-split--media">
                <div>
                    <p class="lx-kicker">Our workshop</p>
                    <h2 class="lx-h2">Lifts, diagnostics and the right fluids</h2>
                    <p class="lx-body"><?= html_escape($c['workshop_text']); ?></p>
                    <?php if ($parts !== ''): ?>
                        <h3 class="lx-h3">Parts policy</h3>
                        <p class="lx-body"><?= html_escape($parts); ?></p>
                    <?php endif; ?>
                </div>
                <div class="lx-gallery">
                    <?php foreach ($c['workshop_images'] as $img): ?>
                        <img src="<?= html_escape($img['src']); ?>" alt="<?= html_escape($img['alt']); ?>" width="<?= (int) $img['w']; ?>" height="<?= (int) $img['h']; ?>" loading="lazy" decoding="async">
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="lx-section">
        <div class="container">
            <div class="lx-split lx-split--even">
                <div class="lx-panel">
                    <p class="lx-kicker">Pricing</p>
                    <h2 class="lx-h2">Indicative price</h2>
                    <p class="lx-body"><?= html_escape($lx['price_note']); ?></p>
                    <p class="lx-body lx-muted mb-0">Send your model or dealer estimate on WhatsApp for an exact, itemised quote.</p>
                </div>
                <div class="lx-panel">
                    <p class="lx-kicker">Warranty</p>
                    <h2 class="lx-h2">Still under warranty?</h2>
                    <p class="lx-body">If your car is still under the manufacturer's warranty, check your warranty terms before servicing anywhere else. Out of warranty, or unsure? Send us the details and we will tell you honestly what makes sense.</p>
                    <?php if ($warranty !== ''): ?>
                        <p class="lx-body lx-muted mb-0">Our own work: <?= html_escape($warranty); ?>.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <?php if ($reviews): ?>
        <section class="lx-section lx-section--alt">
            <div class="container">
                <p class="lx-kicker">Reviews</p>
                <h2 class="lx-h2">Rated 4.8 on Google</h2>
                <div class="lx-reviews">
                    <?php foreach ($reviews as $r): ?>
                        <?php $txt = trim(preg_replace('/\s+/', ' ', (string) $r['text'])); if (mb_strlen($txt) > 220) { $txt = rtrim(mb_substr($txt, 0, 218)).'…'; } ?>
                        <figure class="lx-review">
                            <blockquote><?= html_escape($txt); ?></blockquote>
                            <figcaption><?= html_escape($r['author']); ?><?= !empty($r['city']) ? ' · '.html_escape($r['city']) : ''; ?> · Google</figcaption>
                        </figure>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($faq_items): ?>
        <section class="lx-section">
            <div class="container lx-narrow">
                <p class="lx-kicker">Questions</p>
                <h2 class="lx-h2">Before you book</h2>
                <div class="lx-faq">
                    <?php foreach ($faq_items as $f): ?>
                        <?php if (empty($f['q']) || empty($f['a'])) { continue; } ?>
                        <details>
                            <summary><?= html_escape($f['q']); ?></summary>
                            <p><?= html_escape($f['a']); ?></p>
                        </details>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <section class="lx-cta">
        <div class="container">
            <div class="lx-split lx-split--even lx-split--center">
                <div>
                    <h2 class="lx-display lx-display--sm">Send us your <?= html_escape($lx['brand']); ?> estimate</h2>
                    <p class="lx-body">We reply with what is due, our itemised price, and a pick-up slot.</p>
                    <div class="lx-actions">
                        <a href="<?= html_escape($wa); ?>" class="lx-btn lx-btn--primary" target="_blank" rel="noopener" data-track="whatsapp-cta">
                            <?= $wa_icon; ?>Get a quote on WhatsApp
                        </a>
                        <a href="tel:<?= html_escape($phone_tel); ?>" class="lx-btn lx-btn--ghost" data-track="call-cta">
                            <span class="mi" aria-hidden="true">call</span>Call us
                        </a>
                    </div>
                </div>
                <div class="lx-form">
                    <?php $this->load->view('marketing/partials/callback_form', array(
                        'callback_from' => isset($canonical_path) ? $canonical_path : '',
                        'callback_page' => $page,
                    )); ?>
                </div>
            </div>
            <?php if (!$is_hub): ?>
                <p class="lx-links"><a href="/premium-luxury-car-service-pune">All luxury brands in Pune</a> · <a href="/brands">Other brands</a></p>
            <?php else: ?>
                <p class="lx-links"><a href="/services">All services</a> · <a href="/brands">All brands</a></p>
            <?php endif; ?>
        </div>
    </section>
</div>
