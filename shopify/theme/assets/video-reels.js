/* HAIKUFIT · Shoppable reels: the reel in view plays, the rest pause; swipe or arrows for the next. */
(() => {
  const init = (root) => {
    if (root.dataset.reelsReady) return;
    root.dataset.reelsReady = '1';
    const track = root.querySelector('[data-reels-track]');
    const items = [...root.querySelectorAll('[data-reel]')];
    if (!track || !items.length) return;
    const prev = root.querySelector('[data-reels-prev]');
    const next = root.querySelector('[data-reels-next]');
    const autoadvance = root.dataset.autoadvance !== 'false';
    let active = -1;
    let sectionVisible = false;
    let soundOn = false;

    const video = (i) => items[i] && items[i].querySelector('[data-reel-video]');
    const goTo = (i) => {
      const n = (i + items.length) % items.length;
      track.scrollTo({ left: items[n].offsetLeft - parseFloat(getComputedStyle(track).paddingLeft || 0), behavior: 'smooth' });
    };

    const play = (i) => {
      items.forEach((it, k) => {
        const v = video(k);
        it.classList.toggle('is-active', k === i);
        if (!v) return;
        if (k === i && sectionVisible) {
          v.muted = !soundOn;
          v.loop = !(autoadvance && items.length > 1);
          const p = v.play(); if (p && p.catch) p.catch(() => { v.muted = true; v.play().catch(() => {}); });
        } else { v.pause(); }
      });
      if (prev) prev.disabled = i <= 0;
      if (next) next.disabled = false;
    };

    const setActive = (i) => {
      if (i === active) return;
      const v = video(i); if (v && active >= 0) v.currentTime = 0; // a reel you come back to starts over
      active = i; play(i);
    };

    // The reel that is most in view becomes the active one
    const pickActive = () => {
      const left = track.scrollLeft + parseFloat(getComputedStyle(track).paddingLeft || 0);
      let best = 0, bestD = Infinity;
      items.forEach((it, k) => { const d = Math.abs(it.offsetLeft - left); if (d < bestD) { bestD = d; best = k; } });
      setActive(best);
    };
    let t; track.addEventListener('scroll', () => { clearTimeout(t); t = setTimeout(pickActive, 80); }, { passive: true });

    // Only play while the section is on screen
    new IntersectionObserver(([e]) => {
      sectionVisible = e.isIntersecting && e.intersectionRatio > 0.35;
      if (active < 0) { active = 0; }
      play(active);
    }, { threshold: [0, 0.35, 0.6] }).observe(track);

    items.forEach((it, k) => {
      const v = video(k);
      if (!v) return;
      const bar = it.querySelector('[data-reel-progress]');
      v.addEventListener('timeupdate', () => { if (bar && v.duration) bar.style.width = (v.currentTime / v.duration * 100) + '%'; });
      v.addEventListener('ended', () => { if (k === active && autoadvance) { v.currentTime = 0; goTo(k + 1); } });
      // Tap the video: if it is the peeking one, bring it in; otherwise play / pause
      v.addEventListener('click', () => {
        if (k !== active) return goTo(k);
        if (v.paused) v.play().catch(() => {}); else v.pause();
      });
      const s = it.querySelector('[data-reel-sound]');
      if (s) s.addEventListener('click', () => {
        soundOn = !soundOn;
        root.querySelectorAll('[data-reel-sound]').forEach((b) => { b.setAttribute('aria-pressed', String(soundOn)); b.setAttribute('aria-label', soundOn ? 'Turn sound off' : 'Turn sound on'); });
        if (k !== active) goTo(k); else { v.muted = !soundOn; if (v.paused) v.play().catch(() => {}); }
      });
    });

    if (prev) prev.addEventListener('click', () => goTo(Math.max(0, active - 1)));
    if (next) next.addEventListener('click', () => goTo(active + 1));
    root.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowRight') { e.preventDefault(); goTo(active + 1); }
      if (e.key === 'ArrowLeft') { e.preventDefault(); goTo(Math.max(0, active - 1)); }
    });
    // Pause when the tab is hidden
    document.addEventListener('visibilitychange', () => { const v = video(active); if (v && document.hidden) v.pause(); else play(active); });
    items[0].classList.add('is-active');
  };
  const start = () => document.querySelectorAll('[data-reels]').forEach(init);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  document.addEventListener('shopify:section:load', start);
})();
