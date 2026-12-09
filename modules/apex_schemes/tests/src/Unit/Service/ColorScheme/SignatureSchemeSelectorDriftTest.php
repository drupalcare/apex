<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\ColorScheme;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * Every selector a signature stylesheet paints has to exist.
 *
 * A signature scheme is hand-authored, so nothing generates or validates its
 * selectors. Turning region ids into class names (`main_container` into
 * `.apex-main-container`) is wrong for eighteen of the thirty-two regions; the
 * real selector lives in each region's `css_selector` key and is often a
 * different shape:
 *
 * @code
 *   main_container   ->  .apex-main                      (not -main-container)
 *   content          ->  .apex-main__slot--content        (not .apex-content)
 *   sidebar_first    ->  .apex-main__slot--sidebar-1
 *   top_first        ->  .apex-top__slot--1
 *   nav_offcanvas    ->  .apex-offcanvas                  (not .apex-nav-offcanvas)
 * @endcode
 *
 * CSS does not complain about a selector that matches nothing, so the regions
 * with wrong selectors silently keep the previous colors. A generated scheme
 * cannot make this mistake (RegionsProvider hands it the selectors); only a
 * hand-written one can.
 *
 * The inner element matters too: a region in a group paints
 * `> .apex-region-slot__inner`, a standalone one `> .apex-container__inner`.
 */
#[Group('apex_schemes')]
final class SignatureSchemeSelectorDriftTest extends UnitTestCase {

  /**
   * The canonical region definitions, read from the file that owns them.
   *
   * @return array<string, array<string, mixed>>
   *   Region definitions keyed by region id.
   */
  private function regions(): array {
    // Seven levels up from this directory reaches modules/apex.
    $file = dirname(__DIR__, 7) . '/config/install/apex.regions.yml';
    self::assertFileExists($file, 'The canonical region file must exist.');

    $parsed = Yaml::parseFile($file);
    $regions = is_array($parsed['regions'] ?? NULL) ? $parsed['regions'] : $parsed;

    self::assertIsArray($regions);

    return $regions;
  }

  /**
   * Every selector the canonical regions define, plus their inner children.
   *
   * @return array<int, string>
   *   The allowed selectors.
   */
  private function allowedSelectors(): array {
    $allowed = [
      // The cascade root's companion, per
      // RegionsProvider::CASCADE_ROOT_COMPANIONS.
      '.apex-skip-link',
    ];

    foreach ($this->regions() as $id => $config) {
      if (!is_string($id) || !is_array($config)) {
        continue;
      }
      $selector = $config['css_selector']
        ?? '.' . str_replace('_', '-', $id);
      if (!is_string($selector)) {
        continue;
      }

      $allowed[] = $selector;

      $group = $config['group'] ?? NULL;
      $inner = (is_string($group) && $group !== '')
        ? ' > .apex-region-slot__inner'
        : ' > .apex-container__inner';
      $allowed[] = $selector . $inner;
    }

    return $allowed;
  }

  /**
   * No signature stylesheet paints a selector APEX never renders.
   */
  public function testEverySignatureSelectorExists(): void {
    $dir = dirname(__DIR__, 5) . '/signature_schemes';
    if (!is_dir($dir)) {
      self::markTestSkipped('No signature schemes are shipped yet.');
    }

    $files = glob($dir . '/*/*.css') ?: [];
    self::assertNotEmpty(
      $files,
      'A signature_schemes directory with no stylesheet is a packaging bug.',
    );

    $allowed = $this->allowedSelectors();
    $offenders = [];

    foreach ($files as $file) {
      $css = (string) file_get_contents($file);
      $name = basename($file);

      // Every comma-separated selector in front of a brace, normalized.
      foreach (preg_split('/\}/', $css) ?: [] as $chunk) {
        $head = explode('{', $chunk)[0] ?? '';
        if (!str_contains($head, '.apex-')) {
          continue;
        }
        foreach (explode(',', $head) as $part) {
          $sel = trim(preg_replace('/\s+/', ' ', $part) ?? '');
          // Skip at-rules, comments and anything not a class selector.
          $sel = trim(preg_replace('#/\*.*?\*/#s', '', $sel) ?? '');
          if ($sel === '' || !str_starts_with($sel, '.apex-')) {
            continue;
          }
          if (!in_array($sel, $allowed, TRUE)) {
            $offenders[] = $name . ': ' . $sel;
          }
        }
      }
    }

    self::assertSame(
      [],
      array_values(array_unique($offenders)),
      "These signature selectors match nothing APEX renders.\n"
      . "A region's selector is its `css_selector` key, NOT its id:\n"
      . "  main_container -> .apex-main, content -> .apex-main__slot--content\n"
      . "Grouped regions paint `> .apex-region-slot__inner`; standalone\n"
      . "regions paint `> .apex-container__inner`.\n"
      . implode("\n", array_unique($offenders)),
    );
  }

  /**
   * The allowed set is real, so an empty roster cannot pass by accident.
   *
   * The control: an empty allowedSelectors() would make the assertion above
   * unfalsifiable.
   */
  public function testTheAllowedSelectorRosterIsPopulated(): void {
    $allowed = $this->allowedSelectors();

    self::assertGreaterThan(60, count($allowed));
    self::assertContains('.apex-main', $allowed);
    self::assertContains('.apex-main__slot--content', $allowed);
    self::assertContains(
      '.apex-main__slot--content > .apex-region-slot__inner',
      $allowed,
    );
    self::assertContains('.apex-header > .apex-container__inner', $allowed);

    // And the shapes that caused the defect are NOT allowed.
    self::assertNotContains('.apex-main-container', $allowed);
    self::assertNotContains('.apex-content', $allowed);
    self::assertNotContains('.apex-nav-offcanvas', $allowed);
  }

}
