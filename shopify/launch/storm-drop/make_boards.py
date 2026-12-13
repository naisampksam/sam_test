#!/usr/bin/env python3
"""Builds boards.html (every listing and website image for the drop) from designs.json.

    python3 make_boards.py && node shoot.mjs        # images land in out/

Add a design to designs.json (with its cut-out flats in src/<key>/) and run both again.
Designs marked "images_ready" already have listing images and are only used on the drop banner.
"""
import html
import json
import os

HERE = os.path.dirname(os.path.abspath(__file__))
DATA = json.load(open(os.path.join(HERE, "designs.json"), encoding="utf-8"))
esc = html.escape

CSS = """
:root { --ink:#0E0E0E; --washi:#F3EFE6; --shu:#C8102E; --shu2:#E8344C; --muted:#7A7268; --line:#D6CDBE; }
* { box-sizing:border-box; margin:0; padding:0; }
body { background:#555; font-family:"Assistant",sans-serif; padding:20px; display:flex; flex-wrap:wrap; gap:20px; align-items:flex-start; }
.board { position:relative; overflow:hidden; flex:none; }
.ink { background:radial-gradient(ellipse at 55% 45%, #1e1f24 0%, #0b0b0d 75%); color:var(--washi); }
.paper { background:radial-gradient(ellipse at 50% 40%, #F8F5EE 0%, #EAE3D5 100%); color:var(--ink); }
.white { background:#fff; color:var(--ink); }
.abs { position:absolute; }
.osw { font-family:"Oswald",sans-serif; text-transform:uppercase; }
.yuji { font-family:"Yuji Syuku",serif; line-height:1; }
.jp { font-family:"Noto Sans JP",sans-serif; }
.kick { font-family:"Oswald",sans-serif; font-weight:600; text-transform:uppercase; letter-spacing:.3em; }
.crop { position:absolute; overflow:hidden; }
.crop img { position:absolute; max-width:none; }
.tee { position:absolute; object-fit:contain; }
.shadow { filter:drop-shadow(0 22px 30px rgba(0,0,0,.22)); }
.badge { display:inline-block; border:2px solid var(--shu); color:var(--shu); font:600 22px "Oswald",sans-serif; letter-spacing:.1em; padding:6px 14px; border-radius:4px; text-transform:uppercase; }
"""

JS = """
document.querySelectorAll('.crop').forEach((el) => {
  const img = new Image();
  img.onload = () => {
    let [x, y, w, h] = el.dataset.box.split(',').map(Number);
    if (el.dataset.box === 'auto') { const m = Math.min(img.naturalWidth, img.naturalHeight); [x, y, w, h] = [(img.naturalWidth - m) / 2, (img.naturalHeight - m) * 0.3, m, m]; }
    const W = el.clientWidth, H = el.clientHeight, s = Math.max(W / w, H / h);
    img.style.width = `${img.naturalWidth * s}px`; img.style.height = `${img.naturalHeight * s}px`;
    img.style.left = `${-x * s + (W - w * s) / 2}px`; img.style.top = `${-y * s + (H - h * s) / 2}px`;
  };
  img.src = el.dataset.src;
  el.appendChild(img);
});
window.ready = (async () => {
  await document.fonts.ready;
  await new Promise((r) => setTimeout(r, 300));
  await Promise.all([...document.images].map((i) => i.decode().catch(() => {})));
  return ['Oswald', 'Assistant', 'Yuji Syuku'].map((f) => document.fonts.check(`40px "${f}"`, f === 'Yuji Syuku' ? '龍' : 'A'));
})();
"""


def board(name, w, h, cls, inner):
    return f'<div class="board {cls}" data-name="{name}" style="width:{w}px;height:{h}px">{inner}</div>\n'


def tee(src, style, shadow=True):
    return f'<img class="tee{" shadow" if shadow else ""}" src="src/{src}" style="{style}" alt="">'


