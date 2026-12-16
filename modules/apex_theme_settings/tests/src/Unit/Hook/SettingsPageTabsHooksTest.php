<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_theme_settings\Hook\SettingsPageTabsHooks;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The admin tabs skip the placeholder on APEX settings pages only.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SettingsPageTabsHooks::class)]
#[Group('apex_theme_settings')]
final class SettingsPageTabsHooksTest extends UnitTestCase {

  /**
   * Only the APEX theme's settings route changes the tabs block.
   */
  public function testOnlyApexSettingsPagesSendTabsWithThePage(): void {
    $this->assertSame(['#create_placeholder' => FALSE], $this->alter('system.theme_settings_theme', 'apex_theme'));
    $this->assertSame([], $this->alter('system.theme_settings_theme', 'claro'));
    $this->assertSame([], $this->alter('system.theme_settings', NULL));
    $this->assertSame([], $this->alter('entity.node.canonical', 'apex_theme'));
  }

  /**
   * Runs the alter for a route.
   *
   * @return array<string, mixed>
   *   The altered build.
   */
  private function alter(string $route, ?string $theme): array {
    $match = $this->createStub(RouteMatchInterface::class);
    $match->method('getRouteName')->willReturn($route);
    $match->method('getRawParameter')->willReturn($theme);
    $detection = $this->createStub(ThemeDetectionServiceInterface::class);
    $detection->method('isApexBasedTheme')->willReturnCallback(static fn (string $name): bool => $name === 'apex_theme');
    $build = [];
    (new SettingsPageTabsHooks($match, $detection))->localTasksBuildAlter($build);
    return $build;
  }

}
