<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The debug overlay attaches under a non-APEX theme when the flag is set.
 *
 * `ApexResponsiveImageHooks::pageAttachments()` is listed in
 * `CoreTemplateHooksAreThemeGuardedTest::DELIBERATELY_THEME_AGNOSTIC`: the
 * formatter it debugs renders under any theme
 * (ResponsiveImageFormatterRenderTest runs under stark), so the overlay must
 * too. This test is the evidence for that entry; if the overlay ever needs an
 * APEX theme it goes red and the entry must move to a guard.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_responsive_image')]
#[RunTestsInSeparateProcesses]
final class ResponsiveImageDebugUnderStarkTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_responsive_image'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The debug library's script, as it appears in the page.
   */
  private const DEBUG_JS = 'js/apex-ri-debug.js';

  /**
   * Under stark the overlay follows the state flag, in both directions.
   *
   * The flag-off half is the control: a page that never attaches the script
   * would pass the flag-on half only if the assertion were broken.
   */
  public function testTheDebugOverlayFollowsTheFlagUnderStark(): void {
    $assert = $this->assertSession();

    $this->drupalGet('user/login');
    $assert->statusCodeEquals(200);
    $assert->responseNotContains(self::DEBUG_JS);

    $this->container->get('state')->set('apex_responsive_image.debug', TRUE);
    // The decided contract (Plan B, B6 item 7): the flag carries no cache
    // metadata, and a toggle is followed by a cache rebuild (`drush cr`).
    $this->rebuildAll();

    $this->drupalGet('user/login');
    $assert->statusCodeEquals(200);
    $assert->responseContains(self::DEBUG_JS);
  }

}
