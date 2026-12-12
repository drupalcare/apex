<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Service\Animation;

/**
 * Builds dynamic library definitions for animation CSS.
 *
 * Generates Drupal library definitions for text gradient animations,
 * region border animations, and region hover animations.
 *
 * @package Drupal\apex_animation\Service\Animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class AnimationLibraryBuilder implements AnimationLibraryBuilderInterface {

  /**
   * {@inheritdoc}
   */
  public function buildAllLibraries(): array {
    $libraries = [];

    $libraries['text-animation-base'] = $this->buildTextAnimationBaseLibrary();

    foreach (AnimationOptionsProviderInterface::ANIMATION_TYPES as $gradientId) {
      $libraryName = 'gradient-' . $gradientId;
      $libraries[$libraryName] = $this->buildGradientLibrary($gradientId);
    }

    $libraries['region-border'] = $this->buildRegionBorderLibrary();
    $libraries['region-hover'] = $this->buildRegionHoverLibrary();
    $libraries['page-load'] = $this->buildPageLoadLibrary();
    $libraries['scroll-opacity'] = $this->buildScrollOpacityLibrary();
    $libraries['view-transitions'] = $this->buildViewTransitionsLibrary();

    return $libraries;
  }

  /**
   * {@inheritdoc}
   */
  public function buildGradientLibrary(string $gradientId): array {
    $assetsPath = $this->getAssetsPath();

    return [
      'css' => [
        'component' => [
          $assetsPath . '/css/gradients/' . $gradientId . '.css' => [
            'apex_weight' => 101,
          ],
        ],
      ],
      'dependencies' => [
        'apex_animation/text-animation-base',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildTextAnimationBaseLibrary(): array {
    $assetsPath = $this->getAssetsPath();

    return [
      'css' => [
        'component' => [
          $assetsPath . '/css/text-animation-base.css' => [
            'apex_weight' => 100,
          ],
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildRegionBorderLibrary(): array {
    $assetsPath = $this->getAssetsPath();

    return [
      'css' => [
        'component' => [
          $assetsPath . '/css/region-border.css' => [
            'apex_weight' => 100,
          ],
        ],
      ],
      // region-border.css consumes var(--r-border), so it declares where that
      // comes from rather than relying on load order.
      'dependencies' => [
        'apex_theme/variables-regions',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildRegionHoverLibrary(): array {
    $assetsPath = $this->getAssetsPath();

    return [
      'css' => [
        'component' => [
          $assetsPath . '/css/region-hover.css' => [
            'apex_weight' => 100,
          ],
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildPageLoadLibrary(): array {
    $assetsPath = $this->getAssetsPath();

    return [
      'css' => [
        'theme' => [
          $assetsPath . '/css/page-load.css' => [
            'apex_weight' => 900,
          ],
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildScrollOpacityLibrary(): array {
    $assetsPath = $this->getAssetsPath();

    return [
      'header' => TRUE,
      'css' => [
        // The fade writes inline opacity; this style sheet is the only thing
        // that can override it while the live color panel owns page scroll.
        'theme' => [
          $assetsPath . '/css/scroll-opacity.css' => [],
        ],
      ],
      'js' => [
        $assetsPath . '/js/scroll-opacity.js' => [],
      ],
      'dependencies' => [
        'core/drupal',
        'core/once',
        'core/drupalSettings',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildViewTransitionsLibrary(): array {
    $assetsPath = $this->getAssetsPath();

    return [
      'css' => [
        'component' => [
          $assetsPath . '/css/view-transitions.css' => [
            'apex_weight' => 100,
          ],
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getAssetsPath(): string {
    return 'assets';
  }

}
