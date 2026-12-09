---
name: ig-reel
description: Make a tutorial or promo video of a section of the Looma app (partner portal, orders app, bank check …) from REAL screens of the local test copy — an Instagram reel (1080×1920) or a computer / YouTube tutorial (1920×1080) — with step captions, a voice-over script in English and Malayalam, and subtitles (.srt). Use when asked for an “ig reel”, “reel”, “tutorial video”, “how-to video” or “demo video” of the app.
---

# /ig-reel — tutorial / reel video from real app screens

Output: an MP4 (no music — the user adds audio in Instagram / their editor), a voice-over script (English + Malayalam,
timed per scene, `.md`) and subtitles (`.srt` per language). Everything is made in the scratchpad, never in the repo,
and sent with SendUserFile. Never use real customer / bank data in a video: always make demo data.

## 0. Ask first (one AskUserQuestion, options)
- Which section (partner portal, orders app, …) and who it is for (new partners, staff, customers).
- Shape: **Landscape 16:9** (computer screens — YouTube / WhatsApp / TV) or **Reel 9:16** (phone screens — Instagram), or both.
- Length: about 1 minute (quick tour) or 2–3 minutes (every step).

## 1. Test app running (see tests/e2e/README.md)
```sh
service mariadb start
LOOMA_GDRIVE_TEST=http://127.0.0.1:8090 LOOMA_PUSH_TEST=http://127.0.0.1:8096 LOOMA_SHOP_IMG_TEST=http://127.0.0.1:8097 \
  nohup php -d upload_max_filesize=20M -d post_max_size=80M -S 127.0.0.1:8080 tests/e2e/router.php >/dev/null 2>&1 &
export PWPATH=$(node -e "console.log(require.resolve('playwright'))")
```
Tools: Playwright (preinstalled), ImageMagick `convert`/`montage`, `ffmpeg`, Inter fonts in /usr/share/fonts/opentype/inter
(the app's own font). No Malayalam font is installed, so on-screen captions are English; Malayalam goes in the
voice-over script and the .srt.

## 2. Demo data that looks real (the test data does not)
- A demo partner, e.g. “Urban Threads” (code DEMO01, login `demo` / `demo12345`, wallet partner): insert into
  `customers`, `partners`, `partner_users` (password_hash from `php -r 'echo password_hash(...)'`).
- Products made the real way — in the Design Studio with artwork (ImageMagick text/shape PNGs on transparent
  background): `partner/designs.php?new=1` → select T-shirt → colour → `[data-studio] [data-file]` setInputFiles →
  wait `ptStudio.layers() === 1` → preset button (click with `el.click()`, the canvas covers it) → name → save.
- A wallet credit (`partner_ledger` kind payment, status ok), 2–3 orders sent through `partner/order.php?new=1`,
  accepted as admin in `partner_orders.php`, one marked shipped with courier + tracking (SQL on `orders`).
- Make sure Settings hold the REAL UPI IDs (partner_upi_gst / _nogst) — tests change them.

## 3. Capture the screens
`scripts/example-capture-partner.js` is a full working example (one screenshot per step, scrolled to the right part).
- Landscape: `viewport 1440×900, deviceScaleFactor 2`. Reel: `devices['iPhone 13']`.
- Wait ~500 ms before each shot; scroll with `window.scrollTo(el.top - offset)` so the sticky bar doesn't cover it.
- Check them all in one contact sheet before building: `montage s*.png -tile 4x4 -geometry 480x300+6+6 sheet.png`, Read it.

## 4. Build the video
Write a scenes JSON (see `scripts/example-scenes-partner-landscape.json`; `SHOTS` = the screenshot folder):
```json
{"brand": "LOOMA APPARELS · PARTNER APP", "size": "1920x1080", "url": "partners.loomaapparels.com",
 "scenes": [{"kind": "title", "logo": "assets/icons/icon-512.png", "title": "…", "sub": "…", "chip": "…", "secs": 3.4},
            {"shot": "SHOTS/s01_login.png", "step": "STEP 1", "title": "Log in", "sub": "…", "secs": 3.4}]}
```
```sh
python3 -I .claude/skills/ig-reel/scripts/build.py scenes.json OUT --frames-only   # frames first: check them (montage + Read)
python3 -I .claude/skills/ig-reel/scripts/build.py scenes.json OUT                 # then OUT/video.mp4
```
- Landscape: caption panel left, the screen in a browser window (address bar = `url`) right.
  Portrait (`"size": "1080x1920"`): caption on top, phone screen with rounded corners below.
- Each scene: gentle push-in, 0.45 s crossfade. ~3.2–4.2 s per scene; title card first and last (call to action).
- Check: `ffprobe` duration ≈ sum of `secs`; pull 4–5 frames with `ffmpeg -ss T -frames:v 1` and look at them.

## 5. Voice-over + subtitles
One short spoken line per scene (English, and natural spoken Malayalam with the button names in English as on screen),
timed from the scene start / end → `tutorial-voiceover.md` and `tutorial-en.srt`, `tutorial-ml.srt`.
Check button names against the code (grep) before writing them.

## 6. Hand over
SendUserFile: the MP4, the voice-over .md, the .srt files. Say: length, size, what each scene shows, that there is no
music (add it in Instagram / the editor), and anything odd noticed on the screens while making it.
