"""Mockups: the DTF label printed inside the back neck of a tee (procedural jersey + rib collar)."""
import sys
import numpy as np
from PIL import Image, ImageFilter, ImageDraw

LABEL, OUT, R, G, B = sys.argv[1], sys.argv[2], *map(int, sys.argv[3:6])
W, H = 1800, 1200
rng = np.random.default_rng(3)
y = np.arange(H)[:, None].astype(np.float32)
x = np.arange(W)[None, :].astype(np.float32)

# collar: an arc across the top; rib band between two curves
cx, cy, rad = W / 2, -1650.0, 2050.0
dist = np.sqrt((x - cx) ** 2 + (y - cy) ** 2)
band_in, band_out = rad, rad + 190
in_band = (dist >= band_in) & (dist <= band_out)
ang = np.arctan2(x - cx, y - cy)

# jersey knit: columns of small V loops
col, rowh = 9.0, 11.0
u = (x % col) / col
v = ((y + (x // col % 2) * 0) % rowh) / rowh
vshape = 1 - np.abs((u - 0.5) * 2 - (v - 0.5) * 0.9)
jersey = 0.86 + 0.16 * np.clip(vshape, 0, 1) - 0.06 * (np.abs(u - 0.5) > 0.44)
# rib: ridges along the radius direction
ribs = 0.80 + 0.26 * (0.5 + 0.5 * np.cos(ang * 2050 * 2 * np.pi / 28))
seam = (np.abs(dist - band_out) < 6) | (np.abs(dist - band_in) < 4)
tex = np.where(in_band, ribs, jersey)
tex = np.where(seam, tex * 0.78, tex)
noise = rng.standard_normal((H, W)).astype(np.float32)
noise = np.asarray(Image.fromarray(((noise + 3) * 40).clip(0, 255).astype(np.uint8)).filter(ImageFilter.GaussianBlur(1.2))).astype(np.float32) / 255 - 0.47
tex = tex + 0.05 * noise
# soft light from top left, shadow under the collar
light = 1.06 - 0.18 * ((x / W) * 0.4 + (y / H) * 0.6)
under = np.clip((dist - band_out) / 120, 0, 1)
light = light * np.where(dist > band_out, 0.82 + 0.18 * under, 1.0)
base = np.array((R, G, B), np.float32)
fab = np.clip(base * (tex * light)[..., None], 0, 255)
fabric = Image.fromarray(fab.astype(np.uint8), 'RGB').filter(ImageFilter.GaussianBlur(0.6))

# label: about 76 mm wide; place it centred under the collar, a little rotated
lab = Image.open(LABEL).convert('RGBA')
lw = 980
lab = lab.resize((lw, int(lab.height * lw / lab.width)), Image.LANCZOS).rotate(-1.5, resample=Image.BICUBIC, expand=True)
lx, ly = (W - lab.width) // 2, 650
# printed into the fabric: the knit shows through a little
patch = np.asarray(fabric.crop((lx, ly, lx + lab.width, ly + lab.height))).astype(np.float32)
pat_tex = (patch / np.maximum(patch.mean(axis=(0, 1)), 1)).clip(0.7, 1.3)
la = np.asarray(lab).astype(np.float32)
rgb = la[:, :, :3] * (0.86 + 0.14 * pat_tex)
light_patch = light[ly:ly + lab.height, lx:lx + lab.width][..., None]
rgb = np.clip(rgb * (0.9 + 0.1 * light_patch), 0, 255)
lab2 = Image.fromarray(np.dstack([rgb, la[:, :, 3]]).astype(np.uint8), 'RGBA')
out = fabric.convert('RGBA'); out.alpha_composite(lab2, (lx, ly))
# vignette
vig = Image.new('L', (W, H), 0); ImageDraw.Draw(vig).ellipse((-300, -200, W + 300, H + 300), fill=255)
vig = vig.filter(ImageFilter.GaussianBlur(220))
dark = Image.new('RGBA', (W, H), (0, 0, 0, 255))
out = Image.composite(out, Image.blend(out, dark, 0.35), vig)
out.convert('RGB').save(OUT, quality=90)
print(OUT)
