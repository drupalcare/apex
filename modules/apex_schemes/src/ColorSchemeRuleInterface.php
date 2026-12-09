<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

use Drupal\Core\Condition\ConditionPluginCollection;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;

/**
 * Provides an interface defining a Color Scheme Rule entity.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorSchemeRuleInterface extends ConfigEntityInterface {

  /**
   * Gets the scheme ID to be loaded.
   *
   * @return string|null
   *   The scheme ID, or NULL if not set.
   */
  public function getSchemeId(): ?string;

  /**
   * Gets the scheme category.
   *
   * @return string|null
   *   The scheme category, or NULL if not set.
   */
  public function getSchemeCategory(): ?string;

  /**
   * Gets the page mode the rule renders its scheme in.
   *
   * @return \Drupal\apex_schemes\SchemeMode|null
   *   The mode, or NULL when the scheme owns it (custom or signature).
   */
  public function getSchemeMode(): ?SchemeMode;

  /**
   * Gets the region backgrounds the rule renders its scheme with.
   *
   * @return \Drupal\apex_schemes\GroundSet|null
   *   The ground set, or NULL when the scheme owns it (custom or signature).
   */
  public function getGroundSet(): ?GroundSet;

  /**
   * Gets the conditions for the rule.
   *
   * @return array<int|string, mixed>
   *   The conditions configuration.
   */
  public function getConditions(): array;

  /**
   * Gets the status of the rule.
   *
   * @return bool
   *   TRUE if the rule is enabled, FALSE otherwise.
   */
  public function getStatus(): bool;

  /**
   * Gets the weight of the rule.
   *
   * @return int
   *   The weight for sorting purposes.
   */
  public function getWeight(): int;

  /**
   * Gets the conjunction operator for conditions.
   *
   * @return string
   *   The conjunction ('and' or 'or').
   */
  public function getConjunction(): string;

  /**
   * Gets the visibility conditions plugin collection.
   *
   * @return \Drupal\Core\Condition\ConditionPluginCollection
   *   The condition plugin collection.
   */
  public function getVisibilityConditions(): ConditionPluginCollection;

  /**
   * Gets the selected theme from conditions.
   *
   * @return string|null
   *   The selected theme machine name, or NULL when there is no theme
   *   condition or it is negated.
   */
  public function getSelectedTheme(): ?string;

  /**
   * The theme whose page mode and backgrounds this rule takes.
   *
   * The theme its own `current_theme` condition names, when that is not
   * negated and the theme is installed; otherwise the default theme (owner
   * ruling A1, SCHEME-RULES-BRIEF.md step (b)). The one place this is
   * decided; apex_ai_bridge's rule tool asks here.
   *
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   Says whether the named theme is installed.
   * @param string|null $defaultTheme
   *   The site's default theme, from `system.theme:default`.
   *
   * @return string
   *   A theme machine name, or '' when there is no default theme.
   */
  public function resolveTheme(
    ThemeHandlerInterface $themeHandler,
    ?string $defaultTheme,
  ): string;

}
