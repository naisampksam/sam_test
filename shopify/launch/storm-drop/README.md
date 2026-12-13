# The Storm Drop 嵐

Four oversized tees: Nobori-Ryū 昇り龍, Peace in War 勇気, Seiryū 青龍 and Fukutsu 不屈.
Launch: Friday 26 December, 7 PM IST (change it in `designs.json` → `drop.launch`, the countdown bar in
`theme/sections/header-group.json`, and the "Drops …" label in `theme/templates/page.storm-drop.json`).

## Put it on the store

1. Install the theme zip (`../../haikufit-theme.zip`, with your store settings merged in).
2. Pages → Add page: title "The Storm Drop", handle `storm-drop`, template `page.storm-drop`.
3. Collections → Create collection: "Storm Drop 嵐", handle `storm-drop`, automated, condition
   *Product tag is equal to* `storm-drop`. (The homepage tile links to it.)
4. Products → Import → `../../products-storm-drop.csv`. Everything imports as a draft. Set stock per size.
5. At launch, set each product to Active. Its section on the drop page switches from "Drops 26 December"
   to its Shop button by itself.

## Before printing

- **Seiryū 青龍:** the three outlined kanji down the front side are not a real word. Fix them (suggested:
  青龍 written vertically, same outline style), get new flats, and re-render this design's images.
- **Fukutsu 不屈:** part of the vertical side text is unreadable ("…者のために作ら…"). Confirm the full text.
- **Peace in War:** the flats in the design file are only 640 px wide; send larger flats for sharper listing images.
- All four: have the Japanese checked by a native speaker on the final print files.
- The photos marked lifestyle are the designer's AI concept images. Replace them with real photos when you shoot.

## Add the next designs

1. Cut out the front and back flats (transparent PNG) into `src/<key>/`, plus any photos.
2. Add the design to `designs.json` (copy an existing entry: name, kanji, meaning, story, haiku, price,
   detail crops as `[x, y, width, height]` in the source image's pixels).
3. `python3 make_boards.py && node shoot.mjs` → images in `out/`. Copy `out/listing/<key>/` to
   `../../product-images/etsy/<key>/`, and `out/web/*` to `../../theme/assets/` (the theme names start `drop-storm-`).
4. `python3 ../../tools/build_storm_drop_csv.py` rebuilds the import with every design.
5. Add a section for it to `theme/templates/page.storm-drop.json` (copy one of the four).
