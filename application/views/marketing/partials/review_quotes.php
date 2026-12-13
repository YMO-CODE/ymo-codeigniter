<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Latest real 5-star Google reviews for this workshop (see marketing_workshop_review_highlights()).
 * @var array $review_quotes  {label, reviews_url, items[{name,text,when}]}
 */
if (empty($review_quotes['items'])) {
    return;
}
?>
<section class="ymo-review-quotes mb-5" aria-labelledby="ymo-review-quotes-h">
    <h2 id="ymo-review-quotes-h" class="md-headline-md mb-1">What customers say about our <?= html_escape($review_quotes['label']); ?> workshop</h2>
    <p class="md-body-md ymo-muted mb-3">Recent 5-star reviews from our Google listing.</p>
    <div class="row g-3">
        <?php foreach ($review_quotes['items'] as $q): ?>
            <div class="col-md-4">
                <figure class="md-card-elevated h-100 mb-0 d-flex flex-column">
                    <div class="ymo-review-quotes__stars" aria-label="5 out of 5 stars">★★★★★</div>
                    <blockquote class="md-body-md mb-3 flex-grow-1">“<?= html_escape($q['text']); ?>”</blockquote>
                    <figcaption class="md-label-lg"><?= html_escape($q['name']); ?><?php if ($q['when'] !== ''): ?> <span class="ymo-muted fw-normal">· <?= html_escape($q['when']); ?></span><?php endif; ?></figcaption>
                </figure>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if (!empty($review_quotes['reviews_url'])): ?>
        <p class="md-body-md mt-3 mb-0"><a href="<?= html_escape($review_quotes['reviews_url']); ?>" target="_blank" rel="noopener">Read all our reviews on Google</a></p>
    <?php endif; ?>
</section>
<style>.ymo-review-quotes__stars{color:#f5a623;font-size:1.05rem;letter-spacing:.1em;margin-bottom:.5rem}.ymo-review-quotes blockquote{margin:0;color:var(--md-sys-color-on-surface)}</style>
