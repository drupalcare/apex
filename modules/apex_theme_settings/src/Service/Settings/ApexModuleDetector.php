<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides APEX module detection service.
 *
 * Uses the feature registry as the authoritative source for which modules
 * are enabled. Labels and descriptions come from feature providers when
 * available; a fallback map covers modules the site owner has not enabled,
 * which by definition have no provider to ask.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexModuleDetector implements ApexModuleDetectorInterface {

  use StringTranslationTrait;

  /**
   * Fallback feature definitions (labels and descriptions).
   *
   * The registry holds providers for enabled modules only, so this is the
   * only source for describing a module the site owner has not turned on. A
   * provider's own label and description win whenever the module is enabled.
   */
  private const MODULE_FEATURES = [
    'apex_ai_gateway' => [
      'label' => 'AI Features',
      'description' => 'Custom color schemes and AI-assisted theme configuration.',
    ],
    'apex_animation' => [
      'label' => 'Animation',
      'description' => 'Configure border and hover animations for regions.',
    ],
    'apex_back_to_top' => [
      'label' => 'Back to Top',
      'description' => 'Configure the back-to-top button with scroll progress and appearance.',
    ],
    'apex_block' => [
      'label' => 'Block Settings',
      'description' => 'Control block title visibility, and add CSS classes to any block.',
    ],
    'apex_blueprint' => [
      'label' => 'Visual Page Blueprint',
      'description' => 'Interactive visual map of theme regions and page structure.',
    ],
    'apex_breadcrumb' => [
      'label' => 'Breadcrumb Settings',
      'description' => 'Configure breadcrumb display options.',
    ],
    'apex_color' => [
      'label' => 'Live Color Editor',
      'description' => 'Provides a floating color editor on frontend pages for administrators.',
    ],
    'apex_comment' => [
      'label' => 'Comment Settings',
      'description' => 'Configure comment display, author, date, and form position.',
    ],
    'apex_copyright' => [
      'label' => 'Copyright',
      'description' => 'Configure copyright block text and year display.',
    ],
    'apex_display' => [
      'label' => 'Region Visibility',
      'description' => 'Control when regions are displayed (all pages, home only, etc.).',
    ],
    'apex_a11y' => [
      'label' => 'Accessibility',
      'description' => 'Configure ARIA landmarks and skip links for screen readers.',
    ],
    'apex_font' => [
      'label' => 'Libraries & Fonts',
      'description' => 'Configure Google Fonts, Font Awesome, and custom font options.',
    ],
    'apex_form' => [
      'label' => 'Form Styling',
      'description' => 'Configure form element borders, padding, and message styling.',
    ],
    'apex_injector' => [
      'label' => 'Custom Code',
      'description' => 'Add custom CSS and JavaScript to the theme.',
    ],
    'apex_layout' => [
      'label' => 'Layout Settings',
      'description' => 'Configure column layouts and per-content-type layout overrides.',
    ],
    'apex_layout_builder' => [
      'label' => 'Layout Builder Layouts',
      'description' => 'Pre-built CSS Grid layouts for Layout Builder with APEX design tokens.',
    ],
    'apex_menu' => [
      'label' => 'Menu Settings',
      'description' => 'Configure menu animations and behavior.',
    ],
    'apex_menu_badge' => [
      'label' => 'Menu Badges',
      'description' => 'Adds customizable badges (New, Updated, Sale, etc.) to menu items with automatic expiration and styling options.',
    ],
    'apex_menu_icon' => [
      'label' => 'Menu Icons',
      'description' => 'Adds customizable SVG icons to menu items with position and size options.',
    ],
    'apex_off_canvas' => [
      'label' => 'Off-Canvas Settings',
      'description' => 'Configure off-canvas navigation position, animation, and width.',
    ],
    'apex_overlay_login' => [
      'label' => 'Login Overlay',
      'description' => 'Slide-down login overlay for frontend user authentication.',
    ],
    'apex_overlay_search' => [
      'label' => 'Search Overlay',
      'description' => 'Configure slide-down search overlay with triggers, animation, and accessibility options.',
    ],
    'apex_performance' => [
      'label' => 'Performance',
      'description' => 'Centralized performance optimization: content visibility, speculation rules, bfcache, resource hints, font metrics, embed facades, scheduler yield, and LCP image preload.',
    ],
    'apex_preloader' => [
      'label' => 'Preloader',
      'description' => 'Configure the full-page preloader (spinner, timing, colors).',
    ],
    'apex_region_backgrounds' => [
      'label' => 'Region Backgrounds',
      'description' => 'Upload a background image or set a custom color/gradient per region (shell_outer only). Overrides the scheme for that region via CSS variables.',
    ],
    'apex_responsive_image' => [
      'label' => 'Responsive Images',
      'description' => 'Layout-aware responsive image sizing based on region slot widths.',
    ],
    'apex_schemes' => [
      'label' => 'Color Schemes',
      'description' => 'Apply predefined or custom color schemes.',
    ],
    'apex_share' => [
      'label' => 'Share Buttons',
      'description' => 'Configure social media share buttons on node content.',
    ],
    'apex_style' => [
      'label' => 'Styling & Design',
      'description' => 'Add custom CSS classes and configure border settings.',
    ],
    'apex_social' => [
      'label' => 'Social Icons',
      'description' => 'Configure social icon links and block display.',
    ],
    'apex_table' => [
      'label' => 'Table Styling',
      'description' => 'Enhanced table styles with striped, bordered, hover, and compact modifiers.',
    ],
    'apex_tabs' => [
      'label' => 'System Tabs',
      'description' => 'Color-coded system tabs with customizable visual styles.',
    ],
    'apex_theme_settings' => [
      'label' => 'APEX Theme Settings',
      'description' => 'Coordinator for APEX theme settings form and region structure.',
    ],
    'apex_toast' => [
      'label' => 'Toast Notifications',
      'description' => 'Converts system messages into dismissible toast notifications.',
    ],
    'apex_typography' => [
      'label' => 'Typography',
      'description' => 'Configure font sizes, Google Fonts, and reading mode.',
    ],
    'apex_width' => [
      'label' => 'Width Settings',
      'description' => 'Configure website width, region fullwidth mode, and padding options.',
    ],
  ];

  /**
   * Constructs an ApexModuleDetector service.
   *
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $registry
   *   The APEX feature registry (authoritative source for enabled modules).
   */
  public function __construct(
    private readonly ApexFeatureRegistryInterface $registry,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getModuleFeature(string $moduleName): array {
    $fallback = self::MODULE_FEATURES[$moduleName] ?? NULL;
    if ($this->registry->has($moduleName)) {
      $provider = $this->registry->getAll()[$moduleName];
      return [
        'label' => $this->markTranslatable($provider->getLabel()),
        'description' => $this->markTranslatable($provider->getDescription()),
      ];
    }

    if ($fallback !== NULL) {
      return [
        'label' => $this->markTranslatable($fallback['label']),
        'description' => $this->markTranslatable($fallback['description']),
      ];
    }

    return [
      'label' => $this->t('Unknown module'),
      'description' => $this->t('No description available.'),
    ];
  }

  /**
   * Wraps a runtime English source string as a translatable object.
   *
   * Feature providers return plain strings; this preserves translation without
   * passing variables to the string translation API, which static analysis
   * cannot extract for POT files.
   *
   * @param string $string
   *   Source string (English) from a provider or fallback map.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   Markup object for the string translation system.
   */
  private function markTranslatable(string $string): TranslatableMarkup {
    // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString -- runtime provider string.
    return new TranslatableMarkup($string, [], [], $this->getStringTranslation());
  }

}
