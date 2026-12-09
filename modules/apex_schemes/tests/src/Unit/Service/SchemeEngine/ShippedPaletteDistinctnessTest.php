<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\apex_schemes\PaletteRole;
use Drupal\apex_schemes\Service\SchemeEngine\OklchConverter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every shipped palette has three distinguishable brand colors.
 *
 * Each seed has one job: `primary` is every heading (and the tinted ground
 * hue), `secondary` every link, `accent` every button. Near-identical seeds
 * make the heading, link and button one color, leaving a link with no visual
 * affordance, so this is a correctness test.
 *
 * Measured as an OKLCH hue angle with a chroma floor; hex distance would pass
 * three blues differing only in lightness.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class ShippedPaletteDistinctnessTest extends TestCase {

  /**
   * Smallest hue separation, in degrees, that reads as another color.
   *
   * Modest: it catches three shades of one hue without stopping a narrow
   * sector palette (government blues, healthcare teals).
   */
  private const MIN_HUE_SEPARATION = 20.0;

  /**
   * Chroma below which a seed's recorded hue is rounding noise.
   *
   * The seed `#f2f2f1` records a hue of 106 degrees, which means nothing
   * (docs/architecture/LIGHT-DARK-MIXED.md). Near-gray seeds are covered by
   * ::testBrandSeedsCarryRealColor().
   */
  private const CHROMA_FLOOR = 0.01;

  /**
   * Smallest chroma an accent may carry.
   *
   * Identity lives in the interactive paint (the accent), not the ground,
   * which sits at C 0.004-0.008; the floor is over 3x that.
   */
  private const MIN_ACCENT_CHROMA = 0.045;

  /**
   * Each brand role and the field it lands on.
   *
   * A role whose field the curator pinned never reaches `brandRole()`, so its
   * seed is exempt (`charcoal-gray` pins a navy heading and blue button 0.1
   * degrees apart on `apex_page`). The exemption is derived from the
   * template's pins, not an allowlist, which would outlive the pins.
   *
   * @var array<string, string>
   */
  private const ROLE_FIELDS = [
    'primary' => 'heading',
    'secondary' => 'link',
    'accent' => 'button_bg',
  ];

  /**
   * Every shipped template still declares all five roles.
   *
   * A curation pass that renames keys fails here rather than at generation
   * time on one scheme out of fifty.
   */
  public function testEveryTemplateDeclaresEveryRole(): void {
    foreach ($this->templates() as $file => $palette) {
      foreach (PaletteRole::keys() as $role) {
        self::assertArrayHasKey(
          $role,
          $palette,
          sprintf('%s has no "%s".', $file, $role),
        );
        self::assertMatchesRegularExpression(
          '/^#[0-9a-f]{6}$/',
          $palette[$role],
          sprintf('%s / %s is not a 6-digit lowercase hex.', $file, $role),
        );
      }
    }
  }

  /**
   * No two brand seeds are the same color.
   *
   * Measured by hue separation in OKLCH, so three shades of one blue fail
   * even though their hexes differ.
   */
  public function testTheThreeBrandSeedsAreDistinguishable(): void {
    $converter = new OklchConverter();

    foreach ($this->templates() as $file => $palette) {
      $pinned = $this->pinnedFields($file);
      $hues = [];
      foreach (array_keys(self::ROLE_FIELDS) as $role) {
        // A pinned field never reaches the deriver.
        if (in_array(self::ROLE_FIELDS[$role], $pinned, TRUE)) {
          continue;
        }
        $oklch = $converter->hexToOklch($palette[$role]);
        // A seed below the noise floor has no hue to compare.
        if ($oklch['c'] >= self::CHROMA_FLOOR) {
          $hues[$role] = $oklch['h'];
        }
      }

      foreach ($this->pairs(array_keys($hues)) as [$a, $b]) {
        $delta = abs(fmod(abs($hues[$a] - $hues[$b]) + 180, 360) - 180);
        self::assertGreaterThanOrEqual(
          self::MIN_HUE_SEPARATION,
          $delta,
          sprintf(
            '%s: %s (%s) and %s (%s) are %.1f degrees apart — the heading, '
            . 'the link and the button would read as one color.',
            $file,
            $a,
            $palette[$a],
            $b,
            $palette[$b],
            $delta,
          ),
        );
      }
    }
  }

  /**
   * The accent carries enough chroma to be the interactive paint.
   *
   * The accent is the button background on all 32 regions; a near-gray one
   * reads as a disabled control.
   */
  public function testBrandSeedsCarryRealColor(): void {
    $converter = new OklchConverter();

    foreach ($this->templates() as $file => $palette) {
      if (in_array('button_bg', $this->pinnedFields($file), TRUE)) {
        continue;
      }
      $chroma = $converter->hexToOklch($palette['accent'])['c'];
      self::assertGreaterThanOrEqual(
        self::MIN_ACCENT_CHROMA,
        $chroma,
        sprintf(
          '%s: accent %s has chroma %.3f — a gray button reads as disabled.',
          $file,
          $palette['accent'],
          $chroma,
        ),
      );
    }
  }

  /**
   * Neither neutral seed is pure gray.
   *
   * A neutral at C 0.000 has no hue for the ramps to carry.
   */
  public function testNeitherNeutralSeedIsPureGray(): void {
    $converter = new OklchConverter();

    foreach ($this->templates() as $file => $palette) {
      foreach (['ink_light', 'ink_dark'] as $role) {
        self::assertGreaterThan(
          0.0,
          $converter->hexToOklch($palette[$role])['c'],
          sprintf(
            '%s / %s is pure gray (%s); a gray nobody chose.',
            $file,
            $role,
            $palette[$role],
          ),
        );
      }
    }
  }

  /**
   * Every shipped template's palette, keyed by `category/file.yml`.
   *
   * Parsed with a regex so this stays a Unit test with no bootstrap; it
   * relies on the five keys under `curator.palette` that
   * SchemeTemplateParser enforces.
   *
   * @return array<string, array<string, string>>
   *   File label => role => hex.
   */
  private function templates(): array {
    $dir = dirname(__DIR__, 5) . '/scheme_templates';
    $files = glob($dir . '/*/*.yml');
    self::assertIsArray($files);
    self::assertGreaterThan(40, count($files), 'The catalogue shrank.');

    $out = [];
    foreach ($files as $path) {
      $source = (string) file_get_contents($path);
      preg_match_all(
        '/^\s{4}(primary|secondary|accent|ink_light|ink_dark):'
        . '\s*[\'"]?(#[0-9a-fA-F]{6})/m',
        $source,
        $matches,
        PREG_SET_ORDER,
      );

      $palette = [];
      foreach ($matches as $match) {
        $palette[$match[1]] = strtolower($match[2]);
      }

      $label = basename(dirname($path)) . '/' . basename($path);
      $out[$label] = $palette;
    }

    ksort($out);

    return $out;
  }

  /**
   * Which brand fields a template pins for itself.
   *
   * Read from the whole `curator.regions` block: a pin anywhere means the
   * seeds no longer answer the question.
   *
   * @param string $file
   *   The `category/name.yml` label.
   *
   * @return list<string>
   *   The pinned field names.
   */
  private function pinnedFields(string $file): array {
    $path = dirname(__DIR__, 5) . '/scheme_templates/' . $file;
    $source = (string) file_get_contents($path);

    $start = strpos($source, "\n  regions:");
    if ($start === FALSE) {
      return [];
    }

    $out = [];
    foreach (self::ROLE_FIELDS as $field) {
      if (preg_match('/^\s+' . preg_quote($field, '/') . ':\s*[\'"]?#/m', substr($source, $start))) {
        $out[] = $field;
      }
    }

    return $out;
  }

  /**
   * Every unordered pair from a list of keys.
   *
   * @param list<string> $keys
   *   The keys to pair.
   *
   * @return list<array{string, string}>
   *   The pairs.
   */
  private function pairs(array $keys): array {
    $out = [];
    $count = count($keys);
    for ($i = 0; $i < $count; $i++) {
      for ($j = $i + 1; $j < $count; $j++) {
        $out[] = [$keys[$i], $keys[$j]];
      }
    }

    return $out;
  }

}