def crop(src, box, style, extra=""):
    return f'<div class="crop" data-src="src/{src}" data-box="{",".join(map(str, box))}" style="{style}{extra}"></div>'


def listing(d):
    k, n, kj = d["key"], esc(d["name"]), d["kanji"]
    dark_tee = d["tee"] == "black"
    main = d["src"][d["hero"]]
    out = []
    # 01 hero: white tees on ink, black tees on washi
    out.append(board(f"listing/{k}/01-hero", 1600, 1600, "paper" if dark_tee else "ink",
        tee(main, "height:1150px;width:1300px;left:150px;top:110px") +
        f'<div class="abs yuji" style="right:90px;top:90px;font-size:120px;writing-mode:vertical-rl;color:{"var(--shu)" if dark_tee else "var(--washi)"}">{kj}</div>'
        f'<div class="abs osw" style="left:90px;bottom:120px;font-size:96px;font-weight:700;letter-spacing:.04em">{n}</div>'
        f'<div class="abs" style="left:94px;bottom:82px;font-size:36px;font-style:italic;color:{"#6b6459" if dark_tee else "#BDB4A6"}">{esc(d["romaji"])} · {esc(d["subtitle"].lower())}</div>'
        f'<div class="abs osw" style="right:90px;bottom:90px;font-size:30px;letter-spacing:.12em;color:{"#6b6459" if dark_tee else "#BDB4A6"}">{esc(d["kind"])} print · {esc(d["colours"][0])}</div>'))
    # 02 front and back
    out.append(board(f"listing/{k}/02-front-back", 1600, 1600, "paper",
        tee(d["src"]["front"], "width:720px;height:900px;left:50px;top:300px") +
        tee(d["src"]["back"], "width:720px;height:900px;left:830px;top:300px") +
        '<div class="abs osw" style="left:0;right:0;top:110px;text-align:center;font-size:84px;font-weight:700;letter-spacing:.06em">Front and back</div>'
        f'<div class="abs" style="left:0;right:0;top:218px;text-align:center;font-size:34px;color:var(--muted)">{n} {kj} · oversized · {esc(d["colours"][0].lower())}</div>'
        '<div class="abs osw" style="left:50px;width:720px;text-align:center;top:1260px;font-size:34px;letter-spacing:.2em;color:var(--muted)">Front</div>'
        '<div class="abs osw" style="left:830px;width:720px;text-align:center;top:1260px;font-size:34px;letter-spacing:.2em;color:var(--muted)">Back</div>'))
    # 03 meaning
    out.append(board(f"listing/{k}/03-meaning", 1600, 1600, "paper",
        f'<div class="abs yuji" style="left:110px;top:150px;font-size:250px;color:var(--shu);writing-mode:vertical-rl">{kj}</div>'
        '<div class="abs" style="left:470px;top:170px;right:110px">'
        '<div class="kick" style="font-size:30px;color:var(--muted)">What it means</div>'
        f'<div class="osw" style="font-size:150px;font-weight:700;line-height:1;margin-top:14px">{n}</div>'
        f'<div style="font-size:44px;font-style:italic;color:var(--muted);margin-top:8px">{esc(d["romaji"])}</div>'
        '<div style="height:3px;background:var(--line);margin:44px 0"></div>'
        f'<div style="font-size:50px;line-height:1.3;font-weight:600">{esc(d["meaning"])}</div>'
        f'<div style="font-size:34px;line-height:1.5;color:#5e574e;margin-top:34px;font-style:italic">{"<br>".join(esc(x) for x in d["haiku"])}</div>'
        '</div>' +
        tee(main, "width:460px;height:460px;left:1030px;top:1040px") +
        '<div class="abs" style="left:470px;top:1400px"><span class="badge">Real Japanese · meaning checked</span></div>'))
    # 04 details
    a, b = d["details"]
    out.append(board(f"listing/{k}/04-detail", 1600, 1600, "paper",
        crop(a["src"], a["box"], "left:60px;top:60px;width:900px;height:1180px;border-radius:8px;background:#fff") +
        crop(b["src"], b["box"], "left:1000px;top:60px;width:540px;height:1180px;border-radius:8px;background:#fff") +
        f'<div class="abs osw" style="left:60px;top:1290px;font-size:46px;font-weight:600;width:900px">{esc(a["label"])}</div>'
        f'<div class="abs osw" style="left:1000px;top:1290px;font-size:34px;font-weight:600;width:540px">{esc(b["label"])}</div>'
        '<div class="abs" style="left:60px;bottom:70px;font-size:32px;color:var(--muted)">Oversized drop-shoulder · heavyweight cotton · XS–XXL</div>'))
    # 05/06 lifestyle (concept photos from the design file)
    for i, src in enumerate(d["src"]["life"]):
        out.append(board(f"listing/{k}/{5 + i:02d}-lifestyle", 1600, 1600, "", f'<div class="crop" data-src="src/{src}" data-box="auto" style="inset:0"></div>'))
    # variant image
    out.append(board(f"listing/{k}/colour-{d['colours'][0].lower()}", 1200, 1200, "white",
        tee(main, "width:1080px;height:1080px;left:60px;top:60px", shadow=False)))
    # website: drop page image
    if d.get("web_life"):
        w = d["web_life"]
        out.append(board(f"web/drop-{k}", 1200, 1200, "", crop(w["src"], w["box"], "inset:0")))
    else:
        out.append(board(f"web/drop-{k}", 1200, 1200, "paper",
            tee(main, "width:1080px;height:1080px;left:60px;top:60px") +
            f'<div class="abs yuji" style="right:50px;top:50px;font-size:110px;writing-mode:vertical-rl;color:var(--shu)">{kj}</div>'))
    return "".join(out)


