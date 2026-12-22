"""Animaciones de la carita para Telegram (public/animaciones/*.mp4). Necesita Pillow y ffmpeg.

python brand/fuentes/animaciones.py [nombre...]
"""
import math
import random
import subprocess
import sys
from concurrent.futures import ProcessPoolExecutor

from PIL import Image, ImageDraw

from laberinto import LINES, ROOT, longest, points

SIZE, SS, FPS, FRAMES = 480, 3, 30, 90
NOCHE, AZUL, LINEA, AMBAR, BLANCO, VERDE, CORAL = '#14213D', '#2F5BFF', '#2A3D66', '#FFB547', '#FFFFFF', '#2E9E6A', '#FF6B5E'
TAU = math.tau


def ease(t):
    t = min(1, max(0, t))
    return t * t * (3 - 2 * t)


class Canvas:
    def __init__(self, light):
        self.im = Image.new('RGB', (SIZE * SS, SIZE * SS), NOCHE)
        self.d = ImageDraw.Draw(self.im)
        for a, b, c, e in LINES:
            self.line([(a, b), (c, e)], LINEA, 3)
        trail = points(TRAIL)
        head = int(light * len(trail))
        self.line([trail[(head + i) % len(trail)] for i in range(6) if head + i < len(trail)], '#3F63D8', 5)

    def line(self, pts, fill, width):
        if len(pts) < 2: return
        pts = [(x * SS, y * SS) for x, y in pts]
        self.d.line(pts, fill=fill, width=round(width * SS), joint='curve')
        r = width * SS / 2
        for x, y in (pts[0], pts[-1]):
            self.d.ellipse((x - r, y - r, x + r, y + r), fill=fill)

    def oval(self, x, y, rx, ry, fill):
        self.d.ellipse(((x - rx) * SS, (y - ry) * SS, (x + rx) * SS, (y + ry) * SS), fill=fill)

    def box(self, x, y, w, h, r, fill):
        self.d.rounded_rectangle(((x - w / 2) * SS, (y - h / 2) * SS, (x + w / 2) * SS, (y + h / 2) * SS), r * SS, fill=fill)

    def poly(self, pts, fill):
        self.d.polygon([(x * SS, y * SS) for x, y in pts], fill=fill)

    def face(self, x, y, r, eyes='open', look=(0, 0), squash=0, lid=0, color=AZUL):
        """La cabeza con las proporciones del logo. squash > 0 la aplasta; lid baja los párpados (0 a 1)."""
        rx, ry = r * (1 + squash), r * (1 - squash)
        self.oval(x, y, rx, ry, color)
        gap, ey, s = .3 * rx, y - .1 * ry, .475 * r
        for side in (-1, 1):
            ex = x + side * gap
            if eyes == 'happy':
                self.line([(ex + math.cos(math.pi + a * math.pi / 14) * .2 * r, ey + .08 * r + math.sin(math.pi + a * math.pi / 14) * .2 * r) for a in range(15)], BLANCO, .13 * r)
            elif eyes == 'flat':
                self.line([(ex - .18 * r, ey), (ex + .18 * r, ey)], BLANCO, .13 * r)
            else:
                self.box(ex, ey, s, s * (1 - squash), .14 * r, BLANCO)
                self.box(ex + look[0] * .12 * r, ey + look[1] * .12 * r, .23 * r, .23 * r, .07 * r, NOCHE)
                if lid: # párpado inclinado hacia adentro: mirada desafiante
                    top, inner, outer = ey - .3 * r, ey - .24 * r + lid * .36 * r, ey - .24 * r + lid * .12 * r
                    l, rr = ex - .26 * r, ex + .26 * r
                    self.poly([(l, top), (rr, top), (rr, inner if side < 0 else outer), (l, outer if side < 0 else inner)], color)

    def drop(self, x, y, r, fill='#8FD3FF'):
        self.poly([(x, y - 2 * r), (x - .87 * r, y - .4 * r), (x + .87 * r, y - .4 * r)], fill)
        self.oval(x, y, r, r, fill)

    def dummy(self, x, y, r):
        """Chupete."""
        self.box(x, y, .74 * r, .4 * r, .2 * r, CORAL)
        self.line([(x + math.cos(a * TAU / 24) * .15 * r, y + .16 * r + math.sin(a * TAU / 24) * .15 * r) for a in range(25)], AMBAR, .08 * r)
        self.oval(x, y, .1 * r, .1 * r, BLANCO)

    def confetti(self, t, seed=7, amount=36):
        rnd = random.Random(seed)
        for i in range(amount):
            x, speed, phase = rnd.random() * SIZE, rnd.choice((1, 2)), rnd.random()
            y = ((t * speed + phase) % 1) * (SIZE + 40) - 20
            a = t * TAU * rnd.choice((-2, 2)) + phase * TAU
            w, h = 7, 7 * abs(math.cos(a)) + 1.5
            c, s = math.cos(a / 2 * 2), math.sin(a)
            self.poly([(x + px * c - py * s, y + px * s + py * c) for px, py in ((-w, -h), (w, -h), (w, h), (-w, h))],
                      (AMBAR, BLANCO, VERDE, CORAL)[i % 4])

    def glasses(self, x, y, r):
        for side in (-1, 1):
            self.box(x + side * .32 * r, y + .06 * r, .6 * r, .6 * r, .16 * r, '#0A1020')
            self.line([(x + side * .33 * r - .12 * r, y + .06 * r), (x + side * .33 * r + .02 * r, y - .09 * r)], '#5C6B8F', .05 * r)
        self.line([(x - .95 * r, y - .12 * r), (x + .95 * r, y - .12 * r)], '#0A1020', .1 * r)


