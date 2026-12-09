<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Style rule 14, pinned for the 36 hand-authored signature schemes.
 *
 * These files are not generated (their `.yml` sibling carries no region data),
 * so `BackgroundFirstFieldDeriver` never runs for them; a static test is the
 * only harness that reaches this family.
 *
 * On a gradient region `menu_link_bg` is `transparent`, so the fade runs
 * through the menu unbroken; on a solid region the menu takes that solid.
 * A gradient stop is not good enough: it is still a flat chip over a fade,
 * matching the backdrop at one point only.
 */
final class SignatureSchemeMenuGroundDriftTest extends TestCase {

  /**
   * The lowest number of scheme files that may exist before this is a bug.
   *
   * A floor, so a broken glob cannot read as a clean result.
   */
  private const MINIMUM_FILES = 30;

  /**
   * The lowest number of gradient regions the corpus is known to carry.
   *
   * A floor below the 214 measured, so a design edit passes but a parser that
   * finds almost nothing fails.
   */
  private const MINIMUM_GRADIENT_REGIONS = 150;

  /**
   * Every gradient region's menu ground is `transparent`.
   */
  public function testGradientRegionsPaintNoMenuGround(): void {
    $files = $this->schemeFiles();
    self::assertGreaterThanOrEqual(
      self::MINIMUM_FILES,
      count($files),
      'Found almost no signature schemes — the glob is broken, not the schemes.',
    );

    $checked = 0;
    $offenders = [];

    foreach ($files as $path) {
      foreach ($this->gradientRegions($path) as $region) {
        $checked++;
        if ($region['menu_bg'] !== 'transparent') {
          $offenders[] = sprintf(
            '%s %s paints %s over a gradient (%s); it must be transparent',
            basename($path),
            $region['selector'],
            $region['menu_bg'],
            implode(' -> ', $region['stops']),
          );
        }
      }
    }

    self::assertGreaterThanOrEqual(
      self::MINIMUM_GRADIENT_REGIONS,
      $checked,
      'Almost no gradient regions were parsed — the matcher is broken.',
    );

    self::assertSame(
      [],
      $offenders,
      "Style rule 14: a menu on a gradient region must be `transparent`, so\n"
      . "the fade runs through unbroken. A color there -- even one of the\n"
      . "gradient's own stops -- reads as a flat chip over the fade, which is\n"
      . "the implementation the maintainer rejected on 2026-09-19.\n"
      . implode("\n", array_slice($offenders, 0, 12)),
    );
  }

  /**
   * The other half of the rule: a SOLID region's menu matches it exactly.
   *
   * Separate from the test above so a failure says which half broke.
   */
  public function testSolidRegionsGiveTheMenuTheSameColorAsTheRegion(): void {
    $wrong = [];
    $checked = 0;

    foreach ($this->schemeFiles() as $path) {
      foreach ($this->solidRegions($path) as $region) {
        $checked++;
        if ($region['menu_bg'] !== $region['background']) {
          $wrong[] = sprintf(
            '%s %s background %s but menu %s',
            basename($path),
            $region['selector'],
            $region['background'],
            $region['menu_bg'],
          );
        }
      }
    }

    self::assertGreaterThan(
      100,
      $checked,
      'Almost no solid regions were parsed — the matcher is broken.',
    );
    self::assertSame([], $wrong, implode("\n", array_slice($wrong, 0, 12)));
  }

