<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the stylesheet that hands a textarea's minimum height back to the theme.
 *
 * Core's misc/components/resize.module.css sets
 * `.resize-vertical { min-height: 2em }` un-layered, which beats apex_theme's
 * layered `min-block-size: 8rem` on every resizable textarea. apex_form cancels
 * it with an un-layered stylesheet whose only value is `revert-layer`. Four
 * facts keep that working:
 *
 * - (a) The file is un-layered and its head comment says why.
 * - (b) Every declaration in it is `revert-layer` (rules 31 and 34).
 * - (c) It reverts exactly `min-height`, on `.apex-page
 *   textarea.resize-vertical` (rule 12b: nothing outside an APEX page).
 * - (d) Core still declares `min-height` on `.resize-vertical`, and the theme
 *   still declares the layered floor the revert rolls back to.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class ResizeRevertDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The revert stylesheet, relative to the module.
   */
  private const STYLESHEET = '/css/components/apex-form-resize-revert.css';

  /**
   * Facts (a) to (c): un-layered, only revert-layer, exactly the contract.
   */
  public function testItRevertsExactlyMinHeightOnApexTextareas(): void {
    $raw = $this->read(dirname(__DIR__, 3) . self::STYLESHEET);
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $raw);
    $this->assertDoesNotMatchRegularExpression('/@layer\b/', $css, 'The revert stylesheet sits in a layer; revert-layer there cannot reach core\'s un-layered rule.');
    preg_match('#^\s*/\*.*?\*/#s', $raw, $head);
    $this->assertNotEmpty($head, 'The stylesheet has no head comment.');
    $this->assertMatchesRegularExpression('/un-?layer|deliberately un/i', $head[0]);

    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
    $found = [];
    foreach ($rules as $rule) {
      $selector = trim((string) preg_replace('/\s+/', ' ', $rule[1]));
      foreach (array_filter(array_map('trim', explode(';', $rule[2]))) as $declaration) {
        [$property, $value] = array_map('trim', explode(':', $declaration, 2)) + [1 => ''];
        $this->assertSame('revert-layer', $value, sprintf('`%s { %s }` sets a value of its own (rules 31 and 34).', $selector, $declaration));
        $found[$selector][] = $property;
      }
    }
    $this->assertSame(['.apex-page textarea.resize-vertical' => ['min-height']], $found);
  }

  /**
   * Fact (d): core's rule and the theme's floor both still exist.
   *
   * Core is found by reflecting `\Drupal`, so its half runs wherever the
   * module does. apex_theme ships in the monorepo, not in this module's
   * drupal.org package, so its half reads the theme through
   * MonorepoRootTrait: after core's half has passed, it skips outside the
   * monorepo, and fails inside it when `themes/apex_theme` is missing.
   */
  public function testCoreStillDeclaresTheRuleAndTheThemeTheFloor(): void {
    $file = (new \ReflectionClass(\Drupal::class))->getFileName();
    $this->assertIsString($file);
    // core/lib/Drupal.php.
    $core = dirname($file, 2);
    $resize = $this->read($core . '/misc/components/resize.module.css');
    $this->assertMatchesRegularExpression('/\.resize-vertical\s*\{[^}]*min-height\s*:/', $resize, 'Core no longer declares min-height on .resize-vertical; the revert is inert.');

    $base = $this->read(self::requireMonorepoRoot() . '/themes/apex_theme/css/base/apex-base.css');
    $this->assertMatchesRegularExpression('/\.apex-page textarea\s*\{[^}]*min-block-size\s*:/', $base, 'apex_theme no longer gives textareas a min-block-size; revert-layer has nothing to roll back to.');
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
