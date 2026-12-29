<?php
defined('BASEPATH') OR exit('No direct script access allowed');
$ci      = &get_instance();
$admin   = $ci->session->userdata('admin');
$brand_name = $ci->config->item('ymo_brand_name');
$page_title = isset($title) ? $title.' - Admin · '.$brand_name : 'Admin · '.$brand_name;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <title><?= html_escape($page_title); ?></title>
    <link rel="icon" type="image/png" href="<?= base_url('assets/img/logo.png'); ?>">
    <meta name="theme-color" content="#1d2026">
    <link rel="manifest" href="<?= admin_url('ymochat/app-manifest'); ?>">
    <link rel="apple-touch-icon" href="<?= base_url('assets/img/crm-apple-touch-180.png?v=2'); ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="YMO CRM">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <script>
    // YMO CRM app: the service worker shows YMOChat alerts even when the CRM is closed.
    if ('serviceWorker' in navigator) { window.addEventListener('load', function () { navigator.serviceWorker.register('/ymochat-sw.js').catch(function () {}); }); }
    // Alert tapped: open the page it is about (the service worker sends it, or left it in a cache
    // when the app had to start first). Only within 60 s of the tap, only on this host.
    (function () {
        function go(url) {
            try {
                var u = new URL(url, location.href);
                if (u.origin !== location.origin || u.href === location.href) { return; }
                location.href = u.href;
            } catch (e) {}
        }
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.addEventListener('message', function (e) {
                if (e.data && e.data.type === 'ymo-open' && e.data.url) { go(e.data.url); }
            });
        }
        if (window.caches) {
            caches.open('ymo-pending').then(function (c) {
                return c.match('/__ymo_pending').then(function (r) {
                    if (!r) { return; }
                    return r.json().then(function (p) {
                        c.delete('/__ymo_pending');
                        if (p && p.url && Date.now() - p.at < 60000) { go(p.url); }
                    });
                });
            }).catch(function () {});
        }
    })();
    // Phones that installed the app when it opened on YMOChat keep that start page (iPhone never
    // updates it). On a fresh launch of the installed app straight onto YMOChat, go Home instead.
    // Alert taps open YMOChat with ?v=... so they are not affected.
    (function () {
        try {
            var standalone = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
            if (!standalone || sessionStorage.getItem('ymoAppLaunched')) { return; }
            sessionStorage.setItem('ymoAppLaunched', '1');
            var chat = <?= json_encode((string) parse_url(admin_url('ymochat'), PHP_URL_PATH)); ?>;
            if (location.pathname.replace(/\/$/, '') === chat && !location.search && !document.referrer) {
                location.replace(<?= json_encode(admin_url('dashboard')); ?>);
            }
        } catch (e) {}
    })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= base_url('assets/css/ymo.css?v='.(int) @filemtime(FCPATH.'assets/css/ymo.css')); ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/admin-mobile.css?v='.(int) @filemtime(FCPATH.'assets/css/admin-mobile.css')); ?>">