def hijo(c, t):
    """La grande hamaca y mira a la chiquita, que está con chupete."""
    sway = math.sin(t * TAU * 2)
    c.face(196, 214 + 5 * abs(sway), 142, 'happy' if .55 < t < .85 else 'open', (.9, .75), .02 * abs(sway))
    x, y = 352 + 12 * sway, 356 - 16 * abs(math.cos(t * TAU * 2))
    blink = .3 < t < .34 or .9 < t < .93
    c.face(x, y, 72, 'flat' if blink else 'open', (-.7, -.75), .05 * abs(sway), color='#6D8BFF')
    c.dummy(x, y + 33, 72)
    if t > .5:
        c.drop(x + 48, y - 8 + (t - .5) * 90, 8 * ease((1 - t) * 6))


def gano(c, t):
    """Salta y le caen los anteojos de sol."""
    c.confetti(t)
    jump = abs(math.sin(t * TAU * 1.5)) if t < 1 / 3 else 0
    land = math.exp(-((t - .52) / .03) ** 2)
    nod = math.sin((t - .6) / .4 * TAU * 2) * 7 if t > .6 else 0
    x, y, r = 240, 262 - 55 * jump + nod, 150
    c.face(x, y, r, 'happy' if t < 1 / 3 else 'open', (0, -.9 + 1 * ease((t - .33) * 6)), .07 * land)
    if t > .36:
        fall = ease((t - .36) / .16)
        away = ease((t - .94) / .06)
        c.glasses(x, -60 + (y - 18 + 60) * fall - 330 * away, r)


def pelito(c, t):
    """Mira nerviosa para los dos lados, transpira y al final respira aliviada."""
    if t < .62:
        shake = math.sin(t * TAU * 20) * 3
        look = math.sin(t / .62 * TAU * 1.5)
        c.face(240 + shake, 246, 150, 'open', (math.copysign(ease(abs(look) * 2), look), .1))
    else:
        p = (t - .62) / .38
        c.face(240, 246 + 10 * math.sin(p * math.pi), 150, 'flat' if p < .45 else 'happy', squash=.05 * math.sin(p * math.pi))
        puff = ease(p * 2)
        if p < .5:
            for i in range(3):
                c.oval(330 + 45 * puff + i * 17, 320 + 8 * puff - i * 4, (15 - 3 * i) * (1 - puff), (15 - 3 * i) * (1 - puff), '#C9D6FF')
    for i, x in enumerate((120, 352, 146)):
        p = (t * 2 + i / 3) % 1
        if t < .7:
            c.drop(x, 120 + i * 14 + p * 110, 13 * ease(min(p, 1 - p) * 5))


def empate(c, t):
    """Dos caritas se miden, se chocan las cabezas y rebotan."""
    p = (t * 2) % 1
    near = ease(p / .35) if p < .35 else 1 - ease((p - .35) / .5)
    hit = math.exp(-((p - .35) / .05) ** 2)
    off = 128 - 30 * near
    for side, color in ((-1, AZUL), (1, '#6D8BFF')):
        c.face(240 + side * off, 246 + 4 * math.sin(p * TAU), 104, 'open', (-side * .9, 0), -.07 * hit, .9, color)
    if hit > .12:
        for i in range(8):
            a = i * TAU / 8
            c.line([(240 + math.cos(a) * 34, 176 + math.sin(a) * 20 - 26), (240 + math.cos(a) * (34 + 32 * hit), 150 + math.sin(a) * (20 + 24 * hit))], AMBAR, 6)


def zumbido(c, t):
    """Tiembla como el zumbido del MSN, dos veces, y entre una y otra se queda mirando."""
    p = (t * 2) % 1
    power = ease(p * 20) * ease((.62 - p) * 14)
    x, y = 240 + math.sin(p * TAU * 11) * 17 * power, 246 + math.sin(p * TAU * 14 + 1) * 8 * power
    for k in range(3):
        on = power * ease((math.sin((p * 7 - k / 3) * TAU) + 1.1) * .8)
        if on < .05: continue
        for side in (-1, 1):
            r = 160 + k * 25
            c.line([(240 + side * math.cos(a) * r, 246 + math.sin(a) * r) for a in (math.radians(d) for d in range(-22 - 3 * k, 23 + 3 * k, 4))], AMBAR, 9 * on)
    c.face(x, y, 128, 'flat' if .78 < p < .83 else 'open', (0, .1), .03 * math.sin(p * TAU * 9) * power, 0 if power > .3 else ease((p - .6) * 8) * .9)


SCENES = {'hijo': hijo, 'gano': gano, 'pelito': pelito, 'empate': empate, 'zumbido': zumbido}
TRAIL = longest((0, 0, 12, 12))


def render(name):
    out = ROOT / f'public/animaciones/{name}.mp4'
    ff = subprocess.Popen(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-s', f'{SIZE}x{SIZE}', '-r', str(FPS), '-i', '-',
                           '-an', '-c:v', 'libx264', '-preset', 'slow', '-crf', '24', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', str(out)], stdin=subprocess.PIPE)
    for f in range(FRAMES):
        c = Canvas(f / FRAMES)
        SCENES[name](c, f / FRAMES)
        ff.stdin.write(c.im.resize((SIZE, SIZE), Image.LANCZOS).tobytes())
    ff.stdin.close()
    if ff.wait():
        raise SystemExit(f'ffmpeg falló con {name}')
    return f'{name}: {out.stat().st_size // 1024} KB'


if __name__ == '__main__':
    with ProcessPoolExecutor(4) as pool:
        for line in pool.map(render, sys.argv[1:] or SCENES):
            print(line)
