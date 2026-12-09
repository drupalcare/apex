<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Service\Typography;

/**
 * Provides typography CSS variables builder service.
 *
 * Builds CSS custom properties with values exactly as entered by the user.
 * No conversion is performed - if user enters px, output is px.
 *
 * @package Drupal\apex_typography\Service\Typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class TypographyCssVariablesBuilder implements TypographyCssVariablesBuilderInterface {

  /**
   * Constructs a TypographyCssVariablesBuilder service.
   *
   * @param \Drupal\apex_typography\Service\Typography\TypographyConfigInterface $typographyConfig
   *   The typography config service.
   */
  public function __construct(
    private readonly TypographyConfigInterface $typographyConfig,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildVariablesArray(string $themeName): array {
    $variables = [];

    // Sizes keep the user's unit; line height is unitless.
    $variables['--apex-typography-global-font-size'] = $this->typographyConfig->getGlobalFontSizeWithUnit($themeName);
    $variables['--apex-typography-line-height'] = (string) $this->typographyConfig->getLineHeight($themeName);
    $variables['--apex-typography-site-name-sm'] = $this->typographyConfig->getSiteNameFontSizeSmWithUnit($themeName);
    $variables['--apex-typography-site-name-lg'] = $this->typographyConfig->getSiteNameFontSizeLgWithUnit($themeName);
    $variables['--apex-typography-title-sm'] = $this->typographyConfig->getPageTitleFontSizeSmWithUnit($themeName);
    $variables['--apex-typography-title-lg'] = $this->typographyConfig->getPageTitleFontSizeLgWithUnit($themeName);

    return $variables;
  }

}
