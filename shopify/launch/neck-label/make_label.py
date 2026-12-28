"""HAIKUFIT neck label: DTF print artwork that reads as a woven, stitched label.

Outputs (600 dpi, transparent outside the label):
  haikufit-neck-label-ecru.png   ecru label: red seal, black wordmark (for light and dark tees)
  haikufit-neck-label-black.png  charcoal label: red seal, ecru wordmark (for dark tees)
"""
import sys, random
import numpy as np
from PIL import Image, ImageDraw, ImageFont, ImageFilter

LOGO = sys.argv[1]
FONT = sys.argv[2]
OUT = sys.argv[3]

DPI = 600
MM = DPI / 25.4
W, H = int(round(76 * MM)), int(round(30 * MM))   # 76 x 30 mm
ROW = 5          # weft thread pitch in px (~0.21 mm)
rng = np.random.default_rng(7)
random.seed(7)


def smooth_noise(shape, sx, sy, seed):
    r = np.random.default_rng(seed)
    n = r.standard_normal(shape).astype(np.float32)
    im = Image.fromarray(((n - n.min()) / (n.max() - n.min()) * 255).astype(np.uint8))
    im = im.filter(ImageFilter.GaussianBlur(radius=1))
    # stretch horizontally so fibres run along the weft
    small = im.resize((max(1, shape[1] // sx), max(1, shape[0] // sy)), Image.BILINEAR)
    big = small.resize((shape[1], shape[0]), Image.BICUBIC)
    a = np.asarray(big).astype(np.float32) / 255.0
    return (a - a.mean()) / (a.std() + 1e-6)


def weave_shading():
    """Brightness multiplier for a fine woven (satin/twill) label."""
    y = np.arange(H)[:, None].astype(np.float32)
    x = np.arange(W)[None, :].astype(np.float32)
    # rounded weft threads: bright in the middle of each row, dark in the gaps
    phase = (y % ROW) / ROW
    thread = 0.5 - 0.5 * np.cos(2 * np.pi * phase)           # 0 at gap, 1 at centre
    shade = 0.86 + 0.20 * thread
    # warp interlacing: a staggered tie-down point every few px (twill line)
    row_i = (y // ROW).astype(int)
    tie = ((x.astype(int) + row_i * 3) % 9) < 2
    shade = shade - 0.07 * tie * thread
    # fibre noise: long along x, short along y
    shade = shade + 0.035 * smooth_noise((H, W), 9, 1, 1) + 0.02 * smooth_noise((H, W), 2, 2, 2)
    # slow tonal variation across the label
    shade = shade + 0.008 * smooth_noise((H, W), 120, 60, 3)
    return np.clip(shade, 0.6, 1.15)


def rows_quantize(mask):
    """Make ink edges follow the thread rows, like a woven label."""
    m = Image.fromarray((mask * 255).astype(np.uint8))
    small = m.resize((W, H // ROW), Image.BOX)
    stepped = small.resize((W, H), Image.NEAREST)
    a = np.asarray(stepped).astype(np.float32) / 255.0
    a = (a > 0.5).astype(np.float32)
    a = np.asarray(Image.fromarray((a * 255).astype(np.uint8)).filter(ImageFilter.GaussianBlur(0.8))).astype(np.float32) / 255
    return a


def label_shape():
    r = int(1.2 * MM)
    m = Image.new('L', (W, H), 0)
    ImageDraw.Draw(m).rounded_rectangle((0, 0, W - 1, H - 1), radius=r, fill=255)
    return np.asarray(m).astype(np.float32) / 255.0


def edge_fold(shape_mask):
    """Darker folded hem along the label edge."""
    inner = Image.fromarray((shape_mask * 255).astype(np.uint8)).filter(ImageFilter.MinFilter(1))
    d = inner.filter(ImageFilter.GaussianBlur(int(0.9 * MM)))
    a = np.asarray(d).astype(np.float32) / 255.0
    return 0.78 + 0.22 * np.clip((a - 0.5) * 2.2, 0, 1)


def load_logo_parts():
    lg = Image.open(LOGO).convert('RGBA')
    a = np.asarray(lg)
    alpha = a[:, :, 3].astype(np.float32) / 255
    red = (a[:, :, 0] > 150) & (a[:, :, 1] < 110) & (alpha > 0.5)
    cols = np.where(red.any(axis=0))[0]
    seal_r = cols.max() + 2
    seal = lg.crop((0, 0, seal_r, lg.height))
    word = lg.crop((seal_r + 10, 0, lg.width, lg.height))
    word = word.crop(word.getbbox())
    seal = seal.crop(seal.getbbox())
    return seal, word


def stitch_layer(color, inset, dash, gap, thick):
    """Stitches around the label with shadow, highlight and needle holes."""
    lay = Image.new('RGBA', (W, H), (0, 0, 0, 0))
    sh = Image.new('RGBA', (W, H), (0, 0, 0, 0))
    d = ImageDraw.Draw(lay); ds = ImageDraw.Draw(sh)
    x0, y0, x1, y1 = inset, inset, W - inset, H - inset
    path = []
    def run(ax, ay, bx, by):
        length = ((bx - ax) ** 2 + (by - ay) ** 2) ** 0.5
        ux, uy = (bx - ax) / length, (by - ay) / length
        t = gap / 2
        while t + dash <= length - gap / 2 + 1:
            j = random.uniform(-1.2, 1.2)
            dl = dash + random.uniform(-1.5, 1.5)
            sx, sy = ax + ux * t, ay + uy * t
            ex, ey = ax + ux * (t + dl), ay + uy * (t + dl)
            nx, ny = -uy * j, ux * j
            path.append(((sx + nx, sy + ny), (ex + nx, ey + ny)))
            t += dash + gap
    run(x0, y0, x1, y0); run(x1, y0, x1, y1); run(x1, y1, x0, y1); run(x0, y1, x0, y0)
    c = np.array(color, dtype=float)
    dark = tuple(int(v) for v in np.clip(c * 0.55, 0, 255))
    light = tuple(int(v) for v in np.clip(c * 1.22 + 10, 0, 255))
    for (a, b) in path:
        ds.line((a[0] + 2, a[1] + 2.5, b[0] + 2, b[1] + 2.5), fill=(0, 0, 0, 160), width=thick + 3)
        for p in (a, b):  # needle holes
            ds.ellipse((p[0] - 2.2, p[1] - 2.2, p[0] + 2.2, p[1] + 2.2), fill=(0, 0, 0, 150))
    sh = sh.filter(ImageFilter.GaussianBlur(1.6))
    for (a, b) in path:
        d.line((a, b), fill=tuple(int(v) for v in c) + (255,), width=thick)
        d.ellipse((a[0] - thick / 2, a[1] - thick / 2, a[0] + thick / 2, a[1] + thick / 2), fill=tuple(int(v) for v in c) + (255,))
        d.ellipse((b[0] - thick / 2, b[1] - thick / 2, b[0] + thick / 2, b[1] + thick / 2), fill=tuple(int(v) for v in c) + (255,))
    # twist highlight along each stitch
    hl = Image.new('RGBA', (W, H), (0, 0, 0, 0)); dh = ImageDraw.Draw(hl)
    for (a, b) in path:
        mx, my = (a[0] + b[0]) / 2, (a[1] + b[1]) / 2
        dh.line(((a[0] * .75 + mx * .25) - 0.8, (a[1] * .75 + my * .25) - 1.0, (b[0] * .75 + mx * .25) - 0.8, (b[1] * .75 + my * .25) - 1.0), fill=light + (170,), width=max(1, thick // 3))
    hl = hl.filter(ImageFilter.GaussianBlur(0.6))
    out = Image.alpha_composite(sh, lay)
    return Image.alpha_composite(out, hl)


def build(base, seal_tint, word_color, text_color, stitch_color, divider_color, name, text='MADE IN KERALA'):
    shape = label_shape()
    shade = weave_shading() * edge_fold(shape)
    img = np.ones((H, W, 3), np.float32) * np.array(base, np.float32)

    seal, word = load_logo_parts()
    # --- layout: seal on the left, divider, wordmark + MADE IN INDIA on the right
    pad = int(5.6 * MM)
    seal_h = int(H * 0.56)
    seal_w = int(seal.width * seal_h / seal.height)
    seal_s = seal.resize((seal_w, seal_h), Image.LANCZOS)
    sx, sy = pad + int(1.6 * MM), (H - seal_h) // 2
    div_x = sx + seal_w + int(4.2 * MM)

    right_l = div_x + int(4.2 * MM)
    right_r = W - pad - int(1.4 * MM)
    word_w = right_r - right_l
    word_h = int(word.height * word_w / word.width)
    word_s = word.resize((word_w, word_h), Image.LANCZOS)

    font = ImageFont.truetype(FONT, int(2.3 * MM))
    track = int(0.62 * MM)
    widths = [font.getbbox(ch)[2] - font.getbbox(ch)[0] if ch != ' ' else int(0.9 * MM) for ch in text]
    tw = sum(widths) + track * (len(text) - 1)
    asc = font.getbbox('M')
    th = asc[3] - asc[1]
    block_h = word_h + int(2.6 * MM) + th
    wy = (H - block_h) // 2
    ty = wy + word_h + int(2.6 * MM)
    # rule above "MADE IN INDIA" ends, centred under the wordmark
    tx = right_l + (word_w - tw) // 2

    def paste_mask(src_rgba, x, y):
        m = np.zeros((H, W), np.float32)
        a = np.asarray(src_rgba.split()[-1]).astype(np.float32) / 255
        m[y:y + a.shape[0], x:x + a.shape[1]] = a
        return m

    # seal: red square + light characters/border (keep the logo's two tones)
    seal_arr = np.asarray(seal_s).astype(np.float32)
    seal_alpha = seal_arr[:, :, 3] / 255
    is_red = (seal_arr[:, :, 0] > 150) & (seal_arr[:, :, 1] < 120)
    red_m = np.zeros((H, W), np.float32); red_m[sy:sy + seal_h, sx:sx + seal_w] = (is_red * seal_alpha).astype(np.float32)
    seal_box = np.zeros((H, W), np.float32); seal_box[sy:sy + seal_h, sx:sx + seal_w] = (seal_alpha > 0.5)
    # fill the whole seal outline red first, then weave the light strokes on top
    box_q = rows_quantize(np.asarray(Image.fromarray((seal_box * 255).astype(np.uint8)).filter(ImageFilter.MaxFilter(3))).astype(np.float32) / 255)
    light_m = np.clip(box_q - rows_quantize(red_m), 0, 1)
    img = img * (1 - box_q[..., None]) + np.array(seal_tint, np.float32) * box_q[..., None]
    img = img * (1 - light_m[..., None]) + np.array((240, 233, 219), np.float32)[None, None] * light_m[..., None]

    word_m = rows_quantize(paste_mask(word_s, right_l, wy))
    img = img * (1 - word_m[..., None]) + np.array(word_color, np.float32) * word_m[..., None]

    tl = Image.new('L', (W, H), 0); dt = ImageDraw.Draw(tl); x = tx
    for ch, cw in zip(text, widths):
        if ch != ' ':
            bb = font.getbbox(ch)
            dt.text((x - bb[0], ty - asc[1]), ch, font=font, fill=255)
        x += cw + track
    text_m = rows_quantize(np.asarray(tl).astype(np.float32) / 255)
    img = img * (1 - text_m[..., None]) + np.array(text_color, np.float32) * text_m[..., None]

    # divider: a woven vertical bar
    dl = Image.new('L', (W, H), 0)
    ImageDraw.Draw(dl).rectangle((div_x, int(H * 0.24), div_x + int(0.32 * MM), int(H * 0.76)), fill=255)
    div_m = rows_quantize(np.asarray(dl).astype(np.float32) / 255)
    img = img * (1 - div_m[..., None]) + np.array(divider_color, np.float32) * div_m[..., None]

    # ink threads sit slightly proud: a touch more contrast where ink is
    ink = np.clip(box_q + word_m + text_m + div_m, 0, 1)
    sh2 = shade * (1 + 0.05 * ink * (shade - 1) * 4)
    img = np.clip(img * sh2[..., None], 0, 255)

    rgba = np.dstack([img, shape * 255]).astype(np.uint8)
    out = Image.fromarray(rgba, 'RGBA')
    st = stitch_layer(stitch_color, inset=int(2.0 * MM), dash=int(1.7 * MM), gap=int(0.7 * MM), thick=int(0.34 * MM))
    st_a = np.asarray(st).copy(); st_a[:, :, 3] = (st_a[:, :, 3] * shape).astype(np.uint8)
    out = Image.alpha_composite(out, Image.fromarray(st_a, 'RGBA'))
    out.save(f'{OUT}/{name}.png', dpi=(DPI, DPI))
    print(name, out.size, f'{W / MM:.1f} x {H / MM:.1f} mm @ {DPI} dpi')


for place, suffix in (('KERALA', ''), ('INDIA', '-india')):
    build(base=(236, 229, 214), seal_tint=(200, 36, 30), word_color=(26, 24, 24), text_color=(150, 28, 24),
          stitch_color=(150, 122, 86), divider_color=(150, 28, 24), name='haikufit-neck-label-ecru' + suffix, text='MADE IN ' + place)
    build(base=(30, 29, 30), seal_tint=(200, 36, 30), word_color=(232, 224, 208), text_color=(214, 58, 48),
          stitch_color=(132, 124, 116), divider_color=(214, 58, 48), name='haikufit-neck-label-black' + suffix, text='MADE IN ' + place)
