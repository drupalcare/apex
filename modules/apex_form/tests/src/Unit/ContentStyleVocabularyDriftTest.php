<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\apex_form\Editor\ApexContentStyles;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The content style vocabulary and its stylesheet cannot drift apart.
 *
 * ApexContentStyles is the one owner of the styles an author can apply in
 * CKEditor 5 (label, element, classes). css/components/apex-form-content.css
 * paints them. Every class a style offers must have a rule, every
 * `apex-form-*` class the stylesheet paints must be offered by a style, and
 * the stylesheet reads tokens only: no hex color, no px length, every rule in
 * `@layer apex.components`, and the four required media queries.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexContentStyles::class)]
#[Group('apex_form')]
final class ContentStyleVocabularyDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * The stylesheet, relative to the module root.
   */
  private const CSS = 'css/components/apex-form-content.css';

  /**
   * Every class a style offers has a rule in the stylesheet.
   */
  public function testEveryOfferedClassIsPainted(): void {
    $painted = $this->paintedClasses();
    foreach (ApexContentStyles::classes() as $class) {
      if (isset(ApexContentStyles::THEME_CLASSES[$class])) {
        continue;
      }
      $this->assertContains($class, $painted, sprintf('Class "%s" is offered by ApexContentStyles but %s has no rule for it.', $class, self::CSS));
    }
  }

  /**
   * Every theme-owned class is used, and apex_theme still paints it.
   *
   * The stylesheet must not restate it (rule 31): a rule for it here would
   * be a second owner of the theme's pattern.
   */
  public function testThemeClassesExistInApexThemeAndAreNotRestated(): void {
    $themeCss = '';
    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
      self::requireMonorepoRoot() . '/themes/apex_theme/css',
      \FilesystemIterator::SKIP_DOTS,
    ));
    foreach ($iterator as $file) {
      if ($file instanceof \SplFileInfo && str_ends_with($file->getFilename(), '.css')) {
        $themeCss .= (string) file_get_contents($file->getPathname());
      }
    }
    $this->assertStringContainsString('.apex-page .button', $themeCss, 'Control: the scan read apex_theme\'s CSS.');

    $offered = ApexContentStyles::classes();
    $this->assertNotSame([], ApexContentStyles::THEME_CLASSES);
    foreach (ApexContentStyles::THEME_CLASSES as $class => $reason) {
      $this->assertNotSame('', $reason, $class);
      $this->assertContains($class, $offered, sprintf('THEME_CLASSES lists "%s", which no style uses.', $class));
      $this->assertMatchesRegularExpression('/\.apex-page \.' . preg_quote($class, '/') . '\b(?!-)/', $themeCss, sprintf('apex_theme no longer paints ".%s".', $class));
      $this->assertDoesNotMatchRegularExpression('/\.' . preg_quote($class, '/') . '\b(?!-)/', $this->css(), sprintf('%s restates apex_theme\'s ".%s".', self::CSS, $class));
    }
  }

  /**
   * The accessibility helper reads the callout class this file owns.
   */
  public function testHelperChecksTheCalloutClass(): void {
    $this->assertContains(ApexContentStyles::CALLOUT_CLASS, ApexContentStyles::classes());
    $js = (string) file_get_contents($this->moduleRoot() . '/js/apex-form-ckeditor5-a11y.js');
    $this->assertStringContainsString("'p." . ApexContentStyles::CALLOUT_CLASS . "'", $js);
  }

  /**
   * Every apex-form-* class the stylesheet paints is offered by a style.
   *
   * The icon classes (`apex-wysiwyg-icon*`) are outside the prefix: the
   * filter writes them and no author picks them.
   */
  public function testEveryPaintedClassIsOffered(): void {
    $offered = ApexContentStyles::classes();
    foreach ($this->paintedClasses() as $class) {
      $this->assertContains($class, $offered, sprintf('%s paints "%s", which no style in ApexContentStyles offers.', self::CSS, $class));
    }
  }

  /**
   * The vocabulary holds the nine approved styles, well-formed.
   */
  public function testVocabularyShape(): void {
    $this->assertCount(9, ApexContentStyles::STYLES);
    $labels = [];
    foreach (ApexContentStyles::STYLES as $key => $style) {
      $this->assertMatchesRegularExpression('/^[a-z_]+$/', $key);
      $this->assertContains($style['element'], ['p', 'a'], $key);
      $this->assertNotSame([], $style['classes'], $key);
      foreach ($style['classes'] as $class) {
        // Theme-owned classes are named, with a reason, in THEME_CLASSES.
        if (!isset(ApexContentStyles::THEME_CLASSES[$class])) {
          $this->assertStringStartsWith(ApexContentStyles::CLASS_PREFIX, $class, $key);
        }
        $this->assertMatchesRegularExpression('/^[a-z][a-z0-9-]*$/', $class, $key);
      }
      $labels[] = $style['label'];
    }
    $this->assertSame($labels, array_unique($labels), 'CKEditor 5 requires unique style labels (UniqueLabelInList).');
  }

  /**
   * The CKEditor 5 shape is derived from the vocabulary, never restated.
   */
  public function testCkeditorStylesDeriveFromTheVocabulary(): void {
    $styles = ApexContentStyles::ckeditor5Styles();
    $this->assertCount(count(ApexContentStyles::STYLES), $styles);
    $this->assertSame(
      ['label' => 'Callout: info', 'element' => '<p class="apex-form-callout apex-form-callout--info">'],
      $styles[1],
    );
  }

  /**
   * The stylesheet reads tokens only, inside the components layer.
   */
  public function testStylesheetReadsTokensOnly(): void {
    $css = $this->css();
    $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $css, 'Hex color literal: read a token.');
    $this->assertDoesNotMatchRegularExpression('/(?<![\w-])\d*\.?\d+px\b/', $css, 'px literal: read a token.');
    $this->assertDoesNotMatchRegularExpression('/!important/', $css);
    // No mixed text or fill colors: a mix toward the background cannot keep
    // 4.5:1 on a palette already near it (a11y audit, 2026-10-07).
    $this->assertStringNotContainsString('color-mix(', $css);
    $this->assertStringStartsWith('@layer apex.components {', ltrim($css));
    $this->assertSame(1, preg_match_all('/@layer\b/', $css), 'One layer block holds every rule.');
    // Nothing follows the layer block's closing brace: no un-layered rule.
    $this->assertSame(substr_count($css, '{'), substr_count($css, '}'));
    $this->assertMatchesRegularExpression('/\}\s*\}\s*$/', $css);
  }

  /**
   * The four media queries every APEX stylesheet carries are present.
   */
  public function testFourMediaQueries(): void {
    $css = $this->css();
    foreach ([
      '@media (prefers-reduced-motion: reduce)',
      '@media (prefers-contrast: more)',
      '@media (forced-colors: active)',
      '@media print',
    ] as $query) {
      $this->assertStringContainsString($query, $css);
    }
  }

  /**
   * The library ships the file and the front-end editor depends on it.
   */
  public function testLibraryWiring(): void {
    $libraries = Yaml::decode((string) file_get_contents($this->moduleRoot() . '/apex_form.libraries.yml'));
    $this->assertIsArray($libraries);
    $this->assertArrayHasKey(self::CSS, $libraries['content-styles']['css']['component'] ?? []);
    $this->assertSame('apex_form/content-styles', ApexContentStyles::LIBRARY);
    $this->assertContains(ApexContentStyles::LIBRARY, $libraries['ckeditor5']['dependencies'] ?? []);
  }

  /**
   * The apex-form-* classes the stylesheet paints, comments stripped.
   *
   * @return list<string>
   *   Unique class names.
   */
  private function paintedClasses(): array {
    preg_match_all('/\.(' . preg_quote(ApexContentStyles::CLASS_PREFIX, '/') . '[a-z0-9-]*)/', $this->css(), $matches);
    $classes = array_values(array_unique($matches[1]));
    $this->assertNotSame([], $classes, 'Control: the scan found no class at all.');
    return $classes;
  }

  /**
   * The stylesheet with comments removed.
   */
  private function css(): string {
    $path = $this->moduleRoot() . '/' . self::CSS;
    $this->assertFileExists($path);
    return (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($path));
  }

  /**
   * The apex_form module directory.
   */
  private function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

}
