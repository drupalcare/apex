<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use Drupal\apex_menu\ApexMenuDefaults;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The reveal ceiling has one owner, and both ends of its channel agree.
 *
 * `ApexMenuDefaults::MAX_DURATION_MS` owns the ceiling (`mega` => 800,
 * everything else 400); `ApexMenuBlock` emits it per block as
 * `#animation_max_duration`, `ApexMenuHooks` hands it to the template, and the
 * template writes `data-animation-max-duration`. Two things remain unpinned
 * by the wiring:
 *
 * 1. The JS `defaultAnimationConfig.maxDuration` restates 400, the value
 *    `MAX_DURATION_MS_DEFAULT` owns. JavaScript cannot read a PHP constant, so
 *    the copy can only be pinned. (`minDuration` and `clickDelay` are
 *    deliberately JS-owned: they are not settings.)
 * 2. The template writes `data-animation-max-duration` and the JS reads
 *    `dataset.animationMaxDuration` (the HTML-to-DOM casing rule). Renaming
 *    either end makes `positiveInt(undefined)` return null and the JS fall
 *    back to 400, so every mega panel silently loses its 800ms ceiling. No
 *    lint compares a Twig attribute to a dataset key.
 *
 * Both assertions carry a control, because a regex that matches nothing and a
 * file that genuinely disagrees give the same empty result.
 *
 * @package Drupal\Tests\apex_menu\Unit
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
final class MenuAnimationCeilingDriftTest extends UnitTestCase {

  /**
   * The JS fallback ceiling equals the constant that owns it.
   */
  public function testTheJsFallbackCeilingMatchesTheOwningConstant(): void {
    $js = self::read('js/components/apex-menu-utils.js');

    $matched = preg_match(
      '/maxDuration:\s*(\d+)\s*,/',
      $js,
      $found,
    );

    // Control: a rename in the JS would otherwise pass by finding nothing.
    self::assertSame(
      1,
      $matched,
      'No numeric "maxDuration:" default was found in apex-menu-utils.js, so '
      . 'this test is comparing nothing. Find where the fallback moved.',
    );

    self::assertSame(
      ApexMenuDefaults::MAX_DURATION_MS_DEFAULT,
      (int) $found[1],
      'The JS fallback ceiling and MAX_DURATION_MS_DEFAULT disagree. A nav '
      . 'rendered without the data attribute would then animate to a ceiling '
      . 'no PHP layer declares.',
    );
  }

  /**
   * The attribute the template writes is the one the JS reads.
   */
  public function testTheTemplateAttributeIsTheDatasetKeyTheJsReads(): void {
    $twig = self::read('templates/block--apex-menu-block.html.twig');
    $js = self::read('js/components/apex-menu-utils.js');

    self::assertStringContainsString(
      'data-animation-max-duration=',
      $twig,
      'The template no longer writes the ceiling attribute, so the JS can '
      . 'only ever use its own fallback and the per-type ceiling is dead.',
    );

    self::assertStringContainsString(
      'dataset.animationMaxDuration',
      $js,
      'The JS no longer reads the ceiling attribute the template writes. '
      . 'Both ends must move together or the channel silently goes quiet.',
    );
  }

  /**
   * A mega menu really does get a different ceiling from everything else.
   *
   * The negative half matters more: if maxDuration() returned one value for
   * every type, both assertions above would still pass.
   */
  public function testMegaTakesItsOwnCeilingAndOthersTakeTheDefault(): void {
    self::assertSame(800, ApexMenuDefaults::maxDuration('mega'));
    self::assertSame(
      ApexMenuDefaults::MAX_DURATION_MS_DEFAULT,
      ApexMenuDefaults::maxDuration('standard'),
    );
    self::assertNotSame(
      ApexMenuDefaults::maxDuration('mega'),
      ApexMenuDefaults::maxDuration('standard'),
      'Every menu type now shares one ceiling, so the per-type rule this '
      . 'channel exists to carry has quietly been removed.',
    );
  }

  /**
   * Reads a file from the module root.
   *
   * @param string $relative
   *   Path below the module directory.
   *
   * @return string
   *   The file contents.
   */
  private static function read(string $relative): string {
    $path = dirname(__DIR__, 3) . '/' . $relative;
    self::assertFileExists($path);

    return (string) file_get_contents($path);
  }

}
