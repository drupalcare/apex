<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

use Drupal\apex\Service\Settings\ApexSettingsReaderBase;
use Drupal\apex_performance\PerformanceDefaults;

/**
 * Reads performance-related theme settings with typed accessors.
 *
 * Extends ApexSettingsReaderBase for per-request caching and typed
 * helpers. All settings are read via the base class's cached getters.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PerformanceSettingsReader extends ApexSettingsReaderBase implements PerformanceSettingsReaderInterface {

  /**
   * {@inheritdoc}
   */
  public function isContentVisibilityEnabled(): bool {
    return $this->getBool('performance__content_visibility_on');
  }

  /**
   * {@inheritdoc}
   */
  public function isSizesAutoEnabled(): bool {
    return $this->getBool('performance__sizes_auto_on');
  }

  /**
   * {@inheritdoc}
   */
  public function isSpeculationRulesEnabled(): bool {
    return $this->getBool('performance__speculation_rules_on');
  }

  /**
   * {@inheritdoc}
   */
  public function getSpeculationMode(): string {
    return $this->getString(
      'performance__speculation_rules_mode',
      PerformanceDefaults::SPECULATION_MODE,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getSpeculationEagerness(): string {
    return $this->getString(
      'performance__speculation_rules_eagerness',
      PerformanceDefaults::SPECULATION_EAGERNESS,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getSpeculationExcludePatterns(): string {
    return $this->getString('performance__speculation_rules_exclude', '');
  }

  /**
   * {@inheritdoc}
   */
  public function isResourceHintsEnabled(): bool {
    return $this->getBool('performance__resource_hints_on');
  }

  /**
   * {@inheritdoc}
   */
  public function getResourceHintOrigins(): string {
    return $this->getString('performance__resource_hints_origins', '');
  }

  /**
   * {@inheritdoc}
   */
  public function isFontMetricOverridesEnabled(): bool {
    return $this->getBool('performance__font_metric_overrides_on');
  }

  /**
   * {@inheritdoc}
   */
  public function isEmbedFacadesEnabled(): bool {
    return $this->getBool('performance__embed_facades_on');
  }

  /**
   * {@inheritdoc}
   */
  public function isEmbedFacadesYoutubeEnabled(): bool {
    return $this->getBool('performance__embed_facades_youtube_on');
  }

  /**
   * {@inheritdoc}
   */
  public function isEmbedFacadesVimeoEnabled(): bool {
    return $this->getBool('performance__embed_facades_vimeo_on');
  }

  /**
   * {@inheritdoc}
   */
  public function getEmbedFacadesCustomSelector(): string {
    return $this->getString('performance__embed_facades_custom_selector', '');
  }

  /**
   * {@inheritdoc}
   */
  public function getEmbedFacadesDisplay(): string {
    $display = $this->getString(
      'performance__embed_facades_display',
      PerformanceDefaults::EMBED_FACADES_DISPLAY,
    );

    return match ($display) {
      'thumbnail_logo' => 'thumbnail_logo',
      'logo' => 'logo',
      'play' => 'play',
      default => PerformanceDefaults::EMBED_FACADES_DISPLAY,
    };
  }

  /**
   * {@inheritdoc}
   */
  public function getEmbedFacadesPlayStyle(): string {
    $style = $this->getString(
      'performance__embed_facades_play_style',
      PerformanceDefaults::EMBED_FACADES_PLAY_STYLE,
    );

    return match ($style) {
      'minimal' => 'minimal',
      default => PerformanceDefaults::EMBED_FACADES_PLAY_STYLE,
    };
  }

}
