<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Core CSS this theme drops must stay dropped, and stay covered.
 *
 * Core's component stylesheets are un-layered while every APEX stylesheet
 * lives in an `@layer`, and CSS Cascade 5 compares layer rank before
 * specificity, so an un-layered core declaration beats any APEX rule
 * (`.progress__bar { width: 3% }`, `background-color: #000`,
 * `.password-strength__meter`, `.password-strength__indicator`).
 * `libraries-override` removes the file instead of out-shouting it:
 * `!important` is a hammer the next person has to out-hammer, and
 * un-layering an APEX rule would put it above every module's layered CSS.
 *
 * Dropping a file means APEX owns every selector it carried, so both halves
 * are pinned: the override must still be declared, and our CSS must still
 * declare every selector the dropped file declares.
 *
 * Deliberately not covered (written down by a person, since "covered another
 * way" and "forgotten" look identical to a scanner):
 *
 * - `.password-confirm-match`: no producer anywhere in core.
 * - `[dir="rtl"] .progress__description` / `__percentage`: core flips a
 *   `float` for RTL; APEX uses no floats and logical properties elsewhere.
 * - `.progress--small .progress__track` / `.progress__bar`: core fixed 7px on
 *   both; APEX overrides `--apex-progress-height` once on `.progress--small`
 *   and the bar is `block-size: 100%` of the track.
 * - `[dir="rtl"] .vertical-tabs`, `__menu` and `__menu-item.is-selected`:
 *   core flips physical margins, floats and borders; APEX lays the tabs out
 *   with flex and logical properties.
 * - `.vertical-tabs__pane` and `.vertical-tabs__pane > summary`: the same
 *   elements as APEX's `.vertical-tabs__panes > details` (core's
 *   misc/vertical-tabs.js:72 converts `> details` of the panes wrapper, and
 *   :101 adds the class).
 * - `.vertical-tabs__menu-item.is-selected` and its `__menu-item-title`:
 *   core's white item and `#000` title are bug 6d (dark on dark). APEX
 *   paints the selected link `--r-background` under the `--r-text` every
 *   tab link carries, and the title inherits that.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class DroppedCoreCssIsCoveredDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Dropped core stylesheet => APEX stylesheets that must cover it.
   *
   * @var array<string, list<string>>
   */
  private const DROPPED = [
    'core/misc/components/progress.module.css' => [
      'themes/apex_theme/css/components/progress-bar.css',
    ],
    'core/modules/user/css/user.module.css' => [
      'modules/apex/modules/apex_form/css/components/apex-form-elements.css',
    ],
    'core/misc/vertical-tabs.css' => [
      'modules/apex/modules/apex_form/css/components/apex-form-elements.css',
    ],
  ];

  /**
   * Selectors knowingly not carried over, with the reason.
   *
   * @var array<string, string>
   */
  private const NOT_CARRIED = [
    '.password-confirm-match' => 'no producer anywhere in core; dead CSS',
    '[dir="rtl"] .progress__description' => 'core flips a float; APEX uses no floats',
    '[dir="rtl"] .progress__percentage' => 'core flips a float; APEX uses no floats',
    '.progress--small .progress__track' => 'covered by the --apex-progress-height override',
    '.progress--small .progress__bar' => 'covered by the --apex-progress-height override',
    '[dir="rtl"] .vertical-tabs' => 'core flips a physical margin; APEX uses flex and logical properties',
    '[dir="rtl"] .vertical-tabs__menu' => 'core flips a float; APEX uses flex and logical properties',
    '[dir="rtl"] .vertical-tabs__menu-item.is-selected' => 'core flips a physical border; APEX uses logical properties',
    '.vertical-tabs__pane' => 'the same element as .vertical-tabs__panes > details (core vertical-tabs.js:72, :101)',
    '.vertical-tabs__pane > summary' => 'the same element as .vertical-tabs__panes > details > summary (core vertical-tabs.js:72, :101)',
    '.vertical-tabs__menu-item.is-selected' => 'core\'s white item is bug 6d; APEX paints the selected link',
    '.vertical-tabs__menu-item.is-selected .vertical-tabs__menu-item-title' => 'core\'s #000 is bug 6d; the title inherits its link\'s --r-text (apex-form-elements.css)',
  ];

  /**
   * The library keys that must still be overridden.
   *
   * @var list<string>
   */
  private const OVERRIDDEN_LIBRARIES = [
    'core/drupal.progress',
    'user/drupal.user',
    'core/drupal.vertical-tabs',
  ];

  /**
   * The theme still declares every override.
   */
  public function testTheOverridesAreStillDeclared(): void {
    $info = $this->read('themes/apex_theme/apex_theme.info.yml');

    $this->assertStringContainsString(
      'libraries-override:',
      $info,
      'apex_theme.info.yml no longer overrides any core library. Core\'s '
      . 'un-layered component CSS is back, and it beats every APEX token.',
    );

    foreach (self::OVERRIDDEN_LIBRARIES as $library) {
      $this->assertStringContainsString(
        $library . ':',
        $info,
        sprintf('The override for `%s` is gone from the theme info.', $library),
      );
    }

    foreach (array_keys(self::DROPPED) as $file) {
      $needle = $this->libraryRelative($file) . ': false';
      $this->assertStringContainsString(
        $needle,
        $info,
        sprintf('`%s` is no longer dropped. See this test\'s docblock.', $file),
      );
    }
  }

  /**
   * Every selector in a dropped file is declared by APEX CSS.
   */
  public function testApexCoversEverySelectorItTookOver(): void {
    $missing = [];

    foreach (self::DROPPED as $coreFile => $apexFiles) {
      $coreSelectors = $this->selectorsIn($this->read($coreFile));
      $this->assertNotEmpty(
        $coreSelectors,
        sprintf('Read no selectors at all from %s — check the path.', $coreFile),
      );

      $ours = '';
      foreach ($apexFiles as $apexFile) {
        $ours .= $this->read($apexFile);
      }
      $oursSelectors = $this->selectorsIn($ours);

      foreach ($coreSelectors as $selector) {
        if (isset(self::NOT_CARRIED[$selector])) {
          continue;
        }
        if (!in_array($selector, $oursSelectors, TRUE)) {
          $missing[] = $selector . '  (was in ' . $coreFile . ')';
        }
      }
    }

    $this->assertSame(
      [],
      $missing,
      "APEX dropped a core stylesheet and stopped covering part of it:\n\n"
      . implode("\n", $missing)
      . "\n\nEither restyle these selectors in the APEX file that took the "
      . 'file over, or add them to ::NOT_CARRIED with a measured reason.',
    );
  }

  /**
   * The exclusion list cannot rot into a blanket exemption.
   */
  public function testEveryExclusionStillMatchesSomethingInCore(): void {
    $all = '';
    foreach (array_keys(self::DROPPED) as $file) {
      $all .= $this->read($file);
    }
    $selectors = $this->selectorsIn($all);

    foreach (self::NOT_CARRIED as $selector => $reason) {
      $this->assertContains(
        $selector,
        $selectors,
        sprintf(
          'Nothing in the dropped core files declares `%s` any more, so the '
          . 'exclusion ("%s") is stale. Remove it rather than leaving a hole.',
          $selector,
          $reason,
        ),
      );
    }
  }

  /**
   * The selector reader finds what is there and nothing that is not.
   */
  public function testTheSelectorReaderWorks(): void {
    $css = <<<'CSS'
    /* .commented-out { color: red } */
    .real-one,
    .real-two > span {
      color: red;
    }
    @media print {
      .inside-a-media-query { color: blue; }
    }
    CSS;
    $found = $this->selectorsIn($css);

    $this->assertContains('.real-one', $found);
    $this->assertContains('.real-two > span', $found);
    $this->assertContains('.inside-a-media-query', $found);
    $this->assertNotContains(
      '.commented-out',
      $found,
      'A selector inside a comment is not a declaration. A reader that counts '
      . 'comments would let a file pass on documentation alone — the exact '
      . 'trap DefaultTriggerBindingDriftTest hit on 2026-09-12.',
    );
  }

  /**
   * Extracts the selectors a stylesheet declares.
   *
   * @param string $css
   *   Stylesheet source.
   *
   * @return list<string>
   *   Whitespace-normalized selectors, deduplicated.
   */
  private function selectorsIn(string $css): array {
    $css = (string) preg_replace('#/\*.*?\*/#s', ' ', $css);
    $found = [];
    preg_match_all('/([^{}]+)\{[^{}]*\}/s', $css, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
      foreach (explode(',', $match[1]) as $selector) {
        $selector = trim((string) preg_replace('/\s+/', ' ', $selector));
        // Skip at-rule preludes: they are not selectors.
        if ($selector === '' || str_starts_with($selector, '@')) {
          continue;
        }
        $found[] = $selector;
      }
    }

    return array_values(array_unique($found));
  }

  /**
   * The path as a library declares it, relative to its extension.
   *
   * @param string $path
   *   A repo-relative path to a core stylesheet.
   *
   * @return string
   *   The trailing path a `libraries-override` entry uses.
   */
  private function libraryRelative(string $path): string {
    if (str_starts_with($path, 'core/modules/user/')) {
      return substr($path, strlen('core/modules/user/'));
    }

    return substr($path, strlen('core/'));
  }

  /**
   * Reads a repo-relative file.
   *
   * @param string $relative
   *   Path from the repository root.
   *
   * @return string
   *   File contents.
   */
  private function read(string $relative): string {
    $path = self::requireMonorepoRoot() . '/' . $relative;
    $this->assertFileExists($path, 'Expected to grade ' . $relative);

    return (string) file_get_contents($path);
  }

}
