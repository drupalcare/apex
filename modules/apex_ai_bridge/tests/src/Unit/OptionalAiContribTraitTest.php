<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Unit;

use Drupal\Tests\apex_ai_bridge\Traits\OptionalAiContribTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\SkippedWithMessageException;

/**
 * The skip helper can tell an installed module from an absent one.
 *
 * The failure mode of `OptionalAiContribTrait` is a skip, and a skip is green:
 * if its discovery stops seeing modules (wrong root, undefined DRUPAL_ROOT,
 * changed core API) every class using it skips and passes. A
 * `dirname(__DIR__, 7)` depth once did exactly that on real
 * `web/modules/contrib/` installs; both copies now use core's
 * `ExtensionDiscovery`.
 *
 * The pair is the instrument: a positive case that must not skip and a
 * negative that must, since discovery returning everything satisfies only the
 * first and returning nothing satisfies only the second.
 *
 * @package Drupal\Tests\apex_ai_bridge\Unit
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_bridge')]
final class OptionalAiContribTraitTest extends UnitTestCase {

  use OptionalAiContribTrait;

  /**
   * A module that is plainly on disk does not cause a skip.
   */
  public function testAnInstalledModuleDoesNotSkip(): void {
    // The catch is the whole test: called bare, a blind discovery just skips
    // this test, and a skipped test is green.
    try {
      $this->skipWithoutOptionalContrib(['apex_ai_bridge']);
    }
    catch (SkippedWithMessageException $e) {
      self::fail(sprintf(
        'The helper reports %s as not installed, so its discovery is blind: '
        . 'every class using it will skip on a real site and never go red. '
        . 'Reported: %s',
        'apex_ai_bridge',
        $e->getMessage(),
      ));
    }

    self::assertTrue(TRUE, 'The helper saw the module it ships in.');
  }

  /**
   * A module that does not exist causes a skip naming it.
   */
  public function testAnAbsentModuleSkips(): void {
    try {
      $this->skipWithoutOptionalContrib(['apex_no_such_module_exists']);
    }
    catch (SkippedWithMessageException $e) {
      self::assertStringContainsString(
        'apex_no_such_module_exists',
        $e->getMessage(),
      );

      return;
    }

    self::fail(
      'The helper did not skip for a module that does not exist, so its '
      . 'discovery matches everything and the guard is inert.',
    );
  }

}
