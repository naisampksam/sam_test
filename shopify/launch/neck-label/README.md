# HAIKUFIT neck label (DTF)

A printed neck label that looks like a woven, stitched label. It is printed by DTF
straight onto the tee, inside the back neck, just below the collar seam. There is no
separate size tab.

## Files

| File | Use |
|---|---|
| `print/haikufit-neck-label-ecru.png` | **Main.** Ecru label, red 俳句 seal, black HAIKUFIT, "MADE IN KERALA". Works on light and dark tees. |
| `print/haikufit-neck-label-black.png` | Charcoal label for black tees, "MADE IN KERALA". |
| `print/haikufit-neck-label-ecru-india.png`, `...-black-india.png` | Same, with "MADE IN INDIA". |
| `mockups/*.jpg` | How each label looks inside the neck of a beige and a black tee. |

## Print spec for the DTF printer

- Size: **76 × 30 mm** (print at 100%; do not scale).
- 600 dpi, sRGB PNG, transparent outside the label (rounded corners included).
- The woven look, stitches and folded edge are part of the artwork: print the full image, white underbase under the whole label.
- Stitching: a fine running stitch, about 1.2 mm stitches with 0.4 mm gaps and 0.23 mm thread, drawn as twisted thread sinking into needle holes.
- Colours: seal red #C8241E, wordmark #1A1818 (black label: #E8E0D0), "Made in" red #961C18 (black label: #D63A30).
- Smallest detail: "MADE IN KERALA" letters are 2.3 mm tall; the seal's inner border is about 0.4 mm.
- Placement: centred on the back, top edge about 10–12 mm below the collar seam.

## Rebuild

```
python3 make_label.py ../../theme/assets/logo.png fonts/Oswald-Medium.ttf print
python3 mockup.py print/haikufit-neck-label-ecru.png mockups/mockup-ecru-on-beige.jpg 226 214 194
```
The logo comes from the theme (`theme/assets/logo.png`), so the label always matches the brand.
Oswald is under the SIL Open Font License.