</head>
<body class="ymo-admin-body<?= !empty($fab) ? ' am-has-fab' : ''; ?>">
<div class="ymo-admin-shell">
    <header class="ymo-admin-mobile-bar d-md-none">
        <button class="ymo-admin-menu-btn" type="button"
                data-bs-toggle="offcanvas" data-bs-target="#ymoAdminDrawer"
                aria-controls="ymoAdminDrawer" aria-label="Open admin menu">
            <span class="mi" aria-hidden="true">menu</span>
        </button>
        <div class="ymo-admin-mobile-bar-meta">
            <span class="ymo-admin-mobile-bar-title"><?= isset($title) ? html_escape($title) : 'Admin'; ?></span>
            <small><?= html_escape($admin['name'] ?? 'Admin'); ?></small>
        </div>
    </header>

    <aside class="ymo-admin-side d-none d-md-block">
        <a class="ymo-admin-brand" href="<?= admin_url('dashboard'); ?>" aria-label="<?= html_escape($brand_name); ?> Admin">
            <img src="<?= base_url('assets/img/logo.png'); ?>" alt="<?= html_escape($brand_name); ?>">
        </a>
        <div class="ymo-admin-brand-tag">Admin Panel</div>
        <nav>
            <?php $this->load->view('layout/partials/admin_nav'); ?>
        </nav>
    </aside>

    <aside class="offcanvas offcanvas-start ymo-admin-drawer d-md-none" tabindex="-1"
           id="ymoAdminDrawer" aria-labelledby="ymoAdminDrawerLabel">
        <div class="ymo-admin-drawer-head">
            <a href="<?= admin_url('dashboard'); ?>" id="ymoAdminDrawerLabel" class="ymo-admin-drawer-brand">
                <img src="<?= base_url('assets/img/logo.png'); ?>" alt="<?= html_escape($brand_name); ?>">
            </a>
            <button type="button" class="ymo-drawer-close" data-bs-dismiss="offcanvas" aria-label="Close menu">
                <span class="mi" aria-hidden="true">close</span>
            </button>
        </div>
        <div class="ymo-admin-drawer-tag">Admin Panel</div>
        <nav class="ymo-admin-drawer-nav" data-admin-drawer-nav>
            <?php $this->load->view('layout/partials/admin_nav'); ?>
        </nav>
    </aside>

    <section class="ymo-admin-main">
        <div class="d-none d-md-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h1 class="h4 mb-0"><?= isset($title) ? html_escape($title) : 'Admin'; ?></h1>
            <small class="ymo-muted">Signed in as <strong><?= html_escape($admin['name'] ?? 'Admin'); ?></strong></small>
        </div>
        <?php $this->load->view('layout/partials/flash'); ?>
        <?= $content; ?>
    </section>
</div>
<?php if (!empty($fab)): /* page's main "new" action as a floating button on phones: array(url, label, icon) */ ?>
<a class="am-fab" href="<?= html_escape($fab[0]); ?>"><span class="mi" aria-hidden="true"><?= html_escape($fab[2] ?? 'add'); ?></span><?= html_escape($fab[1]); ?></a>
<?php endif; ?>
<?php $this->load->view('layout/partials/admin_bottom'); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= base_url('assets/js/ymo.js?v='.(int) @filemtime(FCPATH.'assets/js/ymo.js')); ?>"></script>
<script src="<?= base_url('assets/js/admin-mobile.js?v='.(int) @filemtime(FCPATH.'assets/js/admin-mobile.js')); ?>"></script>
<script src="<?= base_url('assets/js/admin-busy.js?v='.(int) @filemtime(FCPATH.'assets/js/admin-busy.js')); ?>"></script>
<script>
/* Any form that uploads a file: the button turns into "Uploading…" with a spinner and can't be
   pressed again until the next page loads. Skipped when another handler cancelled the submit
   (a confirm box answered No, a size check failed). */
(function () {
    function hasFile(form) {
        return Array.prototype.some.call(form.querySelectorAll('input[type=file]'), function (i) { return i.files && i.files.length; });
    }
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement) || !hasFile(form)) { return; }
        if (form.dataset.uploading === '1') { e.preventDefault(); return; }
        if (e.defaultPrevented) { return; }
        form.dataset.uploading = '1';
        var btn = e.submitter || form.querySelector('button[type=submit], button:not([type]), input[type=submit]');
        if (!btn) { return; }
        btn.dataset.label = btn.tagName === 'INPUT' ? btn.value : btn.innerHTML;
        btn.classList.add('disabled');
        btn.setAttribute('aria-disabled', 'true');
        btn.style.pointerEvents = 'none';
        if (btn.tagName === 'INPUT') { btn.value = 'Uploading…'; }
        else { btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Uploading…'; }
    });
    // Coming back with the browser's Back button: give the button back.
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) { return; }
        document.querySelectorAll('form[data-uploading="1"]').forEach(function (form) {
            form.dataset.uploading = '';
            form.querySelectorAll('[aria-disabled="true"][data-label]').forEach(function (btn) {
                if (btn.tagName === 'INPUT') { btn.value = btn.dataset.label; } else { btn.innerHTML = btn.dataset.label; }
                btn.classList.remove('disabled'); btn.removeAttribute('aria-disabled'); btn.style.pointerEvents = '';
            });
        });
    });
})();
</script>
</body>
</html>
