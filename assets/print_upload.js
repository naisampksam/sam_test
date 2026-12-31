// Create product, step 3: print files go from this phone / computer straight to Looma's Google Drive. The app asks
// for a one-time upload address (partner/print_upload.php), then sends the file to Google with a progress bar.
// Texts made in the designer are uploaded by themselves on Save, as print-ready high-resolution PNGs.
(function () {
  var box = document.getElementById('pdPrintFile'); if (!box) return;
  var form = box.closest('form'), q = function (s) { return box.querySelector(s); };
  var input = q('[data-pf-file]'), prog = q('[data-pf-prog]'), bar = q('[data-pf-bar]'), msg = q('[data-pf-msg]'), done = q('[data-pf-done]'), err = q('[data-pf-err]');
  var busy = false, textSigDone = null;
  var S = function () { return window.ptStudio; };
  function mb(n) { return (n / 1048576).toFixed(n < 10485760 ? 1 : 0) + ' MB'; }
  function showErr(t) { err.textContent = t; err.hidden = false; }
  // one file → Looma's Drive, with the progress bar; resolves with the Drive file id
  function upload(file, name, label) {
    return new Promise(function (resolve, reject) {
      prog.hidden = false; bar.style.width = '0%'; msg.textContent = label + ' — starting…';
      var fd = new FormData(); fd.append('csrf', form.querySelector('[name=csrf]').value); fd.append('name', name); fd.append('size', file.size); fd.append('type', file.type || '');
      fetch(box.dataset.up, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j.url) return reject(new Error(j.error || 'Could not start the upload.'));
        var x = new XMLHttpRequest();
        x.open('PUT', j.url);
        x.setRequestHeader('Content-Type', file.type || 'application/octet-stream');
        x.setRequestHeader('Content-Range', 'bytes 0-' + (file.size - 1) + '/' + file.size);
        x.upload.onprogress = function (e) {
          if (!e.lengthComputable) return;
          var p = Math.round(e.loaded / e.total * 100); bar.style.width = p + '%';
          msg.textContent = label + ' — ' + p + '% · ' + mb(e.loaded) + ' of ' + mb(e.total) + ' · keep this page open';
        };
        x.onload = function () {
          var r = {}; try { r = JSON.parse(x.responseText); } catch (e) {}
          if ((x.status === 200 || x.status === 201) && r.id) { bar.style.width = '100%'; resolve(r.id); }
          else reject(new Error('The upload stopped (' + x.status + '). Try again, or paste a Google Drive link.'));
        };
        x.onerror = function () { reject(new Error('The upload stopped — check the internet and try again.')); };
        x.send(file);
      }, function () { reject(new Error('Could not start the upload — check the internet and try again.')); });
    });
  }
  // the partner's own print file
  input.addEventListener('change', function () {
    var f = input.files[0]; if (!f) return;
    err.hidden = true; done.hidden = true; q('[data-pf-pick]').hidden = true; busy = true;
    upload(f, f.name, 'Uploading ' + f.name).then(function (id) {
      busy = false; prog.hidden = true;
      q('[data-pf-id]').value = id; q('[data-pf-nm]').value = f.name; q('[data-pf-name]').textContent = f.name; done.hidden = false;
    }, function (e) { busy = false; prog.hidden = true; q('[data-pf-pick]').hidden = false; showErr(e.message); });
  });
  q('[data-pf-change]').addEventListener('click', function () { q('[data-pf-id]').value = ''; done.hidden = true; q('[data-pf-pick]').hidden = false; input.value = ''; input.click(); });
  // texts made in the designer: their print-ready PNGs, uploaded one after the other
  var textBox = document.createElement('div'); textBox.hidden = true; box.appendChild(textBox);
  function textCount() { return S() && S().state ? S().state.layers.filter(function (l) { return l.kind === 'text'; }).length : 0; }
  window.ptTextFiles = function () { return textCount() > 0 && textSigDone !== null && S().textSig() === textSigDone; };
  function uploadTexts() {
    return S().textFiles().then(function (files) {
      textBox.innerHTML = '';
      var chain = Promise.resolve();
      files.forEach(function (f, i) {
        chain = chain.then(function () {
          var file = new File([f.blob], f.name, { type: 'image/png' });
          return upload(file, f.name, 'Text ' + (i + 1) + ' of ' + files.length + ' (' + f.w + '×' + f.h + ' px)').then(function (id) {
            var h = document.createElement('input'); h.type = 'hidden'; h.name = 'text_file_ids[]'; h.value = id; textBox.appendChild(h);
          });
        });
      });
      return chain;
    });
  }
  // saving: wait for uploads; upload the texts first; the original design file (upload, Drive link or a text) is needed
  form.addEventListener('submit', function (e) {
    if (busy) { e.preventDefault(); e.stopImmediatePropagation(); showErr('Still uploading — wait a moment.'); return; }
    var upMode = form.querySelector('[name=mk_mode]:checked'); upMode = upMode && upMode.value === 'upload';
    if (!upMode && textCount() && S().textSig() !== textSigDone) {
      e.preventDefault(); e.stopImmediatePropagation(); err.hidden = true; busy = true;
      var btn = form.querySelector('.pt-actions .pt-btn.filled'); if (btn) btn.disabled = true;
      box.scrollIntoView({ behavior: 'smooth', block: 'center' });
      var sig = S().textSig();
      uploadTexts().then(function () {
        busy = false; prog.hidden = true; textSigDone = sig; if (btn) btn.disabled = false;
        if (form.requestSubmit) form.requestSubmit(btn || undefined); else btn.click();
      }, function () { // not sent to the Drive (e.g. not switched on): the product is still saved, Looma makes the file
        busy = false; prog.hidden = true; textSigDone = sig; if (btn) btn.disabled = false;
        if (form.requestSubmit) form.requestSubmit(btn || undefined); else btn.click();
      });
      return;
    }
    if (!q('[data-pf-id]').value && done.hidden && !q('[data-pf-link]').value.trim() && !(textCount() && !upMode)) {
      e.preventDefault(); e.stopImmediatePropagation(); showErr('Add your original design file: tap “⬆ Upload original design file”, or paste a Google Drive link.'); box.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }, true);
})();
