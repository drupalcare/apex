<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit\Service\Animation;

use Drupal\apex_animation\Service\Animation\AnimationLibraryBuilder;
use Drupal\apex_animation\Service\Animation\AnimationOptionsProviderInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the dynamic animation library definitions.
 *
 * These are pure builders (no injected services); every asset path,
 * weight, dependency, and library key is asserted exactly.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(AnimationLibraryBuilder::class)]
#[Group('apex_animation')]
final class AnimationLibraryBuilderTest extends UnitTestCase {

  /**
   * The builder under test.
   */
  private AnimationLibraryBuilder $builder;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->builder = new AnimationLibraryBuilder();
  }

  /**
   * A gradient library points at its CSS file and depends on the base.
   */
  public function testBuildGradientLibrary(): void {
    $this->assertSame(
      [
        'css' => [
          'component' => [
            'assets/css/gradients/aurora-wave.css' => ['apex_weight' => 101],
          ],
        ],
        'dependencies' => ['apex_animation/text-animation-base'],
      ],
      $this->builder->buildGradientLibrary('aurora-wave'),
    );
  }

  /**
   * The text-animation base library carries the shared CSS at weight 100.
   */
  public function testBuildTextAnimationBaseLibrary(): void {
    $this->assertSame(
      [
        'css' => [
          'component' => [
            'assets/css/text-animation-base.css' => ['apex_weight' => 100],
          ],
        ],
      ],
      $this->builder->buildTextAnimationBaseLibrary(),
    );
  }

  /**
   * The page-load library is a theme-group CSS at weight 900.
   */
  public function testBuildPageLoadLibrary(): void {
    $this->assertSame(
      [
        'css' => [
          'theme' => [
            'assets/css/page-load.css' => ['apex_weight' => 900],
          ],
        ],
      ],
      $this->builder->buildPageLoadLibrary(),
    );
  }

  /**
   * The region-border library declares where var(--r-border) comes from.
   *
   * `region-border.css` is the only file in this module consuming that
   * variable and it declared no dependencies at all. It never broke, because
   * apex_theme is a required dependency and its variables load regardless —
   * which is precisely why the omission would have stayed invisible until load
   * order changed. Six sibling modules declare exactly this.
   */
  public function testBuildRegionBorderLibraryDeclaresItsVariableSource(): void {
    $this->assertSame(
      [
        'css' => [
          'component' => [
            'assets/css/region-border.css' => ['apex_weight' => 100],
          ],
        ],
        'dependencies' => [
          'apex_theme/variables-regions',
        ],
      ],
      $this->builder->buildRegionBorderLibrary(),
    );
  }

  /**
   * The scroll-opacity library is footer JS with core dependencies.
   *
   * It is a Drupal behavior, so it runs after the DOM is ready either way;
   * loading it in <head> only pulled core/drupal, drupalSettings and once
   * into the head.
   */
  public function testBuildScrollOpacityLibrary(): void {
    $this->assertSame(
      [
        // ⭐ THE STYLESHEET IS NOT DECORATION -- IT IS THE FIX FOR A REPORTED
        // BUG, added 2026-09-09. The fade writes inline `opacity` on every
        // region slot; when the live color panel takes the page's scroll into
        // `.apex-color-preview`, window.scrollY collapses and the fade drives
        // those slots to 0 with no way back. This CSS is the only thing that
        // can outrank an inline declaration, so if it stops shipping with the
        // JS the bug returns silently. Pinned here AND in
        // ColorPanelSuspendContractDriftTest.
        'css' => [
          'theme' => [
            'assets/css/scroll-opacity.css' => [],
          ],
        ],
        'js' => [
          'assets/js/scroll-opacity.js' => [],
        ],
        'dependencies' => [
          'core/drupal',
          'core/once',
          'core/drupalSettings',
        ],
      ],
      $this->builder->buildScrollOpacityLibrary(),
    );
  }

  /**
   * BuildAllLibraries emits one base + 24 gradients + 5 extras = 30 keys.
   */
  public function testBuildAllLibrariesKeysAndCount(): void {
    $libraries = $this->builder->buildAllLibraries();

    // 1 base + 24 gradient types + region-border/hover + page-load +
    // scroll-opacity + view-transitions.
    $this->assertCount(30, $libraries);
    $this->assertCount(
      24,
      AnimationOptionsProviderInterface::ANIMATION_TYPES,
    );

    // Fixed keys are all present.
    foreach ([
      'text-animation-base',
      'region-border',
      'region-hover',
      'page-load',
      'scroll-opacity',
      'view-transitions',
    ] as $key) {
      $this->assertArrayHasKey($key, $libraries);
    }

    // A representative gradient key resolves to its own builder output.
    $this->assertSame(
      $this->builder->buildGradientLibrary('zen-rotation'),
      $libraries['gradient-zen-rotation'],
    );
  }

  /**
   * Every gradient stylesheet on disk is registered in ANIMATION_TYPES.
   *
   * The other direction *used* to be covered by `AnimationPageOutputTest::
   * testEveryDeclaredGradientHasAStylesheet()`, which this same commit
   * removed — see the note at the foot of this docblock. Both directions now
   * live here. This is the half nothing ever measured: a `.css` file added to
   * `assets/css/gradients/` and not added to the constant is built into no
   * library, offered in neither select, and reachable by nothing. It ships in
   * the tarball, renders nowhere, and no gate notices — PHPCS and stylelint
   * are per-file and neither asks who references the file.
   *
   * That is the module's own defect class turned inside out: not a control
   * that does nothing, but an asset no control can reach. Adding a gradient
   * means editing two places, which is precisely the shape that drifts.
   *
   * IT ALSO SUBSUMES A FUNCTIONAL TEST, and that is why one was removed in
   * the same commit.
   * `AnimationPageOutputTest::testEveryDeclaredGradientHasAStylesheet()`
   * asserted the constant-to-file direction from inside a full site install —
   * 6.5 minutes of gate for a filesystem fact that costs microseconds here,
   * which is exactly what STAGE-2-CHECKLIST.md § S2-D4 forbids. The
   * `assertSame()` below is strictly stronger: it covers that direction and the
   * file-to-constant one the Functional test could not see.
   */
  public function testEveryGradientStylesheetIsRegistered(): void {
    $dir = __DIR__ . '/../../../../../assets/css/gradients';
    self::assertDirectoryExists(
      $dir,
      'The gradient directory moved, so this assertion would pass by '
      . 'scanning nothing.',
    );

    $files = glob($dir . '/*.css');
    self::assertNotEmpty(
      $files,
      'No gradient stylesheets were found, so the comparison below is '
      . 'between two empty sets.',
    );

    $onDisk = array_map(
      static fn (string $path): string => basename($path, '.css'),
      $files,
    );
    sort($onDisk);

    $declared = AnimationOptionsProviderInterface::ANIMATION_TYPES;
    sort($declared);

    self::assertSame(
      $declared,
      $onDisk,
      'The gradient stylesheets on disk and ANIMATION_TYPES disagree. A file '
      . 'with no constant entry is unreachable dead weight in the tarball; a '
      . 'constant entry with no file is a select option that 404s its CSS.',
    );
  }

  /**
   * The path cssAlter() matches on is the path this builder emits.
   *
   * TWO RUNTIME FILES STATE ONE PATH, and one of them tests the other's
   * output with `str_contains()`:
   *
   * - `AnimationLibraryBuilder::buildPageLoadLibrary()` emits
   *   `assets/css/page-load.css` as the library's CSS key.
   * - `ApexAnimationHooks::cssAlter()` matches
   *   `'apex_animation/assets/css/page-load.css'` against `$item['data']` and,
   *   on a hit, sets `group = CSS_AGGREGATE_THEME` and `weight = 900`.
   *
   * WHY IT IS PINNED, and why the module's Stage 2 walk was wrong to call it
   * un-driftable. That walk's first "not worth pinning" row said
   * `getAssetsPath()` has *"one statement, one class of readers, all inside
   * the same file — nothing can drift"*. It has two readers in two files, and
   * `getAssetsPath()` is on the **public** AnimationLibraryBuilderInterface,
   * so "today's call sites" is not the contract.
   *
   * WHAT DRIFT COSTS, which is the part no other assertion covers. The
   * realistic falsification is not deleting `cssAlter()` — Stage 1's Q-1
   * proved it load-bearing against `LibraryDiscoveryParser.php:233`, where a
   * **module's** CSS is `CSS_AGGREGATE_DEFAULT` whatever its library declares.
   * It is the path moving. `str_contains()` then silently stops matching, the
   * page-load stylesheet silently loses `CSS_AGGREGATE_THEME`, and it loads
   * **before** `apex_theme`'s CSS site-wide. Nothing throws, no gate reddens,
   * and the only symptom is a cascade order nobody is looking at.
   *
   * One side is DERIVED (a real call to the builder), the other READ from the
   * hook's source. Neither is restated here, so this cannot become a third
   * copy of the fact it guards.
   */
  public function testTheCssAlterPathMatchesTheLibraryItModifies(): void {
    $library = $this->builder->buildPageLoadLibrary();
    $emitted = array_key_first($library['css']['theme']);

    $hook = __DIR__ . '/../../../../../src/Hook/ApexAnimationHooks.php';
    self::assertFileExists(
      $hook,
      'The hook moved, so this assertion would pass by scanning nothing.',
    );
    $php = (string) file_get_contents($hook);

    preg_match(
      "/str_contains\\(\\s*\\\$item\\['data'\\]\\s*,\\s*'([^']+)'/",
      $php,
      $match,
    );

    // The control: prove the scan found the literal before reasoning about
    // it. An empty capture and a drifted path are the same empty string.
    self::assertNotEmpty(
      $match,
      'No str_contains() path literal was found in cssAlter(). Either the '
      . 'match moved to another construct — in which case this test needs '
      . 'rewriting, not deleting — or the scan is broken.',
    );

    self::assertStringContainsString(
      (string) $emitted,
      $match[1],
      sprintf(
        'cssAlter() matches on "%s" but buildPageLoadLibrary() emits "%s". '
        . 'The match silently stops firing, the page-load stylesheet loses '
        . 'CSS_AGGREGATE_THEME, and it loads before apex_theme site-wide.',
        $match[1],
        $emitted,
      ),
    );
  }

}
