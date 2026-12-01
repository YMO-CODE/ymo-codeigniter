<?php defined('BASEPATH') OR exit('No direct script access allowed');
$cities_txt = $cities ? implode(' · ', array_map('html_escape', $cities)) : 'Pune · Indore · Nashik';
$wa_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false" class="me-1" style="vertical-align:-3px"><path fill="currentColor" d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.39-1.47-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.07.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2-1.41.25-.7.25-1.29.18-1.41-.08-.13-.27-.2-.57-.35M12.05 21.8h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.89-9.88 2.64 0 5.12 1.03 6.99 2.9a9.83 9.83 0 0 1 2.89 7c0 5.45-4.44 9.88-9.88 9.88m8.41-18.3A11.82 11.82 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.95L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.69 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.18-1.24-6.16-3.49-8.41z"/></svg>';
$is_popular = function ($p) { return stripos((string) $p['name'], 'comprehensive') !== FALSE; };
?>
<style>
.ymo-hero-trust{display:flex;flex-wrap:wrap;gap:.5rem 1rem;margin:1.25rem 0 0;padding:0;list-style:none;font-size:.95rem}
.ymo-hero-trust li{display:flex;align-items:center;gap:.35rem;opacity:.95}
.ymo-hero-trust .mi{font-size:1.15rem;color:#ffd54f}
.ymo-btn-wa{background:#25d366;border-color:#25d366;color:#fff}
.ymo-btn-wa:hover,.ymo-btn-wa:focus{background:#1ebe5a;border-color:#1ebe5a;color:#fff}
.ymo-hero-rebook{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.25);border-radius:14px;padding:.9rem 1rem;margin-bottom:1.25rem;max-width:560px}
.ymo-package-card{position:relative}
.ymo-package-card.is-popular{border:2px solid var(--ymo-primary)}
.ymo-pkg-badge{position:absolute;top:-12px;left:1.25rem;background:var(--ymo-primary);color:#fff;font-size:.75rem;font-weight:700;padding:.2rem .65rem;border-radius:999px;letter-spacing:.02em}
.ymo-pkg-more{font-size:.85rem;color:var(--ymo-grey-700);margin:-.5rem 0 1rem 1.4rem}
.ymo-pkg-note{font-size:.78rem;color:var(--ymo-grey-700);margin-top:-.25rem}
.ymo-pkg-alt{font-size:.875rem;font-weight:600;color:var(--ymo-primary);text-decoration:none;text-align:center;margin-top:.6rem}
.ymo-pkg-alt:hover{text-decoration:underline}
.ymo-help-card{display:flex;flex-direction:column;justify-content:center;height:100%;background:var(--ymo-grey-100,#f4f6f5);border:1px dashed rgba(0,0,0,.15)}
.ymo-review{height:100%}
.ymo-review .stars{color:#f5a623;letter-spacing:2px}
.ymo-faq details{border-bottom:1px solid rgba(0,0,0,.08);padding:.85rem 0}
.ymo-faq summary{font-weight:600;cursor:pointer;list-style:none;display:flex;justify-content:space-between;gap:1rem}
.ymo-faq summary::-webkit-details-marker{display:none}
.ymo-faq summary:after{content:"+";font-weight:700;color:var(--ymo-primary)}
.ymo-faq details[open] summary:after{content:"\2212"}
.ymo-faq details p{margin:.5rem 0 0;color:var(--ymo-grey-700)}
</style>

<section class="ymo-booking-hero">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <?php if (!empty($last_booking)): ?>
                    <?php
                    $car = trim(($last_booking['vehicle_make'] ?? '').' '.($last_booking['vehicle_variant'] ?? ''));
                    $first = trim((string) strtok((string) ($this->user['name'] ?? ''), ' '));
                    $active = in_array($last_booking['status'], array('pending', 'confirmed', 'in_progress'), TRUE);
                    ?>
                    <div class="ymo-hero-rebook">
                        <p class="mb-2">Welcome back<?= $first !== '' ? ', '.html_escape($first) : ''; ?>.
                            <?php if ($active): ?>
                                Your <?= html_escape($last_booking['package_name'] ?: 'booking'); ?><?= $car !== '' ? ' for the '.html_escape($car) : ''; ?>
                                is <strong><?= html_escape(str_replace('_', ' ', $last_booking['status'])); ?></strong>.
                            <?php else: ?>
                                Last time: <?= html_escape($last_booking['package_name'] ?: 'a service'); ?><?= $car !== '' ? ' for your '.html_escape($car) : ''; ?>.
                            <?php endif; ?>
                        </p>
                        <?php if ($active): ?>
                            <a href="<?= site_url('account/bookings/'.(int) $last_booking['id']); ?>" class="btn btn-light btn-sm">
                                <span class="mi mi-sm mi-leading">track_changes</span>Track it
                            </a>
                        <?php else: ?>
                            <a href="<?= site_url('booking/rebook/'.(int) $last_booking['id']); ?>" class="btn btn-light btn-sm">
                                <span class="mi mi-sm mi-leading">refresh</span>Book it again
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <h1 class="mb-3">Car servicing with free pick-up &amp; drop.</h1>
                <p class="lead mb-4">
                    Periodic service, AC repair, denting &amp; polishing by expert technicians.
                    Book in a minute, approve every extra before we fit it, pay when your car is back.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <?php if (!$this->user): ?>
                        <a href="<?= site_url('quick-book'); ?>" class="btn btn-warning btn-lg text-dark fw-bold">
                            <span class="mi mi-leading">bolt</span>Book now - no login
                        </a>
                    <?php else: ?>
                        <a href="#packages" class="btn btn-warning btn-lg text-dark fw-bold">
                            <span class="mi mi-leading">event_available</span>Book a service
                        </a>
                    <?php endif; ?>
                    <a href="<?= html_escape($wa_url); ?>" class="btn ymo-btn-wa btn-lg" target="_blank" rel="noopener" data-track="whatsapp-cta">
                        <?= $wa_svg; ?>WhatsApp us
                    </a>
                    <a href="#packages" class="btn btn-outline-light btn-lg">
                        <span class="mi mi-leading">build</span>See packages
                    </a>
                </div>
                <ul class="ymo-hero-trust">
                    <?php if ($review_count > 0): ?>
                        <li><span class="mi">star</span><?= html_escape(number_format($rating, 1)); ?>★ from <?= (int) $review_count; ?>+ Google reviews</li>
                    <?php endif; ?>
                    <li><span class="mi">local_shipping</span>Free pick-up &amp; drop</li>
                    <?php if ($warranty !== ''): ?>
                        <li><span class="mi">verified_user</span><?= html_escape($warranty); ?></li>
                    <?php endif; ?>
                    <li><span class="mi">location_on</span><?= $cities_txt; ?></li>
                </ul>
            </div>
        </div>
    </div>
</section>

<section class="container py-5">
    <div class="text-center mb-5">
        <p class="text-uppercase small fw-bold text-primary mb-1"><span class="mi mi-sm mi-leading">flag</span>How it works</p>
        <h2 class="mb-2">Three steps. No paperwork.</h2>
        <p class="ymo-muted">Pick a package, tell us your car, and we call you to fix a pick-up time.</p>
    </div>

    <div class="row g-4 mb-5">
        <div class="col-md-4">
            <div class="md-card-elevated h-100 text-center">
                <span class="mi mi-xl" style="color:var(--ymo-primary);">build</span>
                <div class="display-6 text-primary fw-bold mt-2">1</div>
                <h5>Choose a package</h5>
                <p class="ymo-muted mb-0">Periodic, AC or body care. Itemised estimate before any extra work.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="md-card-elevated h-100 text-center">
                <span class="mi mi-xl" style="color:var(--ymo-primary);">local_shipping</span>
                <div class="display-6 text-primary fw-bold mt-2">2</div>
                <h5>We pick up your car</h5>
                <p class="ymo-muted mb-0">Free pick-up and drop in our service areas, at a time that suits you.</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="md-card-elevated h-100 text-center">
                <span class="mi mi-xl" style="color:var(--ymo-primary);">event_available</span>
                <div class="display-6 text-primary fw-bold mt-2">3</div>
                <h5>Updates, then delivery</h5>
                <p class="ymo-muted mb-0">Photos and updates on WhatsApp, the inspection report, and you pay on delivery.</p>
            </div>
        </div>
    </div>

    <div class="text-center mb-4" id="packages">
        <h2 class="mb-2">Service packages</h2>
        <p class="ymo-muted">Prices are for most hatchbacks and sedans. We confirm the final price for your car before starting.</p>
    </div>
    <div class="row g-4">
        <?php foreach ($packages as $p): ?>
            <?php $pop = $is_popular($p); $features = (array) $p['features']; $more = count($features) - 5; ?>
            <div class="col-md-6 col-lg-4">
                <div class="md-card-elevated ymo-package-card<?= $pop ? ' is-popular' : ''; ?>">
                    <?php if ($pop): ?><span class="ymo-pkg-badge">Most popular</span><?php endif; ?>
                    <h4 class="mb-2"><?= html_escape($p['name']); ?></h4>
                    <div class="price mb-1">&#8377; <?= number_format((float) $p['price']); ?></div>
                    <p class="ymo-muted small"><?= html_escape($p['summary']); ?></p>
                    <ul>
                        <?php foreach (array_slice($features, 0, 5) as $f): ?>
                            <li><?= html_escape($f); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($more > 0): ?>
                        <p class="ymo-pkg-more">+ <?= (int) $more; ?> more <?= $more === 1 ? 'check' : 'checks'; ?></p>
                    <?php endif; ?>
                    <?php if ($this->user): ?>
                        <a href="<?= site_url('book/'.$p['slug']); ?>" class="btn btn-primary mt-auto">
                            <span class="mi mi-leading">event_available</span>Book now
                        </a>
                    <?php else: ?>
                        <a href="<?= site_url('quick-book?package='.rawurlencode($p['slug'])); ?>" class="btn btn-primary mt-auto">
                            <span class="mi mi-leading">event_available</span>Book now
                        </a>
                        <a href="<?= site_url('book/'.$p['slug']); ?>" class="ymo-pkg-alt">
                            Have an account? Book and track online
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <div class="col-md-6 col-lg-4">
            <div class="md-card-elevated ymo-help-card text-center">
                <span class="mi mi-xl mb-2" style="color:var(--ymo-primary);">support_agent</span>
                <h4 class="h5 mb-2">Not sure what your car needs?</h4>
                <p class="ymo-muted small mb-3">Tell us the problem or your last service date. We'll suggest the right package and price for your car.</p>
                <a href="<?= html_escape($wa_url); ?>" class="btn ymo-btn-wa mb-2" target="_blank" rel="noopener" data-track="whatsapp-cta">
                    <?= $wa_svg; ?>Ask on WhatsApp
                </a>
                <a href="<?= site_url('quick-book'); ?>" class="ymo-pkg-alt">Or request a call back</a>
            </div>
        </div>
    </div>
</section>

<?php if (!empty($reviews)): ?>
<section class="container pb-5">
    <div class="text-center mb-4">
        <h2 class="mb-2">What customers say</h2>
        <?php if ($review_count > 0): ?>
            <p class="ymo-muted"><?= html_escape(number_format($rating, 1)); ?>★ average from <?= (int) $review_count; ?>+ Google reviews</p>
        <?php endif; ?>
    </div>
    <div class="row g-4">
        <?php foreach ($reviews as $r): ?>
            <?php $txt = trim(preg_replace('/\s+/', ' ', (string) $r['text'])); if (mb_strlen($txt) > 230) { $txt = rtrim(mb_substr($txt, 0, 228)).'…'; } ?>
            <div class="col-md-4">
                <div class="md-card-elevated ymo-review">
                    <div class="stars mb-2" aria-label="<?= (int) $r['rating']; ?> out of 5 stars"><?= str_repeat('★', max(1, min(5, (int) $r['rating']))); ?></div>
                    <p class="mb-3">"<?= html_escape($txt); ?>"</p>
                    <p class="small ymo-muted mb-0"><strong><?= html_escape($r['author']); ?></strong><?= !empty($r['city']) ? ' · '.html_escape($r['city']) : ''; ?><?= !empty($r['source']) ? ' · '.html_escape($r['source']) : ''; ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-lg-8 ymo-faq">
            <h2 class="text-center mb-3">Questions</h2>
            <details>
                <summary>Is pick-up and drop really free?</summary>
                <p>Yes, within our service areas in <?= html_escape($cities ? implode(', ', $cities) : 'Pune, Indore and Nashik'); ?>. Our driver collects the car and brings it back after the work.</p>
            </details>
            <details>
                <summary>Will the price change once you see my car?</summary>
                <p>Package prices are a starting point. If your car needs anything more, we send an itemised estimate on WhatsApp first and only go ahead with what you approve.</p>
            </details>
            <details>
                <summary>When do I pay?</summary>
                <p>For most bookings, when your car is delivered after the work is done. UPI, card and cash are accepted.</p>
            </details>
            <details>
                <summary>Is the work covered by a warranty?</summary>
                <p><?= html_escape($warranty !== '' ? $warranty.'.' : 'Eligible service work carries a limited warranty.'); ?> Claim it with your booking reference.</p>
            </details>
            <details>
                <summary>How will I know what is happening with my car?</summary>
                <p>We send updates and photos on WhatsApp, share the check-in inspection report, and you can follow the job from My bookings.</p>
            </details>
        </div>
    </div>
</section>

<section class="container pb-5">
    <div class="md-card-filled text-center py-4 px-3">
        <h2 class="h4 mb-2">Ready when you are</h2>
        <p class="ymo-muted mb-3">Book in a minute and we call you to fix the pick-up time.</p>
        <div class="d-flex flex-wrap gap-2 justify-content-center">
            <a href="<?= $this->user ? '#packages' : site_url('quick-book'); ?>" class="btn btn-primary btn-lg">
                <span class="mi mi-leading">event_available</span>Book a service
            </a>
            <a href="<?= html_escape($wa_url); ?>" class="btn ymo-btn-wa btn-lg" target="_blank" rel="noopener" data-track="whatsapp-cta">
                <?= $wa_svg; ?>WhatsApp us
            </a>
        </div>
    </div>
</section>
