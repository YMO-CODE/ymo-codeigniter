<?php defined('BASEPATH') OR exit('No direct script access allowed');
$fuel_types = array('petrol' => 'Petrol', 'diesel' => 'Diesel', 'cng' => 'CNG', 'electric' => 'Electric', 'hybrid' => 'Hybrid', 'lpg' => 'LPG');
$transmissions = array('mt' => 'MT', 'at' => 'AT', 'amt' => 'AMT', 'cvt' => 'CVT', 'dct' => 'DCT');
$est_mode = isset($mode) && $mode === 'estimate';
$guess = $booking ? strtolower(trim($booking['vehicle_variant'].' '.$booking['package_name'])) : '';
$guess_fuel = '';
foreach ($fuel_types as $k => $l) { if ($guess !== '' && strpos($guess, $k) !== FALSE) { $guess_fuel = $k; break; } }
?>
<style>
/* Outlined fields with a leading icon and the label on the border (OkMechanic style). */
.okf{position:relative;display:flex;align-items:center;gap:.6rem;min-height:56px;padding:0 .85rem;border:1px solid #8f969c;border-radius:6px;background:#fff;margin-bottom:1rem}
.okf:focus-within{border-color:var(--ymo-primary,#3a6f37);box-shadow:0 0 0 1px var(--ymo-primary,#3a6f37)}
.okf>.mi{font-size:1.35rem;color:#444;flex:0 0 auto}
.okf>label{position:absolute;top:-.6rem;left:.6rem;padding:0 .3rem;background:#fff;font-size:.78rem;color:#555;line-height:1.1;pointer-events:none}
.okf:focus-within>label{color:var(--ymo-primary,#3a6f37)}
.okf .form-control,.okf .form-select{border:0;box-shadow:none!important;padding:.85rem 0;background-color:transparent;font-size:1rem}
.okf .form-select{padding-right:1.75rem;background-position:right 0 center}
.okf textarea.form-control{padding:.9rem 0;min-height:56px}
.okf-row{display:grid;grid-template-columns:1fr 1fr;gap:0 .75rem}
.ok-section{font-size:.8rem;color:#666;display:flex;align-items:center;gap:.6rem;margin:.25rem 0 1rem}
.ok-section::after{content:"";flex:1;height:1px;background:#d6d9dc}
.ok-submit{width:100%;min-height:52px;border-radius:26px;font-size:1.05rem;font-weight:600}
@media (max-width:767.98px){.ok-submit-bar{position:sticky;bottom:0;background:linear-gradient(rgba(255,255,255,0),#fff 30%);padding:1rem 0 .5rem;margin:0 -.25rem}}
</style>
<?php if ($est_mode): ?>
<a href="<?= admin_url('estimates'); ?>" class="small"><span class="mi mi-sm mi-leading">arrow_back</span>All estimates</a>
<?php else: ?>
<a href="<?= $booking && crm_can('bookings.manage') ? admin_url('bookings/'.(int) $booking['id']) : admin_url('job-cards'); ?>" class="small"><span class="mi mi-sm mi-leading">arrow_back</span><?= $booking ? 'Back to booking' : 'All work orders'; ?></a>
<?php endif; ?>

<div class="row g-3 mt-1">
<div class="col-lg-8">
<?= form_open(admin_url($est_mode ? 'estimates/new' : 'job-cards/new'), array('class' => 'md-card-elevated', 'id' => 'wo-new')); ?>
    <?php if ($booking): ?>
        <input type="hidden" name="booking_id" value="<?= (int) $booking['id']; ?>">
        <h2 class="h5 mb-2"><span class="mi mi-leading">event_note</span>From booking <?= html_escape($booking['reference']); ?></h2>
        <p class="mb-3">
            <strong><?= html_escape($booking['user_name']); ?></strong> · <?= html_escape($booking['user_mobile']); ?><br>
            <?= html_escape($booking['vehicle_number']); ?> · <?= html_escape(trim($booking['vehicle_make'].' '.$booking['vehicle_variant'])); ?><br>
            <span class="small ymo-muted">Package <?= html_escape($booking['package_name']); ?> is added as the first service line.</span>
        </p>
    <?php else: ?>
        <div class="okf mt-2 mb-1">
            <span class="mi" aria-hidden="true">search</span>
            <label for="wo_car_q">Car number *</label>
            <input class="form-control text-uppercase" id="wo_car_q" autocomplete="off" inputmode="text" maxlength="20"
                   placeholder="Full number or last 4 digits (e.g. 2916)" autofocus>
        </div>
        <div id="wo_car_results" class="list-group mb-2"></div>
        <p class="small ymo-muted mb-3" id="wo_car_hint">Pick the car to fill in the customer. New car or customer? Fill in the details below.</p>

        <div class="ok-section">Customer</div>
        <div class="okf">
            <span class="mi" aria-hidden="true">call</span>
            <label for="wo_mobile">Mobile *</label>
            <input class="form-control" name="mobile" id="wo_mobile" inputmode="numeric" maxlength="10" required pattern="[6-9][0-9]{9}" placeholder="10-digit mobile">
        </div>
        <p class="small mb-3" id="wo_note" style="margin-top:-.6rem"><span class="ymo-muted">An existing customer and their cars are filled in from the mobile.</span></p>
        <div class="okf">
            <span class="mi" aria-hidden="true">person</span>
            <label for="wo_name">Customer name *</label>
            <input class="form-control" name="name" id="wo_name" required maxlength="120">
        </div>
        <div class="okf">
            <span class="mi" aria-hidden="true">mail</span>
            <label for="wo_email">Email (optional)</label>
            <input class="form-control" type="email" name="email" id="wo_email" maxlength="180">
        </div>
        <div class="okf">
            <span class="mi" aria-hidden="true">home</span>
            <label for="wo_address">Address (optional)</label>
            <textarea class="form-control" name="address" id="wo_address" rows="2" maxlength="255" placeholder="Flat / house, society, street, area"></textarea>
        </div>

        <div class="ok-section">Car</div>
        <div class="okf" id="wo_vehicle_pick" hidden>
            <span class="mi" aria-hidden="true">directions_car</span>
            <label for="wo_vehicle_id">Car *</label>
            <select class="form-select" name="vehicle_id" id="wo_vehicle_id"><option value="0">+ Add another car</option></select>
        </div>
        <div id="wo_vehicle_new">
            <div class="okf-row">
                <div class="okf">
                    <span class="mi" aria-hidden="true">directions_car</span>
                    <label for="wo_make">Make *</label>
                    <select class="form-select" name="make_id" id="wo_make">
                        <option value="">Select</option>
                        <?php foreach ($makes as $m): ?><option value="<?= (int) $m['id']; ?>"><?= html_escape($m['name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="okf">
                    <span class="mi" aria-hidden="true">style</span>
                    <label for="wo_variant">Model *</label>
                    <input class="form-control" name="variant" id="wo_variant" maxlength="120" placeholder="e.g. Baleno Zeta">
                </div>
            </div>
            <div class="okf">
                <span class="mi" aria-hidden="true">pin</span>
                <label for="wo_vehicle_number">Registration number *</label>
                <input class="form-control text-uppercase" name="vehicle_number" id="wo_vehicle_number" maxlength="20" placeholder="MH12AB1234">
            </div>
        </div>
    <?php endif; ?>

    <div class="okf-row mt-2">
        <div class="okf">
            <span class="mi" aria-hidden="true">local_gas_station</span>
            <label for="wo_fuel_type">Fuel type<?= $est_mode ? '' : ' *'; ?></label>
            <select class="form-select" name="fuel_type" id="wo_fuel_type" <?= $est_mode ? '' : 'required'; ?>>
                <option value="">Select</option>
                <?php foreach ($fuel_types as $k => $l): ?><option value="<?= $k; ?>" <?= $guess_fuel === $k ? 'selected' : ''; ?>><?= $l; ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="okf">
            <span class="mi" aria-hidden="true">settings</span>
            <label for="wo_transmission">Transmission type</label>
            <select class="form-select" name="transmission" id="wo_transmission">
                <option value="">Select</option>
                <?php foreach ($transmissions as $k => $l): ?><option value="<?= $k; ?>"><?= $l; ?></option><?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="ok-section">Additional details</div>

    <div class="okf">
        <span class="mi" aria-hidden="true">person</span>
        <label for="wo_advisor">Supervisor *</label>
        <select class="form-select" name="advisor_id" id="wo_advisor" required>
            <?php foreach ($admins as $a): ?><option value="<?= (int) $a['id']; ?>" <?= (int) $a['id'] === $me ? 'selected' : ''; ?>><?= html_escape($a['name']); ?></option><?php endforeach; ?>
        </select>
    </div>
    <?php if (!$est_mode): ?>
    <div class="okf">
        <span class="mi" aria-hidden="true">work</span>
        <label for="wo_btype">Booking type *</label>
        <select class="form-select" name="booking_type" id="wo_btype" required>
            <option value="workshop">Walk-in at workshop</option>
            <option value="pickup" <?= $booking ? 'selected' : ''; ?>>Our pick-up</option>
            <option value="doorstep">Doorstep service</option>
        </select>
    </div>
    <?php endif; ?>
    <div class="okf">
        <span class="mi" aria-hidden="true">warehouse</span>
        <label for="wo_ws">Department *</label>
        <select class="form-select" name="workshop" id="wo_ws" required>
            <?php foreach ($workshops as $slug => $w): ?><option value="<?= html_escape($slug); ?>" <?= $slug === 'warje' ? 'selected' : ''; ?>><?= html_escape($w['label']); ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="okf">
        <span class="mi" aria-hidden="true">notes</span>
        <label for="wo_complaint">Customer remark</label>
        <textarea class="form-control" name="complaint" id="wo_complaint" rows="2" maxlength="3000" placeholder="e.g. Brake noise, AC not cooling, general service"><?= $booking ? html_escape((string) $booking['remarks']) : ''; ?></textarea>
    </div>
    <div class="okf">
        <span class="mi" aria-hidden="true">speed</span>
        <label for="wo_odo">Odometer in KMs<?= $est_mode ? '' : ' *'; ?></label>
        <input class="form-control" type="number" name="odometer_km" id="wo_odo" min="0" max="2000000" inputmode="numeric" <?= $est_mode ? '' : 'required'; ?> placeholder="e.g. 42150">
    </div>
    <div class="mb-3">
        <?php $this->load->view('admin/work_orders/_fuel_gauge', array('value' => NULL, 'id' => 'wo_fuel')); ?>
    </div>
    <?php if (!$est_mode): ?>
    <div class="okf">
        <span class="mi" aria-hidden="true">event</span>
        <label for="wo_eta">Expected delivery (optional) <a href="#" class="small fw-normal ms-1" onclick="var i=this.closest('.ok-fld,.okf').querySelector('input');i.value='';i.dispatchEvent(new Event('change',{bubbles:true}));return false;">Clear</a></label>
        <input class="form-control" type="datetime-local" name="expected_delivery_at" id="wo_eta" value="">
    </div>
    <?php endif; ?>

    <div class="ok-submit-bar">
        <button class="btn btn-primary ok-submit" data-busy-text="<?= $est_mode ? 'Creating estimate…' : 'Creating work order…'; ?>"><?= $est_mode ? 'Create estimate' : 'Create work order'; ?></button>
    </div>
<?= form_close(); ?>
</div>
<div class="col-lg-4">
    <div class="ymo-card">
        <h6 class="mb-1">How this works</h6>
        <?php if ($est_mode): ?>
        <ul class="small ymo-muted mb-0 ps-3">
            <li>The estimate gets the next ES number and opens as Pending.</li>
            <li>Add services and spare parts, then share the estimate link with the customer.</li>
            <li>If the car has an open work order, the estimate is linked to it; approved items are copied there.</li>
            <li>No open work order? "Approve with convert" opens one.</li>
        </ul>
        <?php else: ?>
        <ul class="small ymo-muted mb-0 ps-3">
            <li>The work order gets the next RO number and opens as a Draft.</li>
            <li>Add services and spare parts from Items on the next screen.</li>
            <li>Existing customers are matched by mobile; new ones get an account, like bookings.</li>
            <li>A work order from a booking moves the booking along: In progress when work starts, Completed when delivered.</li>
        </ul>
        <?php endif; ?>
    </div>
</div>
</div>

<?php if (!$booking): ?>
<script>
var EST_MODE = <?= $est_mode ? 'true' : 'false'; ?>;
(function () {
    var mobile = document.getElementById('wo_mobile'), nameIn = document.getElementById('wo_name'), emailIn = document.getElementById('wo_email');
    var addrIn = document.getElementById('wo_address');
    var pick = document.getElementById('wo_vehicle_pick'), sel = document.getElementById('wo_vehicle_id'), newCar = document.getElementById('wo_vehicle_new');
    var note = document.getElementById('wo_note'), lookupUrl = <?= json_encode(admin_url('bookings/lookup')); ?>, last = '';
    var fuelType = document.getElementById('wo_fuel_type'), trans = document.getElementById('wo_transmission');
    var newPlateIn = document.getElementById('wo_vehicle_number');
    function toggleCar() { newCar.hidden = !pick.hidden && sel.value !== '0'; }
    sel.addEventListener('change', toggleCar);

    // Values this page filled in by itself. When the mobile or car number changes they are
    // cleared, so nothing from the previous customer or car is left behind. Anything the
    // advisor typed or changed by hand is kept.
    var auto = [];
    function autofill(el, v) {
        if (!el) { return; }
        el.value = v == null ? '' : String(v);
        auto.push({ el: el, v: el.value });
    }
    function clearAuto() {
        auto.forEach(function (a) { if (a.el.value === a.v) { a.el.value = ''; } });
        auto = [];
    }
    function resetCustomer() {
        clearAuto();
        last = '';
        sel.innerHTML = '<option value="0">+ Add another car</option>';
        pick.hidden = true;
        note.innerHTML = '';
        toggleCar();
    }

    var lookSeq = 0, lookTimer = null;
    function lookup(force) {
        var m = mobile.value.replace(/\D/g, '');
        if (m.length !== 10 || (m === last && !force)) { return Promise.resolve(); }
        last = m;
        var my = ++lookSeq;
        note.innerHTML = '<span class="ymo-muted">Checking ' + m + '…</span>';
        return fetch(lookupUrl + '?mobile=' + m, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
            if (my !== lookSeq || mobile.value.replace(/\D/g, '') !== m) { return; } // number changed meanwhile
            sel.innerHTML = '';
            if (d.found) {
                if (!nameIn.value) { autofill(nameIn, d.name || ''); }
                if (!emailIn.value) { autofill(emailIn, d.email || ''); }
                if (addrIn && !addrIn.value) { autofill(addrIn, d.address || ''); }
                (d.vehicles || []).forEach(function (v) { var o = document.createElement('option'); o.value = v.id; o.textContent = v.label; sel.appendChild(o); });
                note.innerHTML = '<span class="badge bg-success">Existing customer</span> <span class="ymo-muted">' + (d.vehicles || []).length + ' car(s) on file.</span>';
            } else {
                note.innerHTML = '<span class="badge bg-info text-dark">New customer</span> <span class="ymo-muted">An account is created with this mobile.</span>';
            }
            var add = document.createElement('option'); add.value = '0'; add.textContent = '+ Add another car'; sel.appendChild(add);
            pick.hidden = !(d.found && (d.vehicles || []).length);
            toggleCar();
        }).catch(function () { if (my === lookSeq) { last = ''; note.innerHTML = '<span class="text-danger small">Could not check this mobile. Check the connection.</span>'; } });
    }
    mobile.addEventListener('input', function () {
        var m = mobile.value.replace(/\D/g, '');
        if (last !== '' && m !== last) { lookSeq++; resetCustomer(); }   // any edit drops the old customer at once
        clearTimeout(lookTimer);
        if (m.length === 10) { lookTimer = setTimeout(function () { lookup(); }, 150); }
    });
    mobile.addEventListener('blur', function () { lookup(); });

    // ---- Find by car number (full or last digits) ----
    var carQ = document.getElementById('wo_car_q'), carRes = document.getElementById('wo_car_results'), carHint = document.getElementById('wo_car_hint');
    var newPlate = document.getElementById('wo_vehicle_number'), searchUrl = <?= json_encode(admin_url('job-cards/vehicle-search')); ?>;
    var timer = null, seq = 0;
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    var picked = null;
    function dropPickedCar() {
        if (!picked) { return; }
        picked = null;
        mobile.value = '';
        resetCustomer();
        carHint.textContent = '';
    }
    function pickCar(r) {
        carRes.innerHTML = '';
        resetCustomer();
        carQ.value = r.plate;
        mobile.value = r.mobile;
        nameIn.value = '';
        emailIn.value = '';
        autofill(nameIn, r.name || '');
        picked = r.plate;
        lookup(true).then(function () {
            sel.value = String(r.vehicle_id);
            toggleCar();
            if (r.fuel_type && fuelType) { autofill(fuelType, r.fuel_type); }
            if (r.transmission && trans) { autofill(trans, r.transmission); }
            carHint.innerHTML = '<span class="badge bg-success">' + esc(r.plate) + '</span> ' + esc(r.car) + ' · ' + esc(r.name) + '. Fill in the check-in below.';
            var odo = document.querySelector('[name=odometer_km]');
            if (odo) { odo.focus(); }
        });
    }
    function render(q, list) {
        carRes.innerHTML = '';
        list.forEach(function (r) {
            var openLink = r.open_wo && !EST_MODE;
            var row = document.createElement(openLink ? 'a' : 'button');
            row.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2';
            var right = '';
            if (openLink) {
                row.href = r.open_wo.url;
                right = '<span class="badge bg-warning text-dark">Open ' + esc(r.open_wo.ro) + '</span>';
            } else {
                row.type = 'button';
                row.addEventListener('click', function () { pickCar(r); });
                if (r.open_wo) { right = '<span class="badge bg-warning text-dark">Links to ' + esc(r.open_wo.ro) + '</span>'; }
                else if (r.booking && !EST_MODE) { right = '<span class="badge bg-info text-dark">Booking ' + esc(r.booking.ref) + '</span>'; }
            }
            row.innerHTML = '<span><strong class="font-monospace">' + esc(r.plate) + '</strong> · ' + esc(r.car)
                + '<br><span class="small ymo-muted">' + esc(r.name) + ' · ' + esc(r.mobile) + '</span></span>' + right;
            carRes.appendChild(row);
            if (r.booking && !r.open_wo && !EST_MODE) {
                var b = document.createElement('a');
                b.className = 'list-group-item list-group-item-action small text-primary';
                b.href = r.booking.url;
                b.innerHTML = '<span class="mi mi-sm mi-leading">event_note</span>Start from booking ' + esc(r.booking.ref) + ' (package added automatically)';
                carRes.appendChild(b);
            }
        });
        if (!list.length) {
            var looksFull = /^[A-Z]{2}\d{1,2}[A-Z]{0,3}\d{3,4}$/.test(q) || /^\d{2}BH\d{4}[A-Z]{1,2}$/.test(q);
            carHint.innerHTML = looksFull
                ? '<span class="badge bg-info text-dark">New car</span> No car with ' + esc(q) + ' yet. Its number is filled in below; add the customer and model.'
                : 'No car found for ' + esc(q) + '. Try more of the number, or add the customer and car below.';
            if (looksFull && newPlate && !newPlate.value) { autofill(newPlate, q); }
        } else {
            carHint.textContent = list.length === 1 ? 'Tap the car to use it.' : list.length + ' cars match. Tap the right one.';
        }
    }
    carQ.addEventListener('input', function () {
        clearTimeout(timer);
        var q = carQ.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
        if (picked !== null && q !== picked.replace(/[^A-Z0-9]/g, '')) { dropPickedCar(); }   // car number changed: old car's details go
        if (newPlate && newPlate.value && newPlate.value !== q) {
            auto = auto.filter(function (a) { if (a.el === newPlate && newPlate.value === a.v) { newPlate.value = ''; return false; } return true; });
        }
        seq++;
        if (q.length < 3) { carRes.innerHTML = ''; carHint.textContent = ''; return; }
        timer = setTimeout(function () {
            var my = ++seq;
            fetch(searchUrl + '?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (my === seq) { render(d.q || q, d.results || []); } })
                .catch(function () {});
        }, 250);
    });
    carQ.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            var first = carRes.querySelector('.list-group-item');
            if (first) { first.click(); }
        }
    });
})();
</script>
<?php endif; ?>
