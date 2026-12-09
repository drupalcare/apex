<?php

declare(strict_types=1);

namespace Drupal\apex_layout_builder\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_layout_builder module.
 *
 * Reorders layout definitions so APEX layouts appear first in the section
 * chooser, and attaches admin CSS on Layout Builder routes.
 *
 * Per-section configuration (breakpoint, padding, gap) and inline CSS
 * injection are handled by the ApexLayoutBase plugin class in its build()
 * method.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexLayoutBuilderHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexLayoutBuilderHooks.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Decides whether the active theme is APEX-based.
   */
  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * Implements hook_plugin_filter_layout_alter().
   *
   * Reorders layout definitions so APEX layouts appear before core layouts
   * in the Layout Builder section chooser. Preserves the original order
   * within each group.
   *
   * @param array<string, \Drupal\Core\Layout\LayoutDefinition> &$definitions
   *   The layout plugin definitions.
   * @param array<string, mixed> $extra
   *   Extra context passed by the plugin manager.
   * @param string $consumer
   *   The consumer identifier.
   */
  #[Hook('plugin_filter_layout_alter')]
  public function pluginFilterLayoutAlter(array &$definitions, array $extra, string $consumer): void {
    $apex = [];
    $other = [];

    foreach ($definitions as $id => $definition) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($id)) {
        continue;
      }
      if (str_starts_with($id, 'apex_')) {
        $apex[$id] = $definition;
      }
      else {
        $other[$id] = $definition;
      }
    }

    $definitions = $apex + $other;
  }

  /**
   * Implements hook_page_attachments().
   *
   * Attaches admin styles on Layout Builder routes so the editing
   * interface has consistent spacing, typography, and visual structure.
   *
   * Only under an APEX theme (owner decision, 2026-10-10): the styles read
   * APEX tokens, and under Olivero or Gin they are not loaded at all.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments render array.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $routeName = $this->routeMatch->getRouteName() ?? '';

    if (str_starts_with($routeName, 'layout_builder.')) {
      // Shared admin form CSS.
      $attachments['#attached']['library'][] = 'apex/admin-settings';
      // The editing interface's own styling.
      $attachments['#attached']['library'][] = 'apex_layout_builder/admin';
    }
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name of the help page.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return array<string, mixed>|string
   *   The help render array, or an empty string for any other route.
   */
  #[Hook('help')]
  public function help(
    string $route_name,
    RouteMatchInterface $route_match,
  ): array|string {
    if ($route_name !== 'help.page.apex_layout_builder') {
      return '';
    }

    // A render array, so translators get whole strings rather than fragments.
    return [
      'summary' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Provides pre-built Layout Builder layout plugins using CSS Grid with APEX design tokens. Configure under Appearance &rarr; Settings.'),
      ],
      'features' => [
        '#type' => 'html_tag',
        '#tag' => 'ul',
        'columns' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('1 to 4 column CSS Grid layouts with responsive collapse'),
        ],
        'card_media' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('Card and media object layout plugins'),
        ],
        'breakpoint' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('Configurable collapse breakpoint per section'),
        ],
        'ordering' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('APEX layouts appear first in the Layout Builder section chooser'),
        ],
      ],
    ];
  }

}
