<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins ColorSchemeRule::resolveTheme(): whose answers a rule takes.
 *
 * The theme its own `current_theme` condition names, when the condition is
 * not negated and the theme is installed; otherwise the default theme (owner
 * ruling A1). apex_ai_bridge's rule tool asks it for a rule's page mode and
 * region backgrounds.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ColorSchemeRuleResolveThemeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * The default theme passed in; never installed, so it is only ever echoed.
   */
  private const DEFAULT_THEME = 'the_default_theme';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
    $this->container->get('theme_installer')->install(['stark']);
  }

  /**
   * Named and installed: that theme. Negated or uninstalled: the default.
   */
  public function testTheRulesThemeElseTheDefault(): void {
    $themeHandler = $this->container->get('theme_handler');

    self::assertSame(
      'stark',
      $this->rule('named', 'stark', FALSE)->resolveTheme($themeHandler, self::DEFAULT_THEME),
      'An installed, named theme answers.',
    );
    self::assertSame(
      self::DEFAULT_THEME,
      $this->rule('negated', 'stark', TRUE)->resolveTheme($themeHandler, self::DEFAULT_THEME),
      '"Every theme but stark" names no theme.',
    );
    self::assertSame(
      self::DEFAULT_THEME,
      $this->rule('uninstalled', 'olivero', FALSE)->resolveTheme($themeHandler, self::DEFAULT_THEME),
      'A theme that is not installed cannot answer.',
    );
    self::assertSame(
      self::DEFAULT_THEME,
      $this->rule('none', NULL, FALSE)->resolveTheme($themeHandler, self::DEFAULT_THEME),
      'No theme condition: the default.',
    );
  }

  /**
   * Saves and reloads a rule with an optional `current_theme` condition.
   *
   * @param string $id
   *   The rule id.
   * @param string|null $theme
   *   The condition's theme, or NULL for no condition.
   * @param bool $negate
   *   Whether the condition is negated.
   *
   * @return \Drupal\apex_schemes\Entity\ColorSchemeRule
   *   The reloaded rule.
   */
  private function rule(string $id, ?string $theme, bool $negate): ColorSchemeRule {
    ColorSchemeRule::create([
      'id' => $id,
      'label' => $id,
      'scheme_id' => 'any',
      'conditions' => $theme === NULL ? [] : [
        'current_theme' => [
          'id' => 'current_theme',
          'theme' => $theme,
          'negate' => $negate,
        ],
      ],
    ])->save();

    $rule = ColorSchemeRule::load($id);
    self::assertInstanceOf(ColorSchemeRule::class, $rule);

    return $rule;
  }

}
