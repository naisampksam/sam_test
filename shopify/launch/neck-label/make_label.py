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
    shade = 0.965 + 0.05 * thread
    # warp interlacing: a staggered tie-down point every few px (twill line)
    row_i = (y // ROW).astype(int)
    tie = ((x.astype(int) + row_i * 3) % 9) < 2
    shade = shade - 0.012 * tie * thread
    # fibre noise: long along x, short along y
    shade = shade + 0.008 * smooth_noise((H, W), 9, 1, 1) + 0.004 * smooth_noise((H, W), 2, 2, 2)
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
    # mostly the clean shape, with only a hint of the woven steps on the edges
    return 0.8 * mask + 0.2 * a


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
    return 0.9 + 0.1 * np.clip((a - 0.5) * 2.2, 0, 1)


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


def thread_stitches(color, inset, dash, gap, r):
    """Fine running stitch drawn as real thread: rounded, twisted, sinking into needle holes.

    Returns (rgb, alpha, groove): thread colour and coverage, and a darkening map for the
    groove the thread pulls into the label and the shadow around each needle hole.
    """
    rng = np.random.default_rng(11)
    col = np.array(color, np.float32)
    rgb = np.zeros((H, W, 3), np.float32); alpha = np.zeros((H, W), np.float32); groove = np.zeros((H, W), np.float32)

    def side(canvas_h, canvas_w, y0, x_start, x_end, transpose):
        """Stitches along a horizontal line y0 on a (canvas_h, canvas_w) canvas."""
        c_rgb = np.zeros((canvas_h, canvas_w, 3), np.float32); c_a = np.zeros((canvas_h, canvas_w), np.float32); c_g = np.zeros((canvas_h, canvas_w), np.float32)
        x = x_start + gap / 2
        twist = r * 2.2                       # one twist of the 2-ply thread
        while x + dash <= x_end - gap / 2 + 1:
            dl = dash + rng.uniform(-0.06, 0.06) * dash
            yc = y0 + rng.uniform(-0.35, 0.35) * r
            ang = rng.uniform(-0.012, 0.012)   # a stitch is never perfectly level
            a, b = x, x + dl
            ys, ye = int(yc - r - 3), int(yc + r + 4)
            xs, xe = int(a - r - 4), int(b + r + 4)
            yy = np.arange(ys, ye)[:, None].astype(np.float32)
            xx = np.arange(xs, xe)[None, :].astype(np.float32)
            cy = yc + (xx - a) * ang
            t_across = (yy - cy) / r                                   # -1..1 across the thread
            along = np.clip((xx - a) / (b - a), 0, 1)
            # capsule distance: thread gets thinner where it dives into the hole
            taper = np.minimum(1.0, np.minimum(xx - a, b - xx) / (r * 1.6) + 0.35)
            width = r * np.clip(taper, 0.35, 1.0)
            inside = (np.abs(yy - cy) <= width) & (xx >= a - r * 0.3) & (xx <= b + r * 0.3)
            prof = np.sqrt(np.clip(1 - ((yy - cy) / np.maximum(width, 1e-3)) ** 2, 0, 1))
            # 2-ply twist: diagonal dark lines along the thread
            ph = ((xx - a) + (yy - cy) * 1.1) % twist / twist
            ply = 0.80 + 0.20 * np.cos(ph * 2 * np.pi)
            # light from the top left: brighter upper edge, darker lower edge
            lit = 0.62 + 0.42 * prof - 0.16 * t_across
            ends = 0.78 + 0.22 * np.clip(np.minimum(along, 1 - along) * 6, 0, 1)   # ends sink into the hole
            shade = (lit * ply * ends)[..., None]
            cov = inside * np.clip(prof * 3, 0, 1)
            sl = (slice(max(ys, 0), min(ye, canvas_h)), slice(max(xs, 0), min(xe, canvas_w)))
            oy, ox = sl[0].start - ys, sl[1].start - xs
            hh, ww = sl[0].stop - sl[0].start, sl[1].stop - sl[1].start
            cv = cov[oy:oy + hh, ox:ox + ww]
            c_rgb[sl] = c_rgb[sl] * (1 - cv[..., None]) + np.clip(col * shade[oy:oy + hh, ox:ox + ww], 0, 255) * cv[..., None]
            c_a[sl] = np.maximum(c_a[sl], cv)
            # needle holes + the small dimple the thread pulls around them
            for hx in (a, b):
                d2 = (xx - hx) ** 2 + (yy - cy) ** 2
                hole = np.exp(-d2 / (2 * (r * 0.55) ** 2)) * 0.55 + np.exp(-d2 / (2 * (r * 1.6) ** 2)) * 0.18
                c_g[sl] = np.maximum(c_g[sl], hole[oy:oy + hh, ox:ox + ww])
            # soft cast shadow just below the thread
            sh = np.exp(-((yy - cy - r * 0.9) ** 2) / (2 * (r * 0.7) ** 2)) * ((xx >= a) & (xx <= b)) * 0.28
            c_g[sl] = np.maximum(c_g[sl], sh[oy:oy + hh, ox:ox + ww])
            x += dash + gap
        # the groove the stitch line pulls into the label, continuous along the line
        gy = np.arange(canvas_h)[:, None].astype(np.float32)
        gx = np.arange(canvas_w)[None, :]
        line = np.exp(-((gy - y0) ** 2) / (2 * (r * 1.4) ** 2)) * ((gx >= x_start) & (gx <= x_end)) * 0.10
        c_g = np.maximum(c_g, line)
        if transpose:
            return c_rgb.transpose(1, 0, 2), c_a.T, c_g.T
        return c_rgb, c_a, c_g

    parts = [side(H, W, inset, inset, W - inset, False), side(H, W, H - inset, inset, W - inset, False),
             side(W, H, inset, inset, H - inset, True), side(W, H, W - inset, inset, H - inset, True)]
    for c_rgb, c_a, c_g in parts:
        rgb = rgb * (1 - c_a[..., None]) + c_rgb * c_a[..., None]
        alpha = np.maximum(alpha, c_a)
        groove = np.maximum(groove, c_g)
    return rgb, alpha, groove


def fuzz_fibres(color, count, seed):
    """Loose wool fibres lying on the surface: short, thin, slightly curved."""
    lay = Image.new('RGBA', (W * 2, H * 2), (0, 0, 0, 0)); d = ImageDraw.Draw(lay)
    r = random.Random(seed)
    for _ in range(count):
        x, y = r.uniform(0, W * 2), r.uniform(0, H * 2)
        ln = r.uniform(10, 34); a = r.uniform(-0.5, 0.5) + (0 if r.random() < .7 else 1.5)
        pts = []
        for k in range(6):
            t = k / 5
            pts.append((x + np.cos(a + t * r.uniform(-.6, .6)) * ln * t * 2, y + np.sin(a + t * 0.4) * ln * t * 2))
        d.line(pts, fill=tuple(color) + (int(r.uniform(40, 95)),), width=1)
    return lay.resize((W, H), Image.LANCZOS)



def build(base, seal_tint, word_color, text_color, stitch_color, divider_color, name, text='MADE IN KERALA', fuzz_color=(250, 246, 238)):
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

    # soft light across the label (top left brighter) and a slight pillow inside the stitch line
    yy = np.arange(H)[:, None] / H; xx = np.arange(W)[None, :] / W
    img = img * (1.015 - 0.03 * (0.45 * xx + 0.55 * yy))[..., None]

    # fine running stitch: ~1.2 mm stitches, 0.42 mm gaps, 0.23 mm thread
    s_rgb, s_a, groove = thread_stitches(stitch_color, inset=int(1.9 * MM), dash=1.2 * MM, gap=0.42 * MM, r=0.115 * MM)
    img = img * (1 - groove[..., None])
    img = img * (1 - s_a[..., None]) + s_rgb * s_a[..., None]
    img = np.clip(img, 0, 255)

    rgba = np.dstack([img, shape * 255]).astype(np.uint8)
    out = Image.fromarray(rgba, 'RGBA')
    fz = np.asarray(fuzz_fibres(fuzz_color, 0, 5)).copy()   # no loose fibres: keep it clean
    fz[:, :, 3] = (fz[:, :, 3] * shape).astype(np.uint8)
    out = Image.alpha_composite(out, Image.fromarray(fz, 'RGBA'))
    out.save(f'{OUT}/{name}.png', dpi=(DPI, DPI))
    print(name, out.size, f'{W / MM:.1f} x {H / MM:.1f} mm @ {DPI} dpi')


for place, suffix in (('KERALA', ''), ('INDIA', '-india')):
    build(base=(236, 229, 214), seal_tint=(200, 36, 30), word_color=(26, 24, 24), text_color=(150, 28, 24),
          stitch_color=(158, 132, 96), divider_color=(150, 28, 24), name='haikufit-neck-label-ecru' + suffix, text='MADE IN ' + place, fuzz_color=(252, 249, 242))
    build(base=(30, 29, 30), seal_tint=(200, 36, 30), word_color=(232, 224, 208), text_color=(214, 58, 48),
          stitch_color=(168, 162, 152), divider_color=(214, 58, 48), name='haikufit-neck-label-black' + suffix, text='MADE IN ' + place, fuzz_color=(90, 88, 86))
