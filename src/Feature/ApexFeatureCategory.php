<?php

declare(strict_types=1);

namespace Drupal\apex\Feature;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The categories an APEX module is filed under on the features page.
 *
 * The one home of the list. Each module's `<module>.features.yml` names one
 * of these values under `category`; the features page groups modules by it.
 * The values are the categories apex.test already uses for its own pages.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
enum ApexFeatureCategory: string {

  case Accessibility = 'accessibility';
  case ColorAndSchemes = 'color_and_schemes';
  case ComponentsAndContentStyling = 'components_and_content_styling';
  case ExtendingApex = 'extending_apex';
  case FoundationAndPlatform = 'foundation_and_platform';
  case LayoutAndSpace = 'layout_and_space';
  case MotionAndOverlays = 'motion_and_overlays';
  case Navigation = 'navigation';
  case PerformanceAndMedia = 'performance_and_media';
  case SharingAndSocial = 'sharing_and_social';
  case TypographyAndFonts = 'typography_and_fonts';

  /**
   * The category's human name.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The translatable label.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Accessibility => new TranslatableMarkup('Accessibility'),
      self::ColorAndSchemes => new TranslatableMarkup('Color and schemes'),
      self::ComponentsAndContentStyling => new TranslatableMarkup('Components and content styling'),
      self::ExtendingApex => new TranslatableMarkup('Extending APEX'),
      self::FoundationAndPlatform => new TranslatableMarkup('Foundation and platform'),
      self::LayoutAndSpace => new TranslatableMarkup('Layout and space'),
      self::MotionAndOverlays => new TranslatableMarkup('Motion and overlays'),
      self::Navigation => new TranslatableMarkup('Navigation'),
      self::PerformanceAndMedia => new TranslatableMarkup('Performance and media'),
      self::SharingAndSocial => new TranslatableMarkup('Sharing and social'),
      self::TypographyAndFonts => new TranslatableMarkup('Typography and fonts'),
    };
  }

}
