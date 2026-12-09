<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the stylesheet that hands PB buttons back to the theme's colors.
 *
 * The paragraphs_bundles module ships un-layered CSS, which beats apex_theme's
 * layered button colors inside every PB paragraph. apex_form cancels it with an
 * un-layered stylesheet whose only value is `revert-layer`. Facts that keep it
 * working:
 *
 * - (a) The file is un-layered and says why.
 * - (b) Every declaration is `revert-layer` (rules 31 and 34), and exactly
 *   `background-color` and `color` are reverted.
 * - (c) Every selector sits under `.apex-page .paragraphs-bundles` (rule 12b)
 *   and none uses an ID, so an editor's ID-scoped color still wins.
 * - (d) The library exists and ApexFormHooks makes the paragraphs_bundles
 *   library depend on it.
 * - (e) PB still declares `color` and `background-color` on
 *   `.paragraphs-bundles .button` (skipped when the contrib is not checked
 *   out beside this module).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class PbButtonRevertDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The revert stylesheet, relative to the module.
   */
  private const STYLESHEET = '/css/components/apex-form-pb-button-revert.css';

  /**
   * Facts (a) to (c).
   */
  public function testItRevertsOnlyButtonColorsInsidePbOnApexPages(): void {
    $raw = $this->read(dirname(__DIR__, 3) . self::STYLESHEET);
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $raw);
    $this->assertDoesNotMatchRegularExpression('/@layer\b/', $css, 'The revert stylesheet sits in a layer; revert-layer there cannot reach PB\'s un-layered rules.');
    preg_match('#^\s*/\*.*?\*/#s', $raw, $head);
    $this->assertNotEmpty($head, 'The stylesheet has no head comment.');
    $this->assertMatchesRegularExpression('/deliberately un-?layered/i', $head[0]);

    preg_match_all('/([^{}@]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
    // Control: the scan read the rule.
    $this->assertNotEmpty($rules);
    $checked = 0;
    foreach ($rules as $rule) {
      // Media-query shells are empty once their comments are gone.
      if (trim($rule[2]) === '') {
        continue;
      }
      $checked++;
      $properties = [];
      foreach (array_filter(array_map('trim', explode(';', $rule[2]))) as $declaration) {
        [$property, $value] = array_map('trim', explode(':', $declaration, 2)) + [1 => ''];
        $this->assertSame('revert-layer', $value, sprintf('`%s` sets a value of its own (rules 31 and 34).', $declaration));
        $properties[] = $property;
      }
      sort($properties);
      $this->assertSame(['background-color', 'color'], $properties);
      foreach (preg_split('/,(?![^()]*\))/', trim((string) preg_replace('/\s+/', ' ', $rule[1]))) ?: [] as $selector) {
        $this->assertStringStartsWith('.apex-page .paragraphs-bundles ', trim($selector));
        $this->assertStringNotContainsString('#', $selector, 'An ID selector would beat the editor\'s own colors.');
      }
    }
    $this->assertSame(1, $checked, 'Expected exactly one rule with declarations.');
  }

  /**
   * Fact (d): the library exists and the hook attaches it to PB's library.
   */
  public function testTheHookDependsPbOnTheLibrary(): void {
    $module = dirname(__DIR__, 3);
    $libraries = $this->read($module . '/apex_form.libraries.yml');
    $this->assertMatchesRegularExpression('/^pb-button-revert:\R\s+css:\R\s+component:\R\s+css\/components\/apex-form-pb-button-revert\.css/m', $libraries);
    $hooks = $this->read($module . '/src/Hook/ApexFormHooks.php');
    $this->assertStringContainsString("'apex_form/pb-button-revert'", $hooks);
    $this->assertStringContainsString("\$extension === 'paragraphs_bundles'", $hooks);
  }

  /**
   * Fact (e): PB still declares what the revert cancels.
   */
  public function testPbStillDeclaresTheColors(): void {
    $base = self::requireMonorepoRoot() . '/modules/contrib/paragraphs_bundles/css/paragraphs-bundles-base.css';
    if (!is_file($base)) {
      $this->markTestSkipped('paragraphs_bundles is not checked out beside this module.');
    }
    $css = $this->read($base);
    $this->assertMatchesRegularExpression('/\.paragraphs-bundles \.button,[^{]*\{[^}]*\bcolor\s*:[^}]*\bbackground-color\s*:/s', $css, 'PB no longer sets color and background-color on .paragraphs-bundles .button; the revert is inert.');
  }

  /**
   * Reads a file, failing loudly when it is missing.
   *
   * @param string $path
   *   An absolute path.
   *
   * @return string
   *   The contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path);
    $contents = file_get_contents($path);
    $this->assertIsString($contents);
    return $contents;
  }

}
