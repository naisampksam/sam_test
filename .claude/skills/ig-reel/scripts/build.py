#!/usr/bin/env python3
"""Build a tutorial / reel video from app screenshots + captions (ImageMagick + ffmpeg).
usage: build.py scenes.json out_dir
scenes.json: {"brand": "LOOMA APPARELS · PARTNER APP", "size": "1920x1080" | "1080x1920", "url": "partners.loomaapparels.com",
              "scenes": [{"kind": "title"|"step", "shot": png, "logo": png, "step": "STEP 1", "chip": "...", "title": "...", "sub": "...", "secs": 3.5}]}
Landscape: caption panel on the left, the screen in a browser window on the right.
Portrait (reel): caption on top, the phone screen below."""
import json, os, subprocess, sys

FB = '/usr/share/fonts/opentype/inter/InterDisplay-Bold.otf'
FM = '/usr/share/fonts/opentype/inter/Inter-Medium.otf'
FS = '/usr/share/fonts/opentype/inter/Inter-SemiBold.otf'
NAVY1, NAVY2, ACC = '#141d33', '#2a4a85', '#ffcf4a'
W, H = 1920, 1080


def run(*a):
    subprocess.run([str(x) for x in a], check=True)


def size_of(p):
    w, h = subprocess.check_output(['identify', '-format', '%w %h', p]).decode().split()
    return int(w), int(h)


def background(path):
    run('convert', '-size', f'{W}x{H}', f'gradient:{NAVY1}-{NAVY2}', '-fill', 'rgba(255,255,255,0.05)',
        '-draw', f'circle {W - 120},140 {W - 120},{140 + H // 4}', '-draw', f'circle 80,{H - 120} 80,{H - 120 + H // 4}', path)


def text_png(path, text, font, size, color, width, gravity='center'):
    run('convert', '-background', 'none', '-fill', color, '-font', font, '-pointsize', size, '-size', f'{width}x',
        '-gravity', gravity, '-interline-spacing', int(size * 0.1), f'caption:{text}', path)


def chip_png(path, text, size):
    run('convert', '-background', ACC, '-fill', NAVY1, '-font', FB, '-pointsize', size, f'label: {text} ', '-bordercolor', ACC, '-border', f'{size // 2}x{size // 3}', path)


def rounded(src, path, w=None, h=None, r=24):
    tmp = path + '.t.png'
    run('convert', src, '-resize', f'{w}x' if w else f'x{h}', tmp)
    tw, th = size_of(tmp)
    run('convert', tmp, '(', '+clone', '-alpha', 'extract', '-fill', 'black', '-colorize', '100', '-fill', 'white',
        '-draw', f'roundrectangle 0,0,{tw - 1},{th - 1},{r},{r}', ')', '-alpha', 'off', '-compose', 'CopyOpacity', '-composite', path)
    os.remove(tmp)


def shadow(src, path):
    run('convert', src, '(', '+clone', '-background', 'black', '-shadow', '55x26+0+22', ')', '+swap', '-background', 'none', '-layers', 'merge', '+repage', path)


def browser(shot, path, width, url):
    """The screen inside a simple browser window (bar with three dots and the address)."""
    body = path + '.b.png'
    run('convert', shot, '-resize', f'{width}x', body)
    bw, bh = size_of(body)
    bar = 46
    win = path + '.w.png'
    run('convert', '-size', f'{bw}x{bh + bar}', 'xc:white', '(', '-size', f'{bw}x{bar}', 'xc:#eceef3', ')', '-geometry', '+0+0', '-composite',
        '-fill', '#ff5f57', '-draw', 'circle 24,23 31,23', '-fill', '#febc2e', '-draw', 'circle 48,23 55,23', '-fill', '#28c840', '-draw', 'circle 72,23 79,23',
        '-fill', 'white', '-draw', f'roundrectangle {bw // 2 - 260},10 {bw // 2 + 260},36 13,13',
        '-fill', '#5b6475', '-font', FM, '-pointsize', 17, '-gravity', 'north', '-annotate', '+0+13', f'🔒 {url}' if False else url,
        body, '-gravity', 'northwest', '-geometry', f'+0+{bar}', '-composite', win)
    rounded(win, path + '.r.png', w=bw, r=14)
    shadow(path + '.r.png', path)
    for x in (body, win, path + '.r.png'):
        os.remove(x)


def phone(shot, path, h):
    r = path + '.r.png'
    rounded(shot, r, h=h, r=54)
    run('convert', r, '-bordercolor', 'none', '-border', 10, '(', '+clone', '-alpha', 'extract', '-threshold', '0', '-morphology', 'Dilate', 'Disk:10',
        '-background', '#0b1020', '-alpha', 'shape', ')', '+swap', '-compose', 'over', '-composite', r)
    shadow(r, path)
    os.remove(r)


