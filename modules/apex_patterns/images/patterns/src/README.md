# Pattern drawings (script-made)

| file | written by | used by |
|---|---|---|
| `../contours.svg` | `make-contours.py` | `css/pb-sl-backdrop.css`, `pbp.image-background.contour` (CSS `mask`) |

`contours.svg` is a topographic map: contour lines of a fixed height field
(three cone-shaped hills), found by marching squares. Black strokes only, used as a mask, so
its color comes from a theme role in CSS (`--r-link`). It is decorative: it
carries no text and needs no alt text.

Never edit the SVG by hand. Change the script and run it:

```
python3 make-contours.py           # writes ../contours.svg
python3 make-contours.py --check   # exit 1 on drift or a broken rule
```

`--check` fails when the file differs from the script's output, or when the
SVG holds text, a gradient, a filter, an image, a filled shape, or is over
200 KB. The viewBox is the painted edge plus 4 px.
