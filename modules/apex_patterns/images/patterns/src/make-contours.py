#!/usr/bin/env python3
"""Write images/patterns/contours.svg: the topographic map used by the
image-background "Contour Field" pattern (pbp.image-background.contour).

The SVG is only ever used as a CSS mask (pb-sl-backdrop.css), so its colour
comes from a theme role in CSS; the file itself is black strokes on nothing.

How it is made (deterministic, no randomness):
  1. A height field: three fixed cone-shaped hills on a 900 x 1000 canvas.
  2. Marching squares on a 6 px grid finds each contour level.
  3. Segments are chained into polylines, one <path> per line.
  4. The viewBox is the painted edge (points +/- half the stroke) + 4 px.

Rules the output obeys (checked by --check, which also fails on drift):
  flat strokes only; no text, gradients, filters, images or fills.

Usage:
  python3 make-contours.py           write ../contours.svg
  python3 make-contours.py --check   exit 1 if the file differs from what this
                                      script writes, or breaks a rule above
"""

import math
import pathlib
import re
import sys

OUT = pathlib.Path(__file__).resolve().parent.parent / "contours.svg"

WIDTH, HEIGHT, STEP = 900, 1000, 6
STROKE = 1.2
MARGIN = 4

# (centre x, centre y, height, reach, wobble phase): two summits, upper right
# and lower left, joined by a saddle, like the mockup's map (motion-b.html,
# Contour Field). Each summit is a cone whose radius wobbles with the angle,
# so the rings are evenly spaced but irregular, like land.
HILLS = (
    (640.0, 250.0, 1.00, 420.0, 0.4),
    (480.0, 720.0, 1.00, 470.0, 2.1),
    (820.0, 900.0, 0.35, 300.0, 4.0),
)
LEVELS = [0.07 + i * 0.065 for i in range(15)]

FORBIDDEN = ("<text", "Gradient", "<filter", "<image", "<pattern", "href", "style=")


def height(x: float, y: float) -> float:
  h = 0.0
  for cx, cy, a, reach, phase in HILLS:
    angle = math.atan2(y - cy, x - cx)
    wobble = 1 + 0.16 * math.sin(3 * angle + phase) + 0.08 * math.sin(5 * angle + 2 * phase)
    d = math.hypot(x - cx, y - cy) / (reach * wobble)
    h += a * max(0.0, 1 - d)
  # A gentle ripple so no two neighbouring lines are exact copies.
  h += 0.02 * math.sin(x / 53.0 + y / 97.0) * math.cos(y / 41.0)
  return h


def isolines(level: float) -> list[list[tuple[float, float]]]:
  nx, ny = WIDTH // STEP, HEIGHT // STEP
  grid = [[height(i * STEP, j * STEP) for i in range(nx + 1)] for j in range(ny + 1)]

  def point(edge):
    (i1, j1), (i2, j2) = edge
    v1, v2 = grid[j1][i1], grid[j2][i2]
    t = (level - v1) / (v2 - v1)
    return (round((i1 + t * (i2 - i1)) * STEP, 1), round((j1 + t * (j2 - j1)) * STEP, 1))

  links: dict = {}
  for j in range(ny):
    for i in range(nx):
      corners = ((i, j), (i + 1, j), (i + 1, j + 1), (i, j + 1))
      above = [grid[c[1]][c[0]] >= level for c in corners]
      edges = [tuple(sorted((corners[k], corners[(k + 1) % 4]))) for k in range(4)]
      crossing = [edges[k] for k in range(4) if above[k] != above[(k + 1) % 4]]
      pairs = []
      if len(crossing) == 2:
        pairs.append((crossing[0], crossing[1]))
      elif len(crossing) == 4:
        centre = sum(grid[c[1]][c[0]] for c in corners) / 4 >= level
        if centre == above[0]:
          pairs += [(edges[0], edges[1]), (edges[2], edges[3])]
        else:
          pairs += [(edges[3], edges[0]), (edges[1], edges[2])]
      for a, b in pairs:
        links.setdefault(a, []).append(b)
        links.setdefault(b, []).append(a)

  lines = []
  seen = set()
  # Open lines first (start at an end with one link), then closed rings.
  starts = sorted(e for e, n in links.items() if len(n) == 1) + sorted(links)
  for start in starts:
    if start in seen:
      continue
    line, prev, cur = [start], None, start
    seen.add(start)
    while True:
      nxt = [n for n in links[cur] if n != prev and n not in seen]
      if not nxt:
        if len(line) > 2 and start in links[cur] and prev is not None:
          line.append(start)
        break
      prev, cur = cur, nxt[0]
      seen.add(cur)
      line.append(cur)
    if len(line) > 3:
      lines.append([point(e) for e in line])
  return lines


def build() -> str:
  paths = []
  xs, ys = [], []
  for level in LEVELS:
    for line in isolines(level):
      xs += [p[0] for p in line]
      ys += [p[1] for p in line]
      d = "M" + " L".join(f"{x:g} {y:g}" for x, y in line)
      paths.append(f'<path d="{d}"/>')
  pad = STROKE / 2 + MARGIN
  x0, y0 = min(xs) - pad, min(ys) - pad
  w, h = max(xs) - min(xs) + 2 * pad, max(ys) - min(ys) + 2 * pad
  return (
    '<svg xmlns="http://www.w3.org/2000/svg" '
    f'viewBox="{x0:g} {y0:g} {w:g} {h:g}">'
    f'<g fill="none" stroke="#000" stroke-width="{STROKE:g}" stroke-linejoin="round" stroke-linecap="round">'
    + "".join(paths)
    + "</g></svg>\n"
  )


def check(svg: str) -> list[str]:
  problems = [f"forbidden: {word}" for word in FORBIDDEN if word in svg]
  if re.search(r'fill="(?!none)', svg):
    problems.append("a filled shape")
  if len(svg.encode()) > 200_000:
    problems.append(f"size {len(svg.encode())} bytes > 200000")
  return problems


def main() -> int:
  svg = build()
  problems = check(svg)
  if "--check" in sys.argv:
    if not OUT.exists() or OUT.read_text() != svg:
      problems.append(f"{OUT.name} differs from what make-contours.py writes")
    for p in problems:
      print("FAIL", p)
    print("contours.svg OK" if not problems else f"{len(problems)} problem(s)")
    return 1 if problems else 0
  if problems:
    for p in problems:
      print("FAIL", p)
    return 1
  OUT.write_text(svg)
  print(f"wrote {OUT} ({len(svg.encode())} bytes, {svg.count('<path')} lines)")
  return 0


if __name__ == "__main__":
  sys.exit(main())