def title_frame(s, i, brand, out, bg, f):
    big = W > H
    t = f'{out}/t{i}.png'; text_png(t, s['title'], FB, 96 if big else 104, 'white', int(W * (0.7 if big else 0.85)))
    u = f'{out}/u{i}.png'; text_png(u, s.get('sub', ''), FM, 44 if big else 50, '#d6deef', int(W * (0.65 if big else 0.83)))
    th, uh = size_of(t)[1], size_of(u)[1]
    logo_h = 170 if big else 200
    block = (logo_h + 50 if s.get('logo') else 0) + th + 40 + uh + (130 if s.get('chip') else 0)
    y = (H - block) // 2
    cmd = ['convert', bg]
    if s.get('logo'):
        cmd += ['(', s['logo'], '-resize', f'{logo_h}x{logo_h}', ')', '-gravity', 'north', '-geometry', f'+0+{y}', '-composite']
        y += logo_h + 50
    cmd += [t, '-gravity', 'north', '-geometry', f'+0+{y}', '-composite', u, '-gravity', 'north', '-geometry', f'+0+{y + th + 40}', '-composite']
    if s.get('chip'):
        c = f'{out}/c{i}.png'; chip_png(c, s['chip'], 38 if big else 46)
        cmd += [c, '-gravity', 'north', '-geometry', f'+0+{y + th + 40 + uh + 60}', '-composite']
    cmd += ['(', '-background', 'none', '-fill', '#aab6d3', '-font', FS, '-pointsize', 28 if big else 34, f'label:{brand}', ')',
            '-gravity', 'south', '-geometry', '+0+60', '-composite', f]
    run(*cmd)


def step_frame(s, i, brand, url, out, bg, f):
    c = f'{out}/c{i}.png'
    if W > H:  # landscape: captions left, browser right
        panel = 560
        chip_png(c, s.get('step', ''), 30)
        t = f'{out}/t{i}.png'; text_png(t, s['title'], FB, 64, 'white', panel - 90, 'west')
        u = f'{out}/u{i}.png'; text_png(u, s.get('sub', ''), FM, 34, '#d6deef', panel - 90, 'west')
        th, uh = size_of(t)[1], size_of(u)[1]
        y = (H - (70 + th + 28 + uh)) // 2
        p = f'{out}/p{i}.png'; browser(s['shot'], p, W - panel - 110, url)
        pw_, ph_ = size_of(p)
        run('convert', bg, '-gravity', 'northwest', c, '-geometry', f'+70+{y}', '-composite', t, '-geometry', f'+70+{y + 70}', '-composite',
            u, '-geometry', f'+70+{y + 70 + th + 28}', '-composite', p, '-geometry', f'+{panel - 20}+{max(20, (H - ph_) // 2)}', '-composite',
            '(', '-background', 'none', '-fill', '#aab6d3', '-font', FS, '-pointsize', 24, f'label:{brand}', ')', '-geometry', '+70+50', '-composite', f)
        return
    chip_png(c, s.get('step', ''), 34)
    t = f'{out}/t{i}.png'; text_png(t, s['title'], FB, 74, 'white', 960)
    u = f'{out}/u{i}.png'; text_png(u, s.get('sub', ''), FM, 40, '#d6deef', 940)
    th, uh = size_of(t)[1], size_of(u)[1]
    p = f'{out}/p{i}.png'; phone(s['shot'], p, H - (150 + 70 + th + 24 + uh + 50) - 20)
    run('convert', bg, c, '-gravity', 'north', '-geometry', '+0+110', '-composite', t, '-geometry', f'+0+{192}', '-composite',
        u, '-geometry', f'+0+{192 + th + 18}', '-composite', p, '-geometry', f'+0+{192 + th + 18 + uh + 40}', '-composite', f)


def video(frames, secs, out_mp4, fps=30, fade=0.45):
    ins, flt = [], []
    for i, (f, d) in enumerate(zip(frames, secs)):
        ins += ['-i', f]  # one still each; zoompan makes its frames (no -loop: that would repeat them per input frame)
        n = int(round((d + fade) * fps))
        flt.append(f"[{i}:v]scale={W * 2}:{H * 2},zoompan=z='1+0.03*on/{n}':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d={n}:s={W}x{H}:fps={fps},setsar=1,format=yuv420p[v{i}]")
    last, t = 'v0', secs[0]
    for i in range(1, len(frames)):
        flt.append(f'[{last}][v{i}]xfade=transition=fade:duration={fade}:offset={t:.2f}[x{i}]')
        last, t = f'x{i}', t + secs[i]
    run('ffmpeg', '-y', '-loglevel', 'error', *ins, '-filter_complex', ';'.join(flt), '-map', f'[{last}]',
        '-c:v', 'libx264', '-preset', 'medium', '-crf', '20', '-pix_fmt', 'yuv420p', '-r', fps, '-movflags', '+faststart', out_mp4)


if __name__ == '__main__':
    cfg = json.load(open(sys.argv[1])); out = sys.argv[2]
    W, H = map(int, cfg.get('size', '1920x1080').split('x'))
    os.makedirs(out, exist_ok=True)
    bg = f'{out}/bg.png'; background(bg)
    frames = []
    for i, s in enumerate(cfg['scenes']):
        f = f'{out}/frame_{i:02d}.png'
        (title_frame if s.get('kind') == 'title' else step_frame)(*([s, i, cfg.get('brand', ''), out, bg, f] if s.get('kind') == 'title' else [s, i, cfg.get('brand', ''), cfg.get('url', ''), out, bg, f]))
        frames.append(f)
    if '--frames-only' not in sys.argv:
        video(frames, [s.get('secs', 3.5) for s in cfg['scenes']], f'{out}/video.mp4')
    print('ok', len(frames), 'scenes')
