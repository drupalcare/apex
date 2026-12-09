# Sample pictures

Six abstract pictures that fill the image slots of every pattern on the pattern
library pages. They are generated, never edited by hand:

- Source: `scripts/make-sample-pictures.py` (deterministic: fixed shapes, fixed
  dither seed). Change a composition there and rerun it.
- Check: `scripts/check-sample-pictures.py` fails when a file is missing, is
  not a JPEG, or is not the size recorded in the generator.
  `--self-test` proves the check goes red.
- List of files, alt text and aspect: `data/samples.json` (`images`).

All six use only the APEX brand family (the fills of `images/brand/apex-logo.svg`:
navy `#011D3E`, `#052853`, blue `#1A72ED`, teal `#20B8CD`) and two light
neutrals (`#F6F8FA`, `#E6ECF2`). No text, people, faces or logos. Each has one
focal group of shapes and a large calm light area where a caption can sit.

| File | Size | Aspect | What it shows |
|---|---|---|---|
| `sample-landscape-1.jpg` | 1600x900 | 16:9 | Light ground; on the right a teal-to-blue circle overlapped by a smaller blue-to-navy circle, a thin blue arc over them, and a broad navy dome along the bottom, highest under the circles. Calm top-left half. |
| `sample-landscape-2.jpg` | 1680x720 | 21:9 | An abstract horizon: two broad navy and blue hill curves along the bottom, a pale-to-teal disc with a faint blue ring rising behind them on the right. Calm sky across the top left. |
| `sample-detail-1.jpg` | 1200x900 | 4:3 | Two stacked rounded blocks turned 12 degrees (navy below, blue-to-teal above) and a small teal disc, in the lower right. Calm top left. |
| `sample-square-1.jpg` | 1000x1000 | 1:1 | Four concentric quarter circles from the bottom-right corner (navy, deep navy, blue, teal) inside a faint blue arc. Calm top left. |
| `sample-portrait-1.jpg` | 750x1000 | 3:4 | A tall blue-to-navy arch rising from the bottom, a smaller navy arch inside it, a teal disc behind its top right. Calm top third. |
| `sample-portrait-2.jpg` | 1440x1920 | 3:4 | Hexagon grid with large translucent hexagons on the right (generated, seed by position). |
| `sample-portrait-3.jpg` | 1440x1920 | 3:4 | Bubbles with highlights, clustered on the right. |
| `sample-landscape-3.jpg` | 1920x1080 | 16:9 | Hexagon grid with large translucent hexagons on the right. |
| `sample-person-1.jpg` | 1000x1000 | 1:1 | Two overlapping circles near the center (teal upper left, blue lower right) with their overlap in navy, on a soft teal halo. Abstract stand-in for a person; crops well to a round avatar. |

## Where they are used

- On install, `apex_patterns_install()` copies every file listed in
  `data/samples.json` to `public://apex-patterns/samples/` as permanent files.
  A site may replace those copies with its own photos under the same names.
- `SampleContent::image()` picks one by the aspect a pattern slot asks for
  (16:9, 21:9, 4:3, 1:1, 3:4), rotating among files of that aspect.
- `ComponentSampleBuilder::fieldSample()` prefers `sample-person-1.jpg` for the
  image field sample (image style `apex_ri_card_sm`); 1:1 slots otherwise rotate
  between it and `sample-square-1.jpg`.

Changing the files here does not change a site that already has the module
installed: its copies in `public://apex-patterns/samples/` stay until they are
replaced (reinstall, or copy the files over) and its image style derivatives
are flushed.
