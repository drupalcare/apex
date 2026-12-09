# Color Harmony Types Explained

Color harmony is based on the **color wheel** - a circular arrangement of colors
where the **Hue** value (0-360°) represents position on the wheel. The
ColorHarmonyGenerator uses **HSL** (Hue, Saturation, Lightness) color space to
manipulate colors mathematically.

## The 6 Harmony Types

| Type                    | Hue Rotation       | Visual Effect              |
| ----------------------- | ------------------ | -------------------------- |
| **Complementary**       | +180°              | High contrast, bold        |
| **Analogous**           | +30°, -30°         | Harmonious, calm           |
| **Triadic**             | +120°, +240°       | Balanced, colorful         |
| **Split Complementary** | +150°, +210°       | Contrast with less tension |
| **Tetradic**            | +90°, +180°, +270° | Rich, complex              |
| **Monochromatic**       | 0° (same hue)      | Unified, elegant           |

## How Each Works

### 1. Complementary - Colors opposite on the wheel

```
Base: #3366CC (blue, hue ~220°)
Complement: hue 220° + 180° = 400° → 40° (orange)
```

Creates maximum contrast. Good for call-to-action buttons.

**Use cases:**

- High-impact designs
- Call-to-action elements
- Sports and entertainment sites

### 2. Analogous - Neighboring colors (±30°)

```
Base: #3366CC (220°)
Left neighbor: 220° - 30° = 190° (cyan-ish)
Right neighbor: 220° + 30° = 250° (purple-ish)
```

Creates a soothing, cohesive feel. Common in nature.

**Use cases:**

- Nature and wellness sites
- Corporate websites seeking calm aesthetics
- Backgrounds and subtle designs

### 3. Triadic - Three evenly-spaced colors (120° apart)

```
Base: #3366CC (220°)
Second: 220° + 120° = 340° (magenta)
Third: 220° + 240° = 100° (green)
```

Balanced but colorful. Each color gets equal visual weight.

**Use cases:**

- Children's websites
- Creative portfolios
- Playful brands

### 4. Split Complementary - Near-opposites (±30° from complement)

```
Base: #3366CC (220°)
Split 1: 220° + 150° = 370° → 10° (red-orange)
Split 2: 220° + 210° = 430° → 70° (yellow-green)
```

Contrast without the harshness of direct complements.

**Use cases:**

- Beginners to color theory
- Designs needing contrast but more nuance
- Marketing materials

### 5. Tetradic - Rectangle on the wheel (90° intervals)

```
Base: #3366CC (220°)
+90°: 310° (pink)
+180°: 40° (orange)
+270°: 130° (green)
```

Four-color scheme for rich, complex designs.

**Use cases:**

- Complex websites with many sections
- E-commerce with diverse product categories
- Dashboards and data visualization

### 6. Monochromatic - Same hue, varying lightness

```
Base: #3366CC (220°, 50% lightness)
Variation 1: 220°, 65% lightness (lighter)
Variation 2: 220°, 35% lightness (darker)
```

Most cohesive. Professional and elegant.

**Use cases:**

- Minimalist designs
- Professional/corporate sites
- Single-brand focused pages

## WCAG Contrast Enforcement

The generator automatically ensures **WCAG 4.5:1 contrast ratio** between text
and backgrounds using `ensureContrast()`. If a generated color doesn't meet the
threshold, it iteratively lightens or darkens until compliance is achieved (or
falls back to pure black/white).

This is why the JavaScript generation method works without AI - it applies
established color theory mathematically while guaranteeing accessibility
compliance.

## HSL Color Space

The algorithms work in HSL (Hue, Saturation, Lightness):

- **Hue (H)**: 0-360° position on the color wheel
  - 0° = Red
  - 60° = Yellow
  - 120° = Green
  - 180° = Cyan
  - 240° = Blue
  - 300° = Magenta

- **Saturation (S)**: 0-100% color intensity
  - 0% = Gray
  - 100% = Full color

- **Lightness (L)**: 0-100% brightness
  - 0% = Black
  - 50% = Pure color
  - 100% = White

## Related Files

- `src/Service/ColorScheme/ColorHarmonyGenerator.php` - Implementation
- `src/Service/ColorScheme/ColorHarmonyGeneratorInterface.php` - Interface
- `src/Form/ColorSchemeEditForm.php` - Form integration

Harmony is **not a generation method**. It fills four of the five color
fields in from Primary, and the APEX scheme engine takes it from there. For details, see
`docs/color-scheme-system/scheme-creation-contract.html` § 6 D.
