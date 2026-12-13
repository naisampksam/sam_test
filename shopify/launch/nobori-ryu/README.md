# Nobori-Ryū 昇り龍 · launch files

- `social/`: ready-to-post images. `ig-*` are Instagram feed posts (1080×1350), `story-*` are stories (1080×1920).
- `launch-kit.html`: the launch plan (timeline, fixes, copy, calendar, reels, photoshoot brief, ads, messages, targets).
- `boards.html` + `shoot.mjs`: the source of every image (social, listing, website). Change a date or a line in
  `boards.html`, then run `node shoot.mjs` (needs Playwright); images are written to `out/`.
- `src/`: the tee flats cut out of the design PDF, the two concept photos, and the logos.

Listing images are in `../../product-images/etsy/noboriryu/`, the product import is `../../products-nobori-ryu.csv`
(built by `../../tools/build_nobori_ryu_csv.py`), and the drop page is `theme/templates/page.nobori-ryu.json`.
