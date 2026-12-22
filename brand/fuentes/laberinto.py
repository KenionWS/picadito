"""El laberinto de marca (brand/pattern-dark.svg): sus paredes y caminos que lo recorren sin atravesarlas.

python brand/fuentes/laberinto.py   regenera resources/views/public/maze.blade.php
"""
import re
from collections import deque
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
N, CELL = 12, 40
LINES = [tuple(int(v) for v in m) for m in re.findall(
    r'<line x1="(\d+)" y1="(\d+)" x2="(\d+)" y2="(\d+)"', (ROOT / 'brand/pattern-dark.svg').read_text(encoding='utf-8'))]
TOP = {(x1 // CELL, y1 // CELL) for x1, y1, x2, y2 in LINES if y1 == y2}    # celdas con pared arriba
LEFT = {(x1 // CELL, y1 // CELL) for x1, y1, x2, y2 in LINES if x1 == x2}   # celdas con pared a la izquierda


def neighbours(x, y):
    if (x % N, y % N) not in TOP: yield x, y - 1
    if (x % N, (y + 1) % N) not in TOP: yield x, y + 1
    if (x % N, y % N) not in LEFT: yield x - 1, y
    if ((x + 1) % N, y % N) not in LEFT: yield x + 1, y


def farthest(start, box):
    """El camino más largo de los más cortos que salen de start sin salirse de box (x0, y0, x1, y1)."""
    x0, y0, x1, y1 = box
    came, queue, last = {start: None}, deque([start]), start
    while queue:
        last = queue.popleft()
        for n in neighbours(*last):
            if n not in came and x0 <= n[0] < x1 and y0 <= n[1] < y1:
                came[n] = last
                queue.append(n)
    path = [last]
    while came[path[-1]]:
        path.append(came[path[-1]])
    return path


def longest(box):
    cells = [(x, y) for x in range(box[0], box[2]) for y in range(box[1], box[3])]
    best = max((farthest(c, box) for c in cells), key=len)
    return farthest(best[0], box)


def points(path):
    return [(x * CELL + CELL / 2, y * CELL + CELL / 2) for x, y in path]


def svg_path(path):
    return 'M' + 'L'.join(f'{x:g} {y:g}' for x, y in points(path))


if __name__ == '__main__':
    # 3 x 2 mosaicos. En un celular se ve el centro, así que ahí van dos de los recorridos.
    boxes = [(12, 0, 24, 13), (12, 11, 24, 24), (0, 0, 12, 24), (24, 0, 36, 24)]
    rows = []
    for row in range(N):
        d = ''.join(f'M{a} {b}L{c} {e}' for a, b, c, e in LINES if min(b, e) // CELL == row)
        rows.append(f'<path id="maze-{row}" d="{d}"/>')
    trails = [longest(b) for b in boxes]
    out = ['{{-- Lo genera brand/fuentes/laberinto.py a partir del laberinto de marca: no editar a mano. --}}',
           '<svg class="maze" viewBox="0 0 1440 960" preserveAspectRatio="xMidYMid slice" aria-hidden="true">',
           '<defs>' + ''.join(rows) + '</defs>',
           # Cada fila se anima desde su grupo: dentro de un <use> las animaciones no corren, pero el trazo se hereda.
           '<g class="walls">' + ''.join(f'<g style="--i:{row + 12 * y}">' + ''.join(
               f'<use href="#maze-{row}" x="{x * 480}" y="{y * 480}"/>' for x in range(3)) + '</g>' for y in range(2) for row in range(N)) + '</g>']
    for i, t in enumerate(trails):
        d = svg_path(t)
        out.append(f'<g class="trail" style="--n:{i};--t:{len(t) * .17:.1f}s"><path class="glow" pathLength="1000" d="{d}"/><path pathLength="1000" d="{d}"/></g>')
    out.append('</svg>\n')
    (ROOT / 'resources/views/public/maze.blade.php').write_text('\n'.join(out), encoding='utf-8', newline='\n')
    print('segmentos', len(LINES), 'recorridos', [len(t) for t in trails])
