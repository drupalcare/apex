<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Service\Menu;

use Drupal\apex\Service\Breakpoint\BreakpointLadder;
use Drupal\apex_menu\ApexMenuDefaults;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Manages menu type definitions and configuration.
 *
 * @package Drupal\apex_menu\Service\Menu
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class MenuTypeManager implements MenuTypeManagerInterface {

  use StringTranslationTrait;

  /**
   * Menu type definitions.
   *
   * @var array<string, array<string, mixed>>
   */
  private const MENU_TYPES = [
    // Capabilities follow the CSS that consumes each emitted class: basic
    // implements .apex-menu--align-* and .apex-menu--expand-left; sidebar is a
    // vertical panel with neither; mega panels are full width, so alignment
    // applies but expand direction does not.
    'basic' => [
      'label' => 'Basic',
      'description' => 'Simple hover-based dropdown menu',
      'capabilities' => [
        MenuTypeManagerInterface::CAP_ALIGNMENT,
        MenuTypeManagerInterface::CAP_EXPAND_DIRECTION,
      ],
    ],
    'standard' => [
      'label' => 'Standard',
      'description' => 'Responsive menu with hamburger toggle',
      'capabilities' => [
        MenuTypeManagerInterface::CAP_INTERACTION,
        MenuTypeManagerInterface::CAP_RESPONSIVE,
        MenuTypeManagerInterface::CAP_MEGA_HEADERS,
        MenuTypeManagerInterface::CAP_ALIGNMENT,
        MenuTypeManagerInterface::CAP_EXPAND_DIRECTION,
      ],
    ],
    'sidebar' => [
      'label' => 'Sidebar',
      'description' => 'Slide-out sidebar navigation',
      'capabilities' => [
        MenuTypeManagerInterface::CAP_INTERACTION,
        MenuTypeManagerInterface::CAP_RESPONSIVE,
      ],
    ],
    'mega' => [
      'label' => 'Mega Menu',
      'description' => 'Grid-based mega menu with columns',
      'capabilities' => [
        MenuTypeManagerInterface::CAP_INTERACTION,
        MenuTypeManagerInterface::CAP_RESPONSIVE,
        MenuTypeManagerInterface::CAP_MEGA_LAYOUT,
        MenuTypeManagerInterface::CAP_MEGA_HEADERS,
        MenuTypeManagerInterface::CAP_ALIGNMENT,
      ],
    ],
  ];

  /**
   * {@inheritdoc}
   */
  public function getMenuTypes(): array {
    // Keys derive from MENU_TYPES; the match has no default arm on purpose, so
    // a type without a label is a fatal rather than a blank radio.
    $types = [];
    foreach (array_keys(self::MENU_TYPES) as $type) {
      $types[$type] = (string) match ($type) {
        'basic' => $this->t('Basic'),
        'standard' => $this->t('Standard'),
        'sidebar' => $this->t('Sidebar'),
        'mega' => $this->t('Mega Menu'),
      };
    }

    return $types;
  }

  /**
   * {@inheritdoc}
   */
  public function getInteractionModes(): array {
    return [
      'click' => (string) $this->t('Click to Open'),
      'hover' => (string) $this->t('Hover to Open'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getBreakpointOptions(): array {
    // The set comes from the canonical BreakpointLadder::configKeys(); only
    // the labels need translation. apex_menu.libraries.yml must carry a
    // `type-{type}-bp-{n}` entry for every step
    // (BreakpointLadderDriftTest checks it).
    $options = [];
    foreach (BreakpointLadder::configKeys() as $value) {
      $options[$value] = (string) match ($value) {
        '576' => $this->t('576px (Extra Small)'),
        '768' => $this->t('768px (Small)'),
        '992' => $this->t('992px (Medium)'),
        '1200' => $this->t('1200px (Large)'),
        '1400' => $this->t('1400px (Extra Large)'),
        // Not a fallback: a ladder step with no label would offer a radio the
        // menu has no style sheet for. configKeys() erases the literal types
        // PHPStan needs, so the exhaustiveness check is made explicit here at
        // runtime and names the fix.
        default => throw new \LogicException(sprintf(
          'BreakpointLadder step "%s" has no label in %s. Add its label here '
          . 'AND a `type-{type}-bp-%s` library with a stylesheet in '
          . 'apex_menu.libraries.yml, or the settings form will offer a '
          . 'breakpoint the menu cannot respond at.',
          $value,
          __METHOD__,
          $value,
        )),
      };
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getMegaMenuLayouts(): array {
    // Layout values use CSS class format (e.g., mega-1-1 for equal 2-column).
    // Numbers represent relative column widths (fr units).
    return [
      'mega-1' => (string) $this->t('1 Column - 100%'),
      'mega-1-1' => (string) $this->t('2 Columns - 50%, 50%'),
      'mega-2-1' => (string) $this->t('2 Columns - 67%, 33%'),
      'mega-3-1' => (string) $this->t('2 Columns - 75%, 25%'),
      'mega-4-1' => (string) $this->t('2 Columns - 80%, 20%'),
      'mega-1-2' => (string) $this->t('2 Columns - 33%, 67%'),
      'mega-1-3' => (string) $this->t('2 Columns - 25%, 75%'),
      'mega-1-4' => (string) $this->t('2 Columns - 20%, 80%'),
      'mega-1-1-1' => (string) $this->t('3 Columns - 33.3%, 33.3%, 33.3%'),
      'mega-1-2-1' => (string) $this->t('3 Columns - 25%, 50%, 25%'),
      'mega-1-3-1' => (string) $this->t('3 Columns - 20%, 60%, 20%'),
      'mega-1-4-1' => (string) $this->t('3 Columns - 16.6%, 66.6%, 16.6%'),
      'mega-2-1-1' => (string) $this->t('3 Columns - 50%, 25%, 25%'),
      'mega-1-1-2' => (string) $this->t('3 Columns - 25%, 25%, 50%'),
      'mega-3-1-1' => (string) $this->t('3 Columns - 60%, 20%, 20%'),
      'mega-1-1-3' => (string) $this->t('3 Columns - 20%, 20%, 60%'),
      'mega-4-1-1' => (string) $this->t('3 Columns - 66.6%, 16.6%, 16.6%'),
      'mega-1-1-4' => (string) $this->t('3 Columns - 16.6%, 16.6%, 66.6%'),
      'mega-1-1-1-1' => (string) $this->t('4 Columns - 25%, 25%, 25%, 25%'),
      'mega-1-2-2-1' => (string) $this->t('4 Columns - 16.6%, 33.3%, 33.3%, 16.6%'),
      'mega-2-1-1-2' => (string) $this->t('4 Columns - 33.3%, 16.6%, 16.6%, 33.3%'),
      'mega-1-2-1-2' => (string) $this->t('4 Columns - 16.6%, 33.3%, 16.6%, 33.3%'),
      'mega-2-1-1-1' => (string) $this->t('4 Columns - 40%, 20%, 20%, 20%'),
      'mega-1-1-1-2' => (string) $this->t('4 Columns - 20%, 20%, 20%, 40%'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function classToMegaGridColumns(string $layoutClass): string {
    // Trust boundary: the result is printed into a style attribute
    // (`apex-menu--mega.html.twig:41`). Twig does not HTML-escape `;` or `:`,
    // so an unvalidated fragment (reachable by config import or `drush cset`)
    // would add a second CSS declaration. The vocabulary is digits separated
    // by hyphens, so the allowlist is exactly that; anything else yields the
    // empty single-column value.
    if (!str_starts_with($layoutClass, 'mega-')) {
      // Includes the legacy `m-1-1` spelling.
      return '';
    }

    $parts = substr($layoutClass, 5);

    // Single column — no override needed; CSS fallback 1fr applies.
    if ($parts === '1' || $parts === '') {
      return '';
    }

    $fractions = explode('-', $parts);
    foreach ($fractions as $fraction) {
      if (preg_match('/^[0-9]+$/', $fraction) !== 1) {
        return '';
      }
    }

    // Custom ratios: '2-1' → 'minmax(0,2fr) minmax(0,1fr)'.
    return implode(' ', array_map(
      static fn(string $f): string => 'minmax(0,' . $f . 'fr)',
      $fractions,
    ));
  }

  /**
   * {@inheritdoc}
   */
  public function getAlignmentOptions(): array {
    return [
      'start' => (string) $this->t('Start (Default)'),
      'center' => (string) $this->t('Center'),
      'end' => (string) $this->t('End'),
      'space-between' => (string) $this->t('Space Between'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getExpandDirections(): array {
    return [
      'right' => (string) $this->t('Expand Right (Default)'),
      'left' => (string) $this->t('Expand Left'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraryName(string $menuType, string $interactionMode): string {
    return 'apex_menu/type-' . $this->normalizeType($menuType);
  }

  /**
   * {@inheritdoc}
   */
  public function getTemplateName(string $menuType): string {
    return 'apex-menu--' . $this->normalizeType($menuType);
  }

  /**
   * {@inheritdoc}
   */
  public function normalizeType(string $menuType): string {
    return isset(self::MENU_TYPES[$menuType])
      ? $menuType
      : ApexMenuDefaults::MENU_TYPE;
  }

  /**
   * {@inheritdoc}
   */
  public function normalizeBreakpoint(string $breakpoint): string {
    return in_array($breakpoint, BreakpointLadder::configKeys(), TRUE)
      ? $breakpoint
      : ApexMenuDefaults::BREAKPOINT;
  }

  /**
   * {@inheritdoc}
   */
  public function getTypeCapabilities(): array {
    return array_map(
      static fn (array $definition): array => $definition['capabilities'],
      self::MENU_TYPES,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function supportsMegaMenu(string $menuType): bool {
    return in_array(
      MenuTypeManagerInterface::CAP_MEGA_HEADERS,
      self::MENU_TYPES[$menuType]['capabilities'] ?? [],
      TRUE,
    );
  }

}
