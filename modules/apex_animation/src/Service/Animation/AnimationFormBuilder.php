<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Service\Animation;

use Drupal\apex_animation\ApexAnimationDefaults;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Provides form element builders for animation settings.
 *
 * @package Drupal\apex_animation\Service\Animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class AnimationFormBuilder implements AnimationFormBuilderInterface {

  use StringTranslationTrait;

  /**
   * Constructs an AnimationFormBuilder service.
   *
   * @param \Drupal\apex_animation\Service\Animation\AnimationOptionsProviderInterface $optionsProvider
   *   The animation options provider service.
   */
  public function __construct(
    private readonly AnimationOptionsProviderInterface $optionsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildSiteNameAnimationSelect(mixed $defaultValue = NULL): array {
    return [
      '#type' => 'select',
      '#title' => $this->t('Site Name Animation'),
      '#description' => [
        'intro' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t('Select the desired CSS text animation effect for the site name.'),
        ],
        'sorting' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t("The animations are sorted by name, for example 'Aurora Wave' then 'Dreamy Bloom'."),
        ],
        // A flat `strong`, not a `p` wrapping one: HtmlTag passes a non-string
        // `#value` to `Xss::filterAdmin()`, where strlen() on a render array
        // is a TypeError
        // (core/lib/Drupal/Core/Component/Utility/Unicode.php:401).
        'headings' => [
          '#type' => 'html_tag',
          '#tag' => 'strong',
          '#value' => $this->t('You can also use the H1, H2 and H3 fields below to color the site name and slogan.'),
        ],
      ],
      '#options' => $this->optionsProvider->getSiteNameAnimationOptions(),
      '#default_value' => $defaultValue ?? '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildPageTitleAnimationSelect(mixed $defaultValue = NULL): array {
    return [
      '#type' => 'select',
      '#title' => $this->t('Title Animation'),
      // A render array, not `Markup::create()`: markup stays in the render
      // array and text in `t()` so translators see every string
      // (`Apex.Semantics.NoMarkupInT` forbids HTML inside `t()`).
      '#description' => [
        'intro' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t('Select the desired CSS text animation effect for the page title.'),
        ],
        'sorting' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t("The animations are sorted by name, for example 'Aurora Wave' then 'Dreamy Bloom'."),
        ],
        'classes' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          // Placeholders keep the sentence one reorderable catalog entry.
          '#value' => $this->t('You can apply these effects to any HTML tag with a class built as @prefix followed by the animation name, for example @example.', [
            '@prefix' => 'animate-apex-',
            '@example' => 'animate-apex-aurora-wave',
          ]),
        ],
        'demo' => [
          '#type' => 'link',
          '#title' => $this->t('See a live demo of every animation'),
          '#url' => Url::fromUri('https://apex.flashwebcenter.com'),
          '#attributes' => [
            'target' => '_blank',
            'rel' => 'noopener noreferrer',
          ],
        ],
      ],
      '#options' => $this->optionsProvider->getPageTitleAnimationOptions(),
      '#default_value' => $defaultValue ?? '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildAnimationSpeedSelect(mixed $defaultValue = NULL): array {
    return [
      '#type' => 'select',
      '#title' => $this->t('Animation Speed'),
      '#description' => $this->t('Controls how fast the text animation cycles through colors.'),
      '#options' => $this->optionsProvider->getAnimationSpeedOptions(),
      '#default_value' => $defaultValue ?? ApexAnimationDefaults::TEXT_ANIMATION_SPEED,
    ];
  }

}
