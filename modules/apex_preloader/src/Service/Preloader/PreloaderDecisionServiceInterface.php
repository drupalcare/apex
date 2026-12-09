<?php

declare(strict_types=1);

namespace Drupal\apex_preloader\Service\Preloader;

use Drupal\apex_preloader\PreloaderDefaults;

/**
 * Interface for preloader visibility and configuration.
 *
 * Decides whether to show the preloader for the current request and
 * returns config for template and CSS (timing, style, colors, hide-below
 * width).
 *
 * @package Drupal\apex_preloader\Service\Preloader
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PreloaderDecisionServiceInterface {

  /**
   * Default background color for the preloader overlay.
   */
  public const DEFAULT_BACKGROUND_COLOR = PreloaderDefaults::BACKGROUND_COLOR;

  /**
   * Default spinner/accent color.
   */
  public const DEFAULT_SPINNER_COLOR = PreloaderDefaults::SPINNER_COLOR;

  /**
   * Default gradient start color.
   */
  public const DEFAULT_GRADIENT_FROM = PreloaderDefaults::GRADIENT_FROM;

  /**
   * Default gradient end color.
   */
  public const DEFAULT_GRADIENT_TO = PreloaderDefaults::GRADIENT_TO;

  /**
   * Decision result: show the preloader and config for template/CSS.
   *
   * @return array{show: bool, config: array<string, mixed>, cache_contexts?: list<string>}
   *   - show: TRUE if the preloader should be displayed.
   *   - config: Keys aligned with CSS variables and template (style,
   *     hide_below_width_value, min/max display time, colors, etc.).
   *     `force_show_30s_on` is additionally gated to visitors holding
   *     'administer themes' — it is a tuning aid, not a site-wide setting.
   *   - cache_contexts: Optional list of cache contexts to add (e.g. url.path)
   *     when visibility or path rules are used; includes 'user.permissions'
   *     whenever `preloader__force_show_30s_on` is enabled, since the
   *     rendered value then varies by the viewer's permissions.
   */
  public function getDecision(): array;

}
