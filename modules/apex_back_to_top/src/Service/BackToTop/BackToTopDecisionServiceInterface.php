<?php

declare(strict_types=1);

namespace Drupal\apex_back_to_top\Service\BackToTop;

use Drupal\apex_back_to_top\BackToTopDefaults;

/**
 * Interface for back-to-top visibility and configuration.
 *
 * Decides whether to show the button for the current request and
 * returns config for template and CSS (position, shape, colors, etc.).
 *
 * @package Drupal\apex_back_to_top\Service\BackToTop
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface BackToTopDecisionServiceInterface {

  /**
   * Default button background color.
   */
  public const DEFAULT_BACKGROUND_COLOR = BackToTopDefaults::BACKGROUND_COLOR;

  /**
   * Default button border color.
   */
  public const DEFAULT_BORDER_COLOR = BackToTopDefaults::BORDER_COLOR;

  /**
   * Default icon color.
   */
  public const DEFAULT_ICON_COLOR = BackToTopDefaults::ICON_COLOR;

  /**
   * Default progress ring color.
   */
  public const DEFAULT_PROGRESS_COLOR = BackToTopDefaults::PROGRESS_COLOR;

  /**
   * Default hover color.
   */
  public const DEFAULT_HOVER_COLOR = BackToTopDefaults::HOVER_COLOR;

  /**
   * Decision result: show the button and config for template/CSS.
   *
   * A NULL config value means "no opinion": the caller must omit that custom
   * property so apex_theme's default in `@layer apex.tokens` applies. The five
   * colors and six pixel sizes are nullable for that reason. The markup keys
   * (position, shape, style, icon) and the two JavaScript payload keys are
   * never NULL.
   *
   * @return array{show: bool, config: array<string, mixed>}
   *   - show: TRUE if the button should be displayed.
   *   - config: Keys aligned with CSS variables and template (position, shape,
   *     progress_on, icon, scroll_threshold_value, colors, sizes, etc.).
   *     Color and size values are string|null and int|null respectively.
   */
  public function getDecision(): array;

}
