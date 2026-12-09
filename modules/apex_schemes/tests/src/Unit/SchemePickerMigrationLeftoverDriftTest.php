<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins what the scheme picker's move to an SDC left behind in admin assets.
 *
 * The scheme form once used a category `<select>`, a per-category scheme
 * `<select>` and a hidden `#schemes-active-value`, synced by
 * `js/admin-schemes.js`. They left the form when the picker became the
 * `apex_schemes:picker` SDC of radio inputs; the script and its CSS would
 * otherwise stay, loading on every scheme admin page and doing nothing.
 * Static gates measure a file against itself and none asks whether anything
 * emits the selector it styles; this test does.
 *
 * Each test carries a positive control (a known-live class is found) and a
 * negative control (a fabricated class is not), so a scan that reads no files
 * fails instead of passing silently.
 *
 * @group apex_schemes
 */
#[Group('apex_schemes')]
final class SchemePickerMigrationLeftoverDriftTest extends UnitTestCase {

  /**
   * A class the form builder demonstrably emits — the positive control.
   */
  private const LIVE_CLASS = 'apex-scheme-admin-links';

  /**
   * A class nothing emits or ever will — the negative control.
   */
  private const ABSENT_CLASS = 'apex-scheme-not-a-real-class';

  /**
   * The selectors the retired legacy-sync script bound to.
   *
   * Literals, not derived: they must not come back, so nothing remains to
   * derive them from.
   *
   * `apex-color-schemes-section` is why this list is checked against CSS and
   * JS only: the form builder legitimately puts it on the `details` element it
   * returns, but its one caller, ApexSchemes ThemeSettingsSubscriber, copies
   * the children and skips '#'-prefixed keys, so the class never reaches a
   * page and no stylesheet may target it.
   *
   * @var list<string>
   */
  private const RETIRED_SELECTORS = [
    'schemes-active-value',
    'apex-scheme-category-select',
    'apex-scheme-selects',
    'apex-scheme-select',
    'apex-color-schemes-section',
  ];

  /**
   * Absolute path to the module root.
   */
  private function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * Every `.apex-*` class in the admin CSS is emitted by shipped code.
   */
  public function testEveryAdminCssClassHasAnEmitter(): void {
    $css = $this->moduleRoot() . '/css/admin/admin-schemes.css';
    $this->assertFileExists($css);

    $matches = [];
    preg_match_all(
      '/\.(apex-[a-z0-9-]+)/',
      (string) file_get_contents($css),
      $matches,
    );
    $classes = array_values(array_unique($matches[1]));

    // Control: an empty roster would vacuously pass the loop below.
    $this->assertNotEmpty($classes, 'No apex-* classes were read from ' . $css);
    $this->assertContains(self::LIVE_CLASS, $classes);

    $haystack = $this->shippedSourceText();

    // Control: the haystack can distinguish present from absent.
    $this->assertStringContainsString(self::LIVE_CLASS, $haystack);
    $this->assertStringNotContainsString(self::ABSENT_CLASS, $haystack);

    foreach ($classes as $class) {
      $this->assertStringContainsString(
        $class,
        $haystack,
        sprintf(
          'admin-schemes.css styles .%s, which no shipped PHP or Twig in '
          . 'apex_schemes emits. Either the emitter was removed and the rule '
          . 'is a leftover, or the class was renamed on one side only.',
          $class,
        ),
      );
    }
  }

  /**
   * The retired legacy-sync selectors appear in no shipped CSS or JS.
   */
  public function testTheRetiredSelectorsAreGone(): void {
    $assets = $this->shippedAssetFiles();

    // Control: an empty sweep cannot pass by reading nothing.
    $this->assertGreaterThan(3, count($assets));

    // The admin CSS documents the retired selectors in its @file header, so
    // comments are stripped first; this pair proves the strip is real.
    $documented = $this->moduleRoot() . '/css/admin/admin-schemes.css';
    $raw = (string) file_get_contents($documented);
    $this->assertStringContainsString('apex-color-schemes-section', $raw);
    $this->assertStringNotContainsString(
      'apex-color-schemes-section',
      $this->stripComments($raw),
    );

    foreach ($assets as $file) {
      $text = $this->stripComments((string) file_get_contents($file));
      foreach (self::RETIRED_SELECTORS as $selector) {
        $this->assertStringNotContainsString(
          $selector,
          $text,
          sprintf(
            '%s references "%s", a selector the picker\'s SDC migration '
            . 'retired. The form emits .apex-scheme-picker__radio-input now; '
            . 'a rule or a script bound to the old markup can never run.',
            basename($file),
            $selector,
          ),
        );
      }
    }
  }

  /**
   * The admin library is CSS only, so no dangling script can be attached.
   */
  public function testTheAdminLibraryDeclaresNoJavaScript(): void {
    $file = $this->moduleRoot() . '/apex_schemes.libraries.yml';
    $libraries = Yaml::decode((string) file_get_contents($file));

    $this->assertIsArray($libraries);
    $this->assertArrayHasKey('admin', $libraries);
    $this->assertArrayHasKey('css', $libraries['admin']);
    $this->assertArrayNotHasKey('js', $libraries['admin']);

    // Control: a library that does declare JS, so the structure is real.
    $this->assertArrayHasKey('js', $libraries['scheme-form']);
  }

  /**
   * Removes block and line comments so prose cannot be read as code.
   *
   * @param string $text
   *   File contents.
   *
   * @return string
   *   The same text with comments blanked out.
   */
  private function stripComments(string $text): string {
    $stripped = preg_replace('#/\*.*?\*/#s', ' ', $text);
    $stripped = preg_replace('#^\s*//.*$#m', ' ', (string) $stripped);

    return (string) $stripped;
  }

  /**
   * Concatenated text of every shipped PHP and Twig file in the module.
   */
  private function shippedSourceText(): string {
    $text = '';
    foreach ($this->filesUnder($this->moduleRoot(), ['php', 'module', 'twig']) as $file) {
      if (str_contains($file, '/tests/')) {
        continue;
      }
      $text .= file_get_contents($file);
    }

    return $text;
  }

  /**
   * Every shipped CSS and JS file in the module.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function shippedAssetFiles(): array {
    $files = [];
    foreach ($this->filesUnder($this->moduleRoot(), ['css', 'js']) as $file) {
      if (str_contains($file, '/tests/')) {
        continue;
      }
      $files[] = $file;
    }

    return $files;
  }

  /**
   * Lists files under a directory filtered by extension.
   *
   * @param string $root
   *   Directory to walk.
   * @param list<string> $extensions
   *   Extensions to keep, without the dot.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function filesUnder(string $root, array $extensions): array {
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );

    $files = [];
    foreach ($iterator as $item) {
      if (!$item instanceof \SplFileInfo || !$item->isFile()) {
        continue;
      }
      if (in_array($item->getExtension(), $extensions, TRUE)) {
        $files[] = $item->getPathname();
      }
    }
    sort($files);

    return $files;
  }

}