def web(designs):
    dr = DATA["drop"]
    flats = []
    for d in designs:
        if d.get("images_ready"):
            flats.append(f"{d['key']}/front.png")
        else:
            flats.append(d["src"][d["hero"]])
    tees = "".join(tee(f, f"width:470px;height:560px;left:{850 + i * 365}px;top:{260 + (i % 2) * 110}px;z-index:{10 - i}") for i, f in enumerate(flats))
    hero = board("web/hero-storm-drop", 2400, 1100, "paper",
        '<div class="abs" style="left:1290px;top:110px;width:860px;height:860px;border-radius:50%;background:radial-gradient(circle at 45% 40%,#E0243F,#C8102E 60%,#9E0B23)"></div>'
        f'<div class="abs yuji" style="left:760px;top:-80px;font-size:1150px;color:rgba(14,14,14,.05)">{dr["kanji"]}</div>' + tees)
    tile_tees = "".join(tee(f, f"width:360px;height:440px;left:{30 + (i % 2) * 380}px;top:{150 + (i // 2) * 470}px") for i, f in enumerate(flats[:4]))
    tile = board("web/tile-storm-drop", 800, 1200, "paper",
        '<div class="abs" style="left:110px;top:330px;width:580px;height:580px;border-radius:50%;background:radial-gradient(circle at 45% 40%,#E0243F,#C8102E 60%,#9E0B23)"></div>'
        f'<div class="abs yuji" style="left:-40px;top:220px;font-size:900px;color:rgba(14,14,14,.05)">{dr["kanji"]}</div>' + tile_tees)
    return hero + tile


def main():
    designs = DATA["designs"]
    parts = [listing(d) for d in designs if not d.get("images_ready")]
    page = ('<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Storm Drop boards</title>'
            '<link rel="stylesheet" href="fonts/fonts.css"><style>' + CSS + '</style></head><body>\n'
            + "".join(parts) + web(designs) + "<script>" + JS + "</script></body></html>\n")
    # "auto" crops: show the whole photo as a centred square
    open(os.path.join(HERE, "boards.html"), "w", encoding="utf-8").write(page)
    print("boards.html:", page.count('class="board'), "boards")


if __name__ == "__main__":
    main()
