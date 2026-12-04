<?php defined('BASEPATH') OR exit('No direct script access allowed');
/* Buttons with data-share-pdf="<pdf url>" data-name="RO2247.pdf": on phones the PDF file itself goes to the
   share sheet (WhatsApp, Gmail, Drive…); elsewhere it opens the PDF to download / print. */ ?>
<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-share-pdf]'); if (!b) { return; }
    e.preventDefault();
    var url = b.getAttribute('data-share-pdf'), name = b.getAttribute('data-name') || 'document.pdf';
    var open = function () { window.open(url, '_blank'); };
    if (!navigator.canShare || !window.File) { open(); return; }
    var label = b.innerHTML; b.style.pointerEvents = 'none'; b.innerHTML = 'Preparing PDF…';
    fetch(url, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) { throw new Error('PDF ' + r.status); } return r.blob(); }).then(function (blob) {
        var file = new File([blob], name, { type: 'application/pdf' });
        if (!navigator.canShare({ files: [file] })) { open(); return; }
        return navigator.share({ files: [file], title: name }).catch(function () {});
    }).catch(open).then(function () { b.innerHTML = label; b.style.pointerEvents = ''; });
});
</script>
