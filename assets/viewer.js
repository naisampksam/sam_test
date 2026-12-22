// Pictures open in a viewer on top of the page (payment screenshots, order photos, labels saved as pictures …)
// instead of a bare image tab with no way back: ✕ closes it, so do a tap outside, Esc and the phone's Back button.
// Tap the picture to zoom; “Open full size” opens it in a new tab. PDFs and other files open as before.
(function () {
  if (window.loomaViewer) return;
  var IMG = /\.(jpe?g|png|webp|gif|heic)$/i;
  function target(a) {
    if (!a || !a.href || a.hasAttribute('download') || a.hasAttribute('data-no-view')) return '';
    if (a.dataset.full) return a.dataset.full;
    var u = a.href, f = '';
    var m = u.match(/[?&]f=([^&#]+)/); if (m) { try { f = decodeURIComponent(m[1]); } catch (e) { f = m[1]; } }
    var path = (f || u.split(/[?#]/)[0]);
    if (!IMG.test(path)) return '';
    if (!/(image\.php|pimg\.php|\/uploads\/)/.test(u) && !IMG.test(u.split(/[?#]/)[0])) return '';
    return u;
  }
  var st = document.createElement('style');
  st.textContent = '.lv{position:fixed;inset:0;z-index:2147483000;background:rgba(10,12,16,.92);display:flex;align-items:center;justify-content:center;padding:56px 12px 60px;overscroll-behavior:contain}'
    + '.lv[hidden]{display:none}.lv img{max-width:100%;max-height:100%;object-fit:contain;border-radius:6px;background:#fff;cursor:zoom-in;touch-action:pinch-zoom}'
    + '.lv img.zoom{max-width:none;max-height:none;cursor:zoom-out}.lv.zoomed{overflow:auto;align-items:flex-start;justify-content:flex-start}'
    + '.lv-x{position:fixed;top:max(10px,env(safe-area-inset-top));right:12px;width:46px;height:46px;border-radius:50%;border:0;background:#fff;color:#111;font-size:22px;font-weight:700;line-height:1;cursor:pointer;box-shadow:0 2px 10px rgba(0,0,0,.35)}'
    + '.lv-back{position:fixed;top:max(10px,env(safe-area-inset-top));left:12px;height:46px;padding:0 16px;border-radius:23px;border:0;background:#fff;color:#111;font:600 15px/1 system-ui,sans-serif;cursor:pointer;box-shadow:0 2px 10px rgba(0,0,0,.35)}'
    + '.lv-open{position:fixed;bottom:max(14px,env(safe-area-inset-bottom));left:50%;transform:translateX(-50%);color:#fff;font:600 14px/1.2 system-ui,sans-serif;text-decoration:underline;background:rgba(0,0,0,.4);padding:8px 14px;border-radius:18px}';
  document.head.appendChild(st);
  var box = document.createElement('div');
  box.className = 'lv'; box.hidden = true; box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-label', 'Picture');
  box.innerHTML = '<button type="button" class="lv-back" data-lv-close>‹ Back</button><button type="button" class="lv-x" data-lv-close aria-label="Close">✕</button><img alt=""><a class="lv-open" target="_blank" rel="noopener">Open full size ↗</a>';
  var img = box.querySelector('img'), open = box.querySelector('.lv-open'), pushed = false, lastFocus = null;
  function show(src) {
    img.classList.remove('zoom'); box.classList.remove('zoomed');
    img.src = src; open.href = src; box.hidden = false; lastFocus = document.activeElement;
    document.documentElement.style.overflow = 'hidden';
    try { history.pushState({ looma_viewer: 1 }, ''); pushed = true; } catch (e) { pushed = false; }
    box.querySelector('.lv-x').focus();
  }
  function hide(fromHistory) {
    if (box.hidden) return;
    box.hidden = true; img.removeAttribute('src'); document.documentElement.style.overflow = '';
    if (pushed && !fromHistory) { pushed = false; history.back(); } else { pushed = false; }
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  function ready() { if (!box.parentNode) document.body.appendChild(box); }
  if (document.body) ready(); else document.addEventListener('DOMContentLoaded', ready);
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey) return;
    if (e.target.closest && e.target.closest('input, select, textarea, label')) return; // a tick box on a photo stays a tick box
    var a = e.target.closest && e.target.closest('a'); var src = target(a);
    if (!src) return;
    e.preventDefault(); e.stopPropagation(); ready(); show(src);
  }, true);
  box.addEventListener('click', function (e) {
    if (e.target === img) { img.classList.toggle('zoom'); box.classList.toggle('zoomed', img.classList.contains('zoom')); return; }
    if (e.target.closest('.lv-open')) return;
    hide(false);
  });
  window.addEventListener('popstate', function () { if (!box.hidden) hide(true); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) hide(false); });
  window.loomaViewer = { show: show, hide: function () { hide(false); } };
})();
