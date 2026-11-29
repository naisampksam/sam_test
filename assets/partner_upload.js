// Partner portal: pictures go to the server as soon as they are picked, made smaller on the phone first
// (like the staff app's order form), so Save / Send order is instant. A photo becomes a WebP (JPEG on old
// Safari) no bigger than it needs to be — a 6 MB camera photo is a few hundred KB, looking the same on screen.
// PDFs (courier labels) go as they are.
//
// <input type="file" data-up="URL of partner/upload_temp.php" data-up-kind="photo|label" data-up-name="tmp_photo[]"
//        data-up-list="#id of the box for the tiles" data-up-max="8">
(function () {
  var pending = 0;
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text) e.textContent = text; return e; }

  // Smaller picture, same look: longest side at most maxSide, WebP 0.86 (transparency kept), JPEG 0.88 if WebP can't be written.
  function shrink(file, maxSide, quality) {
    return new Promise(function (resolve) {
      if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return resolve(file);
      var img = new Image(), url = URL.createObjectURL(file);
      img.onload = function () {
        var w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, maxSide / Math.max(w, h));
        var c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k));
        var x = c.getContext('2d');
        x.imageSmoothingQuality = 'high';
        x.drawImage(img, 0, 0, c.width, c.height); // the browser already turns the photo the right way up
        URL.revokeObjectURL(url);
        c.toBlob(function (b) {
          var done = function (blob, type, ext) {
            if (!blob || blob.size >= file.size && k === 1) return resolve(file); // already small: keep the original
            resolve(new File([blob], file.name.replace(/\.\w+$/, '') + ext, { type: type, lastModified: Date.now() }));
          };
          if (b && b.type === 'image/webp') return done(b, 'image/webp', '.webp');
          // older Safari: no WebP — JPEG on white (no transparency there)
          x.globalCompositeOperation = 'destination-over'; x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
          c.toBlob(function (j) { done(j, 'image/jpeg', '.jpg'); }, 'image/jpeg', 0.88);
        }, 'image/webp', quality || 0.86);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }
  window.ptShrink = shrink;

  function post(url, data, onProgress) {
    return new Promise(function (resolve, reject) {
      var xhr = new XMLHttpRequest();
      data.append('csrf', window.CSRF || (document.querySelector('input[name=csrf]') || {}).value || '');
      xhr.open('POST', url);
      xhr.onload = function () {
        var r = null; try { r = JSON.parse(xhr.responseText); } catch (e) { /* not JSON */ }
        if (xhr.status === 200 && r && !r.error) resolve(r); else reject((r && r.error) || 'Upload failed');
      };
      xhr.onerror = function () { reject('No internet connection'); };
      if (onProgress) xhr.upload.onprogress = function (ev) { if (ev.lengthComputable) onProgress(ev.loaded / ev.total); };
      xhr.send(data);
    });
  }

  function start(inp, file) {
    var list = document.querySelector(inp.dataset.upList), kind = inp.dataset.upKind || 'photo', url = inp.dataset.up;
    var max = +inp.dataset.upMax || 8;
    if (list.querySelectorAll('.pt-up').length >= max) return;
    var tile = el('div', 'pt-up busy'), pdf = file.type === 'application/pdf';
    var pic = pdf ? el('span', 'pt-up-pdf', 'PDF') : el('img');
    if (!pdf) { pic.src = URL.createObjectURL(file); pic.alt = ''; }
    var bar = el('i', 'pt-up-bar'), msg = el('small', 'pt-up-msg', pdf ? file.name : ''), x = el('button', 'pt-up-x', '✕');
    x.type = 'button'; x.setAttribute('aria-label', 'Remove');
    tile.appendChild(pic); tile.appendChild(bar); tile.appendChild(msg); tile.appendChild(x);
    list.appendChild(tile); list.hidden = false;
    var gone = false, id = 0;
    function send() {
      tile.className = 'pt-up busy'; bar.style.width = '4%'; if (!pdf) msg.textContent = '';
      pending++;
      (pdf ? Promise.resolve(file) : shrink(file, kind === 'label' ? 2000 : 1200, kind === 'label' ? 0.92 : 0.86)).then(function (small) {
        if (gone) { pending--; return; }
        var d = new FormData(); d.append('file', small, small.name); d.append('kind', kind);
        return post(url, d, function (p) { bar.style.width = Math.max(4, Math.round(p * 100)) + '%'; }).then(function (r) {
          pending--; id = r.id;
          if (gone) { var dd = new FormData(); dd.append('delete', id); post(url, dd).catch(function () {}); return; }
          tile.className = 'pt-up done';
          var h = el('input'); h.type = 'hidden'; h.name = inp.dataset.upName; h.value = id; tile.appendChild(h);
          inp.dispatchEvent(new CustomEvent('pt-uploaded', { bubbles: true }));
        }, function (err) { pending--; if (gone) return; tile.className = 'pt-up failed'; msg.textContent = err + ' — tap to try again'; });
      });
    }
    msg.addEventListener('click', function () { if (tile.classList.contains('failed')) send(); });
    x.addEventListener('click', function () {
      gone = true;
      if (id) { var dd = new FormData(); dd.append('delete', id); post(url, dd).catch(function () {}); }
      tile.remove(); list.hidden = !list.querySelector('.pt-up');
      inp.dispatchEvent(new CustomEvent('pt-uploaded', { bubbles: true }));
    });
    send();
  }

  document.addEventListener('change', function (e) {
    var inp = e.target;
    if (!inp.matches || !inp.matches('input[type=file][data-up]') || !inp.files.length || !window.FormData) return;
    [].forEach.call(inp.files, function (f) { start(inp, f); });
    inp.value = ''; // already on its way — not sent again with the form
  });

  // Saving waits (a moment) for pictures still on their way, then goes.
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.querySelector('input[type=file][data-up]')) return;
    if (pending > 0) {
      e.preventDefault(); e.stopImmediatePropagation();
      var btn = e.submitter || f.querySelector('button.filled, button:not([type=button])');
      if (btn) { btn.disabled = true; btn.dataset.label = btn.dataset.label || btn.textContent; btn.textContent = 'Finishing upload…'; }
      (function wait() {
        if (pending > 0) return setTimeout(wait, 150);
        if (btn) { btn.disabled = false; btn.textContent = btn.dataset.label; }
        if (f.requestSubmit) f.requestSubmit(btn && btn.form === f ? btn : undefined); else f.submit();
      })();
      return;
    }
    var bad = f.querySelectorAll('.pt-up.failed').length;
    if (bad && !window.confirm(bad + ' picture(s) did not upload. Save without them? (Cancel to try them again.)')) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
})();
