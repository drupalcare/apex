<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Service\Animation;

use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Provides animation options for APEX theme.
 *
 * @package Drupal\apex_animation\Service\Animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class AnimationOptionsProvider implements AnimationOptionsProviderInterface {

  use StringTranslationTrait;

  /**
   * CSS class prefix for site name animations.
   */
  private const SITE_NAME_PREFIX = 'animate-site-';

  /**
   * CSS class prefix for page title animations.
   */
  private const PAGE_TITLE_PREFIX = 'animate-title-';

  /**
   * {@inheritdoc}
   */
  public function getSiteNameAnimationOptions(): array {
    $options = ['' => $this->t('- None -')];

    foreach ($this->getAnimationLabels() as $slug => $label) {
      $options[self::SITE_NAME_PREFIX . $slug] = $label;
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getPageTitleAnimationOptions(): array {
    $options = ['' => $this->t('- None -')];

    foreach ($this->getAnimationLabels() as $slug => $label) {
      $options[self::PAGE_TITLE_PREFIX . $slug] = $label;
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getAnimationSpeedOptions(): array {
    $options = [];

    // Derived from the const the render hook allowlists against.
    foreach (self::ANIMATION_SPEEDS as $speed) {
      $options[$speed] = match ($speed) {
        '15s' => $this->t('Slow (15s)'),
        '10s' => $this->t('Normal (10s)'),
        '5s' => $this->t('Fast (5s)'),
        default => $this->t('Very Fast (3s)'),
      };
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   *
   * The roster is ANIMATION_TYPES; this only supplies each slug with a name.
   * A slug without a name here is offered under a derived one.
   */
  public function getAnimationLabels(): array {
    $names = $this->names();
    $labels = [];

    foreach (self::ANIMATION_TYPES as $slug) {
      $labels[$slug] = $names[$slug] ?? ucwords(str_replace('-', ' ', $slug));
    }

    return $labels;
  }

  /**
   * The human name of each gradient, for translation.
   *
   * Not the roster (see ANIMATION_TYPES): the map exists so the names reach
   * the string catalog.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Gradient slug => translated name.
   */
  private function names(): array {
    return [
      'aurora-wave' => $this->t('Aurora Wave'),
      'cosmic-drift' => $this->t('Cosmic Drift'),
      'dreamy-bloom' => $this->t('Dreamy Bloom'),
      'echo-pulse' => $this->t('Echo Pulse'),
      'electric-surge' => $this->t('Electric Surge'),
      'gliding-letters' => $this->t('Gliding Letters'),
      'gravity-defy' => $this->t('Gravity Defy'),
      'holographic-spin' => $this->t('Holographic Spin'),
      'moonlight-dance' => $this->t('Moonlight Dance'),
      'mystic-fade' => $this->t('Mystic Fade'),
      'phoenix-rise' => $this->t('Phoenix Rise'),
      'quantum-leap' => $this->t('Quantum Leap'),
      'rhythmic-slide' => $this->t('Rhythmic Slide'),
      'sapphire-zoom' => $this->t('Sapphire Zoom'),
      'serene-float' => $this->t('Serene Float'),
      'shimmering-wave' => $this->t('Shimmering Wave'),
      'solar-flare' => $this->t('Solar Flare'),
      'starry-glide' => $this->t('Starry Glide'),
      'swirling-entrance' => $this->t('Swirling Entrance'),
      'timeless-flip' => $this->t('Timeless Flip'),
      'velvet-slide' => $this->t('Velvet Slide'),
      'whisper-fade' => $this->t('Whisper Fade'),
      'whispering-shadows' => $this->t('Whispering Shadows'),
      'zen-rotation' => $this->t('Zen Rotation'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteNamePrefix(): string {
    return self::SITE_NAME_PREFIX;
  }

  /**
   * {@inheritdoc}
   */
  public function getPageTitlePrefix(): string {
    return self::PAGE_TITLE_PREFIX;
  }

}
