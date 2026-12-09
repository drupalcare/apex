<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Rule 12b: under a non-APEX theme the Apex patterns page does not exist.
 *
 * The page is built on the APEX theme's tokens and the blueprint's look, as
 * /apex/blueprint is, and is refused the same way. Positive control first:
 * the same user gets 200 under apex_theme, so the 404 can only come from the
 * theme switch.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternBookNonApexThemeTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_patterns'];

  /**
   * The page is a 404 under Stark, and says why it varies.
   */
  public function testUnderANonApexThemeItIsNotFound(): void {
    $this->drupalLogin($this->drupalCreateUser(['view apex patterns']));
    $this->drupalGet('apex/patterns');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'article.apex-patterns-card');

    $this->config('system.theme')->set('default', 'stark')->save();
    $this->drupalGet('apex/patterns');
    $assert = $this->assertSession();
    $assert->statusCodeEquals(404);
    $assert->elementNotExists('css', 'article.apex-patterns-card');
    $assert->responseNotContains('apex_patterns/css/patterns-book.css');
    // The cache context that makes the answer safe to cache.
    $contexts = (string) $this->getSession()->getResponseHeader('X-Drupal-Cache-Contexts');
    self::assertStringContainsString('theme', $contexts);
  }

}
