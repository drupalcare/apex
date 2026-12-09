<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

/**
 * Builds the list of CSS/JS libraries for share button features.
 *
 * Determines which feature-specific libraries (position, shape, fill,
 * hover effects, entrance animations, etc.) need to be attached based
 * on the active theme settings.
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ShareFeatureLibraryBuilder implements ShareFeatureLibraryBuilderInterface {

  /**
   * {@inheritdoc}
   */
  public function buildFeatureLibraries(
    string $position,
    string $shape,
    string $fill,
    bool $tooltip,
    bool $separator,
    bool $printOn,
    bool $qrcodeOn,
    string $entrance,
    string $hover,
    bool $scrollToggle,
    string $style,
    bool $moreToggle,
  ): array {
    // Base library always loads when share buttons render.
    $libraries = ['apex_share/share'];

    // Position libraries.
    $positionMap = [
      'float_left' => 'apex_share/position-float-left',
      'float_right' => 'apex_share/position-float-right',
      'bottom_bar' => 'apex_share/position-bottom-bar',
    ];
    if (isset($positionMap[$position])) {
      $libraries[] = $positionMap[$position];
    }

    // Shape libraries (circle is default, no extra file needed).
    $shapeMap = [
      'rounded' => 'apex_share/shape-rounded',
      'square' => 'apex_share/shape-square',
      'pill' => 'apex_share/shape-pill',
    ];
    if (isset($shapeMap[$shape])) {
      $libraries[] = $shapeMap[$shape];
    }

    // Fill libraries.
    if ($fill === 'solid') {
      $libraries[] = 'apex_share/fill-solid';
    }
    elseif ($fill === 'outline') {
      $libraries[] = 'apex_share/fill-outline';
    }

    // Tooltip (only for icon_only style).
    if ($tooltip && $style === 'icon_only') {
      $libraries[] = 'apex_share/tooltip';
    }

    // Separator.
    if ($separator) {
      $libraries[] = 'apex_share/separator';
    }

    // Hover effect libraries (scale is default, handled in base CSS).
    $hoverMap = [
      'bounce' => 'apex_share/hover-bounce',
      'lift' => 'apex_share/hover-lift',
      'glow' => 'apex_share/hover-glow',
    ];
    if (isset($hoverMap[$hover])) {
      $libraries[] = $hoverMap[$hover];
    }

    // Entrance animation libraries.
    $entranceMap = [
      'fade' => 'apex_share/entrance-fade',
      'slide' => 'apex_share/entrance-slide',
    ];
    if (isset($entranceMap[$entrance])) {
      $libraries[] = $entranceMap[$entrance];
    }

    // Scroll toggle (only for non-inline positions).
    if ($scrollToggle && $position !== 'inline') {
      $libraries[] = 'apex_share/scroll-toggle';
    }

    // More toggle (float positions only).
    if ($moreToggle) {
      $libraries[] = 'apex_share/more-toggle';
    }

    // Utility button libraries.
    if ($printOn) {
      $libraries[] = 'apex_share/print';
    }
    if ($qrcodeOn) {
      $libraries[] = 'apex_share/qrcode';
    }

    return $libraries;
  }

}
