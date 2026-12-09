<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_tabs\Unit;

use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_tabs\Hook\ApexTabsHooks;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Both local-task hooks stand down under a non-APEX theme.
 *
 * This is a Unit test because the defect is invisible in markup: the
 * variables these hooks set are read by `apex_theme`'s templates alone, so
 * under Stark nothing renders whether the guard exists or not
 * (`TabsRenderTest::testNoApexClassesAppearUnderANonApexTheme()` proves the
 * observable half only). A rendered page cannot distinguish "the hook stood
 * down" from "the hook ran and nobody looked"; only calling it directly can.
 *
 * Without the guard, `preprocessMenuLocalTasks()` would compute six variables
 * and attach cache metadata on every page with local tasks under any
 * non-APEX theme. A module hook runs for every theme, so the guard is the
 * module's job.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexTabsHooks::class)]
#[Group('apex_tabs')]
final class ApexTabsThemeGuardTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   *
   * A container is needed only by the positive control:
   * `CacheableMetadata::applyTo()` reaches `Cache::mergeContexts()`, which
   * calls `\Drupal::service('cache_contexts_manager')`.
   */
  protected function setUp(): void {
    parent::setUp();

    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);

    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * Builds the hook class over a theme-detection answer.
   *
   * @param bool $isApex
   *   What `isApexTheme()` should report.
   *
   * @return \Drupal\apex_tabs\Hook\ApexTabsHooks
   *   The hook class under test.
   */
  private function hooks(bool $isApex): ApexTabsHooks {
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexTheme')->willReturn($isApex);
    $detection->method('getActiveThemeName')->willReturn(
      $isApex ? 'apex_theme' : 'stark',
    );

    return new ApexTabsHooks(
      $detection,
      $this->createMock(ThemeSettingsProvider::class),
    );
  }

  /**
   * Under a non-APEX theme the hook touches nothing at all.
   *
   * `assertSame` on the whole array rather than a few keys, so a seventh
   * variable cannot be added unnoticed.
   */
  public function testTheHookStandsDownUnderANonApexTheme(): void {
    $variables = ['primary' => [], 'secondary' => []];
    $before = $variables;

    $this->hooks(FALSE)->preprocessMenuLocalTasks($variables);

    self::assertSame(
      $before,
      $variables,
      'Under a non-APEX theme the hook must not write a single variable. '
      . 'It used to compute six and attach cache metadata, invisibly, '
      . 'because only apex_theme templates read them.',
    );
  }

  /**
   * The control: under an APEX theme the hook does write.
   *
   * A hook broken outright (renamed, gutted, always returning early) would
   * satisfy the assertion above; an absence test is worth its positive twin.
   */
  public function testTheHookDoesWriteUnderAnApexTheme(): void {
    $variables = ['primary' => [], 'secondary' => []];

    $this->hooks(TRUE)->preprocessMenuLocalTasks($variables);

    self::assertNotSame(
      ['primary' => [], 'secondary' => []],
      $variables,
      'Under an APEX theme the hook must still do its work; if it does not, '
      . 'the stand-down test above is passing for the wrong reason.',
    );
  }

}
