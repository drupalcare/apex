<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Width;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Resolves the site width from the global theme setting alone.
 *
 * The parent's answer to its own contract, and the whole answer when
 * apex_width is not installed. apex_width decorates this service to add the
 * per-content-type and per-node levels of the cascade; the two must agree
 * whenever no override applies, which a drift test asserts.
 *
 * Reads the settings of the theme the caller names (the theme being
 * rendered), through core's ThemeSettingsProvider, so the width agrees with
 * every other setting the caller reads from that theme. It used to read the
 * default theme, which gave a page rendered in another theme the default
 * theme's width; the callers that render in the admin theme but need the
 * front-end width (the node form) pass the default theme themselves.
 *
 * @package Drupal\apex\Service\Width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ResolvedWidthProvider implements ResolvedWidthProviderInterface {

  /**
   * Theme setting holding the global width number.
   *
   * The keys are declared by apex_width's config schema, which owns them; the
   * parent only reads them, and falls back to ResolvedWidth::DEFAULT_VALUE
   * when they are absent (no apex_width, or a theme that never saved them).
   */
  private const GLOBAL_VALUE_KEY = 'width__global_value';

  /**
   * Theme setting holding the global width unit.
   */
  private const GLOBAL_UNIT_KEY = 'width__global_unit';

  /**
   * Constructs a ResolvedWidthProvider.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   Core's theme settings reader, the owner of runtime setting values.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getResolvedWidth(string $themeName): ResolvedWidth {
    $cacheability = new CacheableMetadata();
    $cacheability->addCacheTags(['config:' . $themeName . '.settings']);
    // Callers name the theme being rendered, so the answer varies with it.
    $cacheability->addCacheContexts(['theme']);

    return ResolvedWidth::fromSetting(
      $this->themeSettingsProvider->getSetting(self::GLOBAL_VALUE_KEY, $themeName),
      $this->themeSettingsProvider->getSetting(self::GLOBAL_UNIT_KEY, $themeName),
      ResolvedWidth::SOURCE_GLOBAL,
      $cacheability,
    );
  }

}