  /**
   * Positive control: the matcher catches a planted violation.
   *
   * Otherwise the tests above pass whenever the parser finds nothing.
   */
  public function testTheCheckerCatchesAPlantedViolation(): void {
    $css = <<<CSS
    .apex-nav-footer,
    .apex-nav-footer > .apex-container__inner {
      --r-menu-text: #6f6767;
      --r-menu-background: #f5f4f4;
    }

    .apex-nav-footer {
      --r-bg-nav-footer-image: linear-gradient(45deg, #fff, #ebe9e9);
      background-image: var(--r-bg-nav-footer-image);
    }
    CSS;

    $file = tempnam(sys_get_temp_dir(), 'apexscheme') . '.css';
    file_put_contents($file, $css);

    try {
      $regions = $this->gradientRegions($file);
      self::assertCount(1, $regions, 'The planted gradient region was not seen.');
      self::assertSame('#f5f4f4', $regions[0]['menu_bg']);
      self::assertNotSame(
        'transparent',
        $regions[0]['menu_bg'],
        'The planted violation must be detectable — if this passes, the '
        . 'real assertions above prove nothing.',
      );
    }
    finally {
      unlink($file);
    }
  }

  /**
   * The 36 hand-authored scheme stylesheets.
   *
   * @return array<int, string>
   *   Absolute paths.
   */
  private function schemeFiles(): array {
    $root = dirname(__DIR__, 3) . '/signature_schemes';
    $found = glob($root . '/*/*.css');

    return $found === FALSE ? [] : $found;
  }

  /**
   * Every gradient-backed region in one stylesheet.
   *
   * @param string $path
   *   The stylesheet.
   *
   * @return array<int, array{selector: string, stops: array<int, string>, menu_bg: string, menu_text: string}>
   *   One entry per gradient region that also declares menu colors.
   */
  private function gradientRegions(string $path): array {
    $css = (string) file_get_contents($path);

    $blocks = [];
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
      $selectors = array_map('trim', explode(',', trim($match[1])));
      $body = $match[2];
      if (
        preg_match('/--r-menu-text:\s*([^;]+);/', $body, $text) !== 1
        || preg_match('/--r-menu-background:\s*([^;]+);/', $body, $bg) !== 1
      ) {
        continue;
      }
      foreach ($selectors as $selector) {
        if (str_starts_with($selector, '.apex-') && !str_contains($selector, '>')) {
          $blocks[$selector] ??= [trim($text[1]), trim($bg[1])];
        }
      }
    }

    $regions = [];
    preg_match_all(
      '/--r-bg-([a-z0-9-]+)-image\s*:\s*linear-gradient\(([^)]*)\)/',
      $css,
      $gradients,
      PREG_SET_ORDER,
    );
    foreach ($gradients as $gradient) {
      $selector = '.apex-' . $gradient[1];
      if (!isset($blocks[$selector])) {
        continue;
      }
      $stops = array_values(array_filter(
        array_map('trim', array_slice(explode(',', $gradient[2]), 1)),
        static fn (string $s): bool => preg_match('/^#[0-9a-fA-F]{3,8}$/', $s) === 1,
      ));
      if (count($stops) < 2) {
        continue;
      }
      [$menuText, $menuBg] = $blocks[$selector];
      $regions[] = [
        'selector' => $selector,
        'stops' => $stops,
        'menu_bg' => $menuBg,
        'menu_text' => $menuText,
      ];
    }

    return $regions;
  }

  /**
   * Every region in one stylesheet whose background is NOT a gradient.
   *
   * @param string $path
   *   The stylesheet.
   *
   * @return array<int, array{selector: string, background: string, menu_bg: string}>
   *   One entry per solid region that declares both values.
   */
  private function solidRegions(string $path): array {
    $css = (string) file_get_contents($path);

    $gradients = [];
    preg_match_all(
      '/--r-bg-([a-z0-9-]+)-image\s*:\s*linear-gradient/',
      $css,
      $matches,
    );
    foreach ($matches[1] as $region) {
      $gradients['.apex-' . $region] = TRUE;
    }

    $regions = [];
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $blocks, PREG_SET_ORDER);
    foreach ($blocks as $block) {
      $body = $block[2];
      if (
        preg_match('/--r-background:\s*([^;]+);/', $body, $bg) !== 1
        || preg_match('/--r-menu-background:\s*([^;]+);/', $body, $menu) !== 1
      ) {
        continue;
      }
      foreach (array_map('trim', explode(',', trim($block[1]))) as $selector) {
        if (
          !str_starts_with($selector, '.apex-')
          || str_contains($selector, '>')
          || isset($gradients[$selector])
        ) {
          continue;
        }
        $regions[] = [
          'selector' => $selector,
          'background' => trim($bg[1]),
          'menu_bg' => trim($menu[1]),
        ];
      }
    }

    return $regions;
  }

}
