/*
 * Admin panel on phones: every list table (table.ymo-table with a header row) gets
 * data-label on each cell from its column header, so admin-mobile.css can show the
 * rows as stacked cards under 768px. Tables can opt out with data-am-keep.
 */
(function () {
    function label(table) {
        if (table.hasAttribute('data-am-keep') || table.classList.contains('am-cards')) { return; }
        var head = table.querySelector('thead tr');
        if (!head) { return; }
        var names = [];
        Array.prototype.forEach.call(head.children, function (th) {
            var span = parseInt(th.getAttribute('colspan') || '1', 10);
            var text = (th.textContent || '').replace(/\s+/g, ' ').trim();
            for (var i = 0; i < span; i++) { names.push(i === 0 ? text : ''); }
        });
        Array.prototype.forEach.call(table.querySelectorAll('tbody > tr'), function (tr) {
            var col = 0, titled = false;
            Array.prototype.forEach.call(tr.children, function (td) {
                if (!td.hasAttribute('data-label')) { td.setAttribute('data-label', names[col] || ''); }
                col += parseInt(td.getAttribute('colspan') || '1', 10);
                // A cell holding only a checkbox (row select) sits in the card's corner.
                var onlyBox = !(td.textContent || '').trim() && td.querySelector('input[type=checkbox]');
                if (onlyBox) { td.classList.add('am-sel'); return; }
                if (!titled && !td.hasAttribute('colspan')) { td.classList.add('am-title'); titled = true; return; }
                // Wrap the cell's content so it stays one block beside its label.
                if (td.childNodes.length && !td.hasAttribute('colspan') && !(td.firstElementChild && td.firstElementChild.classList.contains('am-val') && td.childNodes.length === 1)) {
                    var box = document.createElement('div');
                    box.className = 'am-val';
                    while (td.firstChild) { box.appendChild(td.firstChild); }
                    td.appendChild(box);
                }
            });
        });
        table.classList.add('am-cards');
    }
    function run() { document.querySelectorAll('table.ymo-table').forEach(label); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
})();

/*
 * Mobile number fields: a pasted number (+91 98765 43210, 098765-43210, "Mob: 9876543210")
 * is cleaned to its 10 digits before maxlength="10" can cut it short. Also cleaned on blur.
 */
(function () {
    var SEL = 'input[name="mobile"], input[name$="_mobile"], input[data-mobile]';
    function clean(v) {
        var d = String(v || '').replace(/\D+/g, '');
        if (d.length === 12 && d.indexOf('91') === 0) { d = d.slice(2); }
        else if (d.length === 11 && d.charAt(0) === '0') { d = d.slice(1); }
        else if (d.length > 10) { d = d.slice(-10); }
        return d;
    }
    function set(el, v) {
        el.value = v;
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }
    document.addEventListener('paste', function (e) {
        var el = e.target;
        if (!el || !el.matches || !el.matches(SEL)) { return; }
        var text = (e.clipboardData || window.clipboardData).getData('text');
        if (!/\d/.test(text)) { return; }
        e.preventDefault();
        set(el, clean(text));
    }, true);
    document.addEventListener('blur', function (e) {
        var el = e.target;
        if (!el || !el.matches || !el.matches(SEL) || el.value === '') { return; }
        var c = clean(el.value);
        if (c !== el.value && c.length === 10) { set(el, c); }
    }, true);
})();
